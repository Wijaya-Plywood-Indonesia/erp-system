<?php

namespace App\Services\Akuntansi;

use App\Models\HppVeneerJadiLog;
use App\Models\JenisKayu;
use App\Models\NotaBarangKeluar;
use App\Models\Penjualan;
use App\Models\RekeningPerusahaan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PenjualanSyncService
{
    /**
     * Kirim data penjualan/nota barang keluar ke web Akuntansi.
     */
    public function kirimPenjualan(NotaBarangKeluar|Penjualan $record, array $resolvedItems, float $grandTotal): array
    {
        $rawUrl = (string) config('services.akuntansi.url', 'http://localhost:8080');
        if (!preg_match('#^https?://#i', $rawUrl)) {
            $rawUrl = 'http://' . $rawUrl;
        }
        $endpoint = rtrim($rawUrl, '/') . '/api/penjualan/store';
        $apiKey = (string) config('services.akuntansi.key');

        $rekening = null;
        if ($record->id_rekening_perusahaan) {
            $rekening = RekeningPerusahaan::find($record->id_rekening_perusahaan);
        }

        $itemsPayload = [];
        $pakaiPpn = (bool) ($record->pakai_ppn ?? false);
        $rawPpnPersen = (float) ($record->ppn_persen ?? 0);
        $ppnPersen = $pakaiPpn ? ($rawPpnPersen > 0 ? $rawPpnPersen : 11.0) : 0.0;

        foreach ($resolvedItems as $item) {
            $qty = (float) ($item->qty ?? 0);
            $m3 = isset($item->m3) && $item->m3 !== null ? (float) $item->m3 : null;
            $harga = (float) ($item->harga ?? 0);
            $potongan = (float) ($item->potongan ?? 0);
            // Nilai subtotal langsung mengambil hasil hitung resmi dari ERP (sudah presisi DPP jika PPN ON)
            $subtotal = (float) ($item->subtotal ?? ($qty * $harga));

            $hitKbk = $item->hit_kbk ?? 'b';
            $hitungDari = ($hitKbk === 'm' && $m3 !== null) ? 'm3' : 'qty';

            // Prioritaskan nama_barang asli dari DB jika item sudah diformat untuk cetak (kehilangan jenis kayu)
            $namaAsli = trim($item->nama_barang_asli ?? '');
            $namaLengkap = trim($item->nama_barang ?? '');
            $hasJenisKayu = fn (string $s): bool => (bool) preg_match('/\b(sengon|meranti|waru|mahoni|jabon)\b/i', $s);

            if ($record instanceof Penjualan && !$hasJenisKayu($namaLengkap) && !$hasJenisKayu($namaAsli)) {
                $dbDetail = !empty($item->id)
                    ? \App\Models\DetailPenjualan::find($item->id)
                    : \App\Models\DetailPenjualan::where('penjualan_id', $record->id)
                        ->orderBy('id')
                        ->first();
                if ($dbDetail && is_string($dbDetail->nama_barang) && trim($dbDetail->nama_barang) !== '') {
                    $namaLengkap = trim($dbDetail->nama_barang);
                }
            }

            if ($namaLengkap !== '' && $hasJenisKayu($namaLengkap) && !$hasJenisKayu($namaAsli)) {
                $namaBarangKirim = $namaLengkap;
            } else {
                $namaBarangKirim = $namaAsli !== '' ? $namaAsli : $namaLengkap;
            }

            $itemsPayload[] = [
                'kategori_barang' => $item->kategori_barang ?? null,
                'nama_barang' => $namaBarangKirim,
                'satuan' => $item->satuan ?? 'pcs',
                'qty' => $qty,
                'm3' => $m3,
                'hit_kbk' => $hitKbk,
                'hitung_dari' => $hitungDari,
                'harga_awal' => $harga,
                'harga_jual' => $harga,
                'potongan' => $potongan,
                'subtotal' => $subtotal,
                'keterangan' => $item->keterangan ?? null,
            ];
        }

        // Metode pembayaran ERP (Tunai / Transfer / Cek / Giro) → normalize ke TUNAI atau TRANSFER
        // untuk dikirim ke web Akuntansi yang hanya mengenal TUNAI / TRANSFER.
        $rawMetode = strtolower(trim($record->metode_pembayaran ?? ''));
        if (str_contains($rawMetode, 'transfer')) {
            $metodePembayaran = 'TRANSFER';
        } else {
            // Tunai, Cek / Giro, atau apapun selain transfer → TUNAI
            $metodePembayaran = 'TUNAI';
        }

        // Subtotal kiriman ke akuntansi adalah grandTotal barang dari ERP (DPP saat PPN ON)
        $subTotalFinal = (float) $grandTotal;
        $ppnNominal = (float) ($record->ppn_nominal ?? 0);

        // Jika pakai PPN, hitung atau gunakan PPN nominal resmi dari ERP
        if ($pakaiPpn && $ppnPersen > 0) {
            if ($ppnNominal <= 0) {
                $ppnNominal = round(($subTotalFinal * $ppnPersen) / 100, 2);
            }
        } else {
            $ppnNominal = 0.0;
        }

        $ongkir = (float) ($record->ongkir ?? 0);
        $totalAkhir = round($subTotalFinal + $ppnNominal + $ongkir, 2);

        // Pastikan header record di ERP juga selalu ter-update sinkron jika ada perbedaan
        if (abs((float)$record->total - $totalAkhir) > 0.01 || abs((float)$record->sub_total - $subTotalFinal) > 0.01) {
            $record->update([
                'sub_total'   => $subTotalFinal,
                'ppn_nominal' => $ppnNominal,
                'total'       => $totalAkhir,
            ]);
        }

        $akuntansiId = null;
        if (!empty($record->sync_response)) {
            $decoded = is_array($record->sync_response)
                ? $record->sync_response
                : json_decode((string) $record->sync_response, true);
            $akuntansiId = $decoded['data']['id'] ?? $decoded['id'] ?? null;
        }

        // Semua penjualan dari ERP masuk sebagai COD ke Akuntansi:
        // - metode_pembayaran di ERP hanya menentukan DI MANA nantinya uang dibayarkan
        //   (tunai / transfer), tapi belum berarti uang sudah diterima.
        // - Pembayaran aktual diproses di web Akuntansi lewat menu Pelunasan Penjualan.
        // - jenis_transaksi = 'COD', status_transaksi = 'BELUM DIBAYAR', bayar = 0.
        $payload = [
            'akuntansi_id' => $akuntansiId ? (int) $akuntansiId : null,
            'no_nota' => $record->no_nota,
            'tanggal' => $record->tanggal ? $record->tanggal->format('Y-m-d') : date('Y-m-d'),
            'nama_customer' => $record->tujuan_nota,
            'alamat' => $record->alamat,
            'npwp' => $record->pembeli_bkp_npwp,
            'metode_pembayaran' => $metodePembayaran,
            'jenis_transaksi' => 'COD',
            'bank' => $rekening?->nama_bank,
            'no_rekening' => $rekening?->no_rekening,
            'sub_total' => $subTotalFinal,
            'ppn_persen' => $ppnPersen,
            'ppn_nominal' => $ppnNominal,
            'ongkir' => $ongkir,
            'total' => $totalAkhir,
            'bayar' => 0,
            'kembalian' => 0,
            'status_transaksi' => 'BELUM DIBAYAR',
            'keterangan_pembayaran' => $record->metode_pembayaran
                ? 'Metode bayar ERP: ' . $record->metode_pembayaran
                : null,
            'items' => $itemsPayload,
        ];

        // Catat pengurangan stok Veneer Jadi di hpp_veneer_jadi_log (jika ada item veneer)
        try {
            $this->syncHppVeneerJadiKeluar($record, $resolvedItems);
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat HppVeneerJadiLog penjualan (' . $record->no_nota . '): ' . $e->getMessage());
        }

        try {
            $response = Http::withoutVerifying()
                ->timeout(15)
                ->withHeaders([
                    'X-API-KEY' => $apiKey,
                    'Accept' => 'application/json',
                ])
                ->post($endpoint, $payload);

            if ($response->successful()) {
                Log::info('Berhasil sinkronisasi penjualan ke Akuntansi: ' . $record->no_nota, $response->json());
                return [
                    'success' => true,
                    'message' => 'Berhasil mengirim penjualan ke Akuntansi',
                    'data' => $response->json(),
                ];
            }

            Log::error('Gagal sinkronisasi penjualan ke Akuntansi (' . $record->no_nota . '): ' . $response->body());
            return [
                'success' => false,
                'message' => 'Akuntansi merespon error (' . $response->status() . '): ' . ($response->json('message') ?? $response->body()),
            ];
        } catch (\Throwable $e) {
            Log::error('Exception sinkronisasi penjualan ke Akuntansi: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Koneksi ke server Akuntansi gagal: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Catat transaksi keluar di hpp_veneer_jadi_log untuk item Veneer yang terjual.
     */
    protected function syncHppVeneerJadiKeluar(NotaBarangKeluar|Penjualan $record, array $resolvedItems): void
    {
        $refType = get_class($record);
        $refId = $record->id;

        // Hapus log lama untuk referensi ini agar idempoten saat edit/re-sync
        HppVeneerJadiLog::where('referensi_type', $refType)
            ->where('referensi_id', $refId)
            ->delete();

        $tanggal = $record->tanggal ? $record->tanggal->format('Y-m-d') : date('Y-m-d');

        foreach ($resolvedItems as $item) {
            $nama = trim((string) ($item->nama_barang ?? $item->nama_barang_asli ?? ''));
            if ($nama === '') {
                continue;
            }

            $isVeneer = stripos($nama, 'veneer') !== false
                || (bool) preg_match('/\d+\s*(?:mm)?\s*x\s*\d+\s*(?:mm)?\s*x\s*\d+(?:\.\d+)?\s*(?:mm)?/i', $nama);

            if (!$isVeneer) {
                continue;
            }

            if (!preg_match('/(\d+(?:\.\d+)?)\s*(?:mm)?\s*x\s*(\d+(?:\.\d+)?)\s*(?:mm)?\s*x\s*(\d+(?:\.\d+)?)\s*(?:mm)?/i', $nama, $mDim)) {
                continue;
            }

            $panjang = (float) $mDim[1];
            $lebar = (float) $mDim[2];
            $tebal = (float) $mDim[3];

            $kwGrade = '';
            if (preg_match('/(?:kw|grade)\s*([a-zA-Z0-9]+)/i', $nama, $mGrade)) {
                $kwGrade = strtoupper($mGrade[1]);
            } elseif (preg_match('/\b(BTR|B2B|B1|AF|UTY)\b/i', $nama, $mGrade)) {
                $kwGrade = strtoupper($mGrade[1]);
            }

            $idJenisKayu = null;
            if (preg_match('/\b(sengon|meranti|waru|mahoni|jabon)\b/i', $nama, $mKayu)) {
                $jenisKayu = JenisKayu::where('nama_kayu', 'like', '%' . $mKayu[1] . '%')->first();
                $idJenisKayu = $jenisKayu?->id;
            }

            $qty = (int) round((float) ($item->qty ?? 0));
            $m3 = (float) ($item->m3 ?? 0);

            $lastLog = HppVeneerJadiLog::query()
                ->when($idJenisKayu !== null, fn ($q) => $q->where('id_jenis_kayu', $idJenisKayu))
                ->where('panjang', $panjang)
                ->where('lebar', $lebar)
                ->where('tebal', $tebal)
                ->when($kwGrade !== '', fn ($q) => $q->where('kw_grade', $kwGrade))
                ->orderByDesc('id')
                ->first();

            $lembarBefore = (int) ($lastLog->stok_lembar_after ?? 0);
            $m3Before = (float) ($lastLog->stok_kubikasi_after ?? 0);
            $nilaiBefore = (float) ($lastLog->nilai_stok_after ?? 0);
            $hppAvg = (float) ($lastLog->hpp_average ?? 0);
            $nilaiKeluar = round($m3 * $hppAvg, 2);

            HppVeneerJadiLog::create([
                'id_jenis_kayu' => $idJenisKayu,
                'panjang' => $panjang,
                'lebar' => $lebar,
                'tebal' => $tebal,
                'kw_grade' => $kwGrade !== '' ? $kwGrade : null,
                'tanggal' => $tanggal,
                'tipe_transaksi' => 'keluar',
                'jalur' => 'penjualan',
                'keterangan' => 'Penjualan ' . ($record->no_nota ?? ''),
                'referensi_type' => $refType,
                'referensi_id' => $refId,
                'total_lembar' => $qty,
                'total_kubikasi' => $m3,
                'hpp_average' => $hppAvg,
                'nilai_stok' => $nilaiKeluar,
                'stok_lembar_before' => $lembarBefore,
                'stok_kubikasi_before' => $m3Before,
                'nilai_stok_before' => $nilaiBefore,
                'stok_lembar_after' => $lembarBefore - $qty,
                'stok_kubikasi_after' => round($m3Before - $m3, 4),
                'nilai_stok_after' => round($nilaiBefore - $nilaiKeluar, 2),
            ]);
        }
    }
}
