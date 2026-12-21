<?php

namespace App\Http\Controllers;

use App\Models\BarangSetengahJadiHp;
use App\Models\DetailPenjualan;
use App\Models\Grade;
use App\Models\JenisBarang;
use App\Models\Penjualan;
use App\Models\RekeningPerusahaan;
use App\Models\Ukuran;
use App\Services\Akuntansi\PenjualanSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PenjualanCetakController extends Controller
{
    /**
     * Helper formatting Rupiah / Angka: jika ada desimal tampilkan 2 angka di belakang koma, jika bulat tampilkan tanpa desimal.
     */
    public static function formatRupiah($val): string
    {
        $floatVal = (float) $val;

        return (abs($floatVal - round($floatVal)) > 0.0001)
            ? number_format($floatVal, 2, ',', '.')
            : number_format($floatVal, 0, ',', '.');
    }

    /**
     * Helper terbilang (angka -> huruf Indonesia), tanpa kata "Rupiah".
     */
    public static function terbilang($angka): string
    {
        $angka = (int) round((float) $angka);
        $huruf = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

        if ($angka < 12) {
            return $huruf[$angka];
        }
        if ($angka < 20) {
            return trim(self::terbilang($angka - 10).' Belas');
        }
        if ($angka < 100) {
            return trim(self::terbilang(intdiv($angka, 10)).' Puluh '.self::terbilang($angka % 10));
        }
        if ($angka < 200) {
            return trim('Seratus '.self::terbilang($angka - 100));
        }
        if ($angka < 1000) {
            return trim(self::terbilang(intdiv($angka, 100)).' Ratus '.self::terbilang($angka % 100));
        }
        if ($angka < 2000) {
            return trim('Seribu '.self::terbilang($angka - 1000));
        }
        if ($angka < 1000000) {
            return trim(self::terbilang(intdiv($angka, 1000)).' Ribu '.self::terbilang($angka % 1000));
        }
        if ($angka < 1000000000) {
            return trim(self::terbilang(intdiv($angka, 1000000)).' Juta '.self::terbilang($angka % 1000000));
        }
        if ($angka < 1000000000000) {
            return trim(self::terbilang(intdiv($angka, 1000000000)).' Miliar '.self::terbilang($angka % 1000000000));
        }

        return trim(self::terbilang(intdiv($angka, 1000000000000)).' Triliun '.self::terbilang($angka % 1000000000000));
    }

    /**
     * Helper parsing input string harga/rupiah (mendukung '117.117,12', '117,117.12', '117117,12', '117117.12')
     */
    public static function parseRupiahInput($val): float
    {
        if (is_numeric($val)) {
            return (float) $val;
        }
        $val = trim((string) $val);
        if ($val === '') {
            return 0.0;
        }

        $hasComma = str_contains($val, ',');
        $hasDot = str_contains($val, '.');

        if ($hasComma && $hasDot) {
            // Ada keduanya — cek mana yang lebih kanan (itu adalah pemisah desimal)
            if (strrpos($val, ',') > strrpos($val, '.')) {
                // Format ID: "1.234.567,89" → titik=ribuan, koma=desimal
                $val = str_replace('.', '', $val);
                $val = str_replace(',', '.', $val);
            } else {
                // Format EN: "1,234,567.89" → koma=ribuan, titik=desimal
                $val = str_replace(',', '', $val);
            }
        } elseif ($hasComma) {
            // Hanya koma → koma sebagai desimal: "117117,1234" → "117117.1234"
            $val = str_replace(',', '.', $val);
        } elseif ($hasDot) {
            // Hanya titik → cek apakah titik ribuan atau desimal
            $lastDotPos = strrpos($val, '.');
            $afterDot = substr($val, $lastDotPos + 1);
            // Jika setelah titik terakhir tepat 3 digit → semua titik adalah ribuan
            if (strlen($afterDot) === 3 && ctype_digit($afterDot)) {
                $val = str_replace('.', '', $val);
            }
            // selain itu biarkan (titik terakhir dianggap desimal)
        }

        return (float) $val;
    }

    /**
     * Hitung subtotal presisi tinggi (mendukung presisi desimal DPP Excel saat PPN ON).
     */
    public static function calculateItemSubtotal(float $qty, float $harga, float $potongan = 0, ?float $m3 = null, string $hitKbk = 'b', float $ppnPersen = 11.0, bool $pakaiPpn = true): float
    {
        $multiplier = ($hitKbk === 'm' && $m3 !== null) ? $m3 : $qty;

        // Jika PPN ON: cari tahu apakah harga adalah DPP dari harga include (rumus Excel: Harga Gross * 100 / 111)
        if ($pakaiPpn) {
            $factors = array_unique([1 + ($ppnPersen / 100), 1.11, 1.12]);
            foreach ($factors as $f) {
                if ($f <= 1) {
                    continue;
                }
                $inc = $harga * $f;
                $roundInc = round($inc);
                // Toleransi perbedaan pecahan pembulatan harga DPP (misal 117.117,12 * 1.11 = 130.000,0032)
                if (abs($inc - $roundInc) < 0.05) {
                    $baseSub = ($multiplier * $roundInc) / $f;

                    return max(0, $baseSub - ($qty * $potongan));
                }
            }
        }

        return max(0, ($multiplier * $harga) - ($qty * $potongan));
    }

    /**
     * Helper resolve items dan penamaan untuk nota kantor dan nota sales.
     */
    public function resolvePenjualanItems(Penjualan $record, string $jenisNota = 'kantor'): array
    {
        $record->load(['pembuat', 'validator', 'rekeningPerusahaan', 'detail.ukuran', 'detail.jenisKayu']);

        $items = [];
        $grandTotal = 0;

        foreach ($record->detail as $detail) {
            $satuan = $detail->satuan ?? 'lembar';
            $qty = (float) ($detail->jumlah ?? 0);
            $harga = (float) ($detail->harga ?? 0);
            $potongan = (float) ($detail->potongan ?? 0);
            $m3 = $detail->custom_m3 !== null ? (float) $detail->custom_m3 : null;

            // Helper untuk mengambil data tebal secara dinamis
            $tebalVal = null;
            if (isset($detail->ukuran) && filled($detail->ukuran?->tebal)) {
                $tebalVal = $detail->ukuran->tebal;
            } elseif (! empty($detail->ukuran_key)) {
                $parts = explode('|', $detail->ukuran_key);
                if (isset($parts[2])) {
                    $tebalVal = $parts[2];
                }
            } elseif (! empty($detail->nama_barang)) {
                if (preg_match('/(\d+(?:[\.,]\d+)?)\s*(?:mm|m)?\b/i', $detail->nama_barang, $matches)) {
                    $tebalVal = str_replace(',', '.', $matches[1]);
                }
            }

            $tebalStr = null;
            if ($tebalVal !== null && $tebalVal !== '') {
                $tebalFormatted = (float) $tebalVal == (int) $tebalVal
                    ? (int) $tebalVal
                    : rtrim(rtrim((string) $tebalVal, '0'), '.');
                $tebalStr = "{$tebalFormatted} mm";
            }

            // Cari merek dan master BSJ HP jika ada
            $merek = null;
            if (! empty($detail->ukuran_key) && ! empty($detail->id_jenis_kayu)) {
                [$a, $b, $tebal] = array_map('floatval', explode('|', $detail->ukuran_key));
                $namaKayu = $detail->jenisKayu?->nama_kayu;
                $gradeName = $detail->kw_grade;

                $matchedUkuranIds = Ukuran::where('tebal', $tebal)
                    ->where(function ($q) use ($a, $b) {
                        $q->where(fn ($s) => $s->where('panjang', $a)->where('lebar', $b))
                            ->orWhere(fn ($s) => $s->where('panjang', $b)->where('lebar', $a));
                    })
                    ->pluck('id');

                $jenisBarang = $namaKayu ? JenisBarang::where('nama_jenis_barang', 'like', $namaKayu)->first() : null;
                $gradeObj = $gradeName ? Grade::whereRaw('LOWER(TRIM(nama_grade)) = ?', [strtolower(trim($gradeName))])->first() : null;

                if ($matchedUkuranIds->isNotEmpty()) {
                    $bshp = BarangSetengahJadiHp::whereIn('id_ukuran', $matchedUkuranIds)
                        ->when($jenisBarang, fn ($q) => $q->where('id_jenis_barang', $jenisBarang->id))
                        ->when($gradeObj, fn ($q) => $q->where('id_grade', $gradeObj->id))
                        ->first();
                    $merek = $bshp?->merek;
                }
            }

            $gradeName = ! empty(trim($detail->kw_grade ?? '')) ? trim($detail->kw_grade) : null;

            if ($jenisNota === 'sales') {
                // NOTA SALES: Jika ada custom_nama -> pakai custom_nama
                if (! empty(trim($detail->custom_nama ?? ''))) {
                    $namaBarang = trim($detail->custom_nama);
                } elseif (! empty(trim($merek ?? ''))) {
                    $namaBarang = $tebalStr !== null ? "{$tebalStr} {$merek}" : $merek;
                } elseif ($tebalStr !== null && $gradeName !== null) {
                    $namaBarang = "{$tebalStr} {$gradeName}";
                } elseif ($tebalStr !== null) {
                    $namaBarang = $tebalStr;
                } elseif ($gradeName !== null) {
                    $namaBarang = $gradeName;
                } else {
                    $namaBarang = $detail->nama_barang;
                }
            } else {
                // NOTA KANTOR & INVOICE RESMI:
                // Jika ada nama yang diedit/ditimpa (custom_nama atau nama_barang manual), prioritaskan itu
                if (! empty(trim($detail->custom_nama ?? ''))) {
                    $namaBarang = trim($detail->custom_nama);
                } elseif (! empty(trim($detail->nama_barang ?? ''))) {
                    $namaBarang = trim($detail->nama_barang);
                } elseif ($tebalStr !== null && $gradeName !== null) {
                    $namaBarang = "{$tebalStr} {$gradeName}";
                } elseif ($tebalStr !== null) {
                    $namaBarang = $tebalStr;
                } elseif ($gradeName !== null) {
                    $namaBarang = $gradeName;
                } else {
                    $namaBarang = $detail->nama_barang;
                }
            }

            $hitKbk = $detail->hit_kbk ?? 'b';
            $pakaiPpn = (bool) ($record->pakai_ppn ?? false);
            $ppnPersen = (float) ($record->ppn_persen ?: 11.0);

            // Hitung subtotal: percayakan sepenuhnya pada nilai tersimpan di DB.
            // Hanya recalculate jika subtotal belum pernah diisi (0 atau null).
            $hargaDpp   = $detail->harga_dpp !== null ? (float) $detail->harga_dpp : null;
            $multiplier = ($hitKbk === 'm' && $m3 !== null) ? $m3 : $qty;

            if ($detail->subtotal !== null && (float) $detail->subtotal > 0) {
                // Subtotal tersimpan → pakai langsung, tidak di-override
                $subtotal = (float) $detail->subtotal;
            } elseif ($hargaDpp !== null) {
                // Subtotal belum ada → hitung dari harga_dpp
                $gross    = $pakaiPpn ? $hargaDpp * (1 + ($ppnPersen / 100)) : $hargaDpp;
                $subtotal = max(0, ($multiplier * $gross) - ($qty * $potongan));
            } else {
                // Fallback: hitung dari harga biasa
                $subtotal = self::calculateItemSubtotal($qty, $harga, $potongan, $m3, $hitKbk, $ppnPersen, $pakaiPpn);
            }
            $grandTotal += $subtotal;

            // Susun nama master asli sistem untuk sinkronisasi ke Akuntansi (tanpa nama editan nota/merek)
            $namaMasterAsli = null;
            if ($tebalStr !== null && $gradeName !== null) {
                $namaMasterAsli = "{$tebalStr} {$gradeName}";
            } elseif ($tebalStr !== null) {
                $namaMasterAsli = $tebalStr;
            } elseif ($gradeName !== null) {
                $namaMasterAsli = $gradeName;
            }

            $items[] = (object) [
                'id_detail' => $detail->id,
                'kategori_barang' => $detail->kategori_barang ?? null,
                'nama_barang' => $namaBarang,
                'nama_barang_asli' => $namaMasterAsli,
                'satuan' => $satuan,
                'qty' => $qty,
                'm3' => $m3,
                'hit_kbk' => $hitKbk,
                'harga' => $hargaDpp ?? $harga,   // tampilkan harga DPP sebagai patokan
                'harga_gross' => $harga,                // simpan juga gross untuk referensi
                'potongan' => $potongan,
                'total_pot' => $potongan * $qty,
                'subtotal' => $subtotal,
                'keterangan' => $detail->keterangan ?? '',
            ];
        }

        return [$items, $grandTotal];
    }

    /**
     * Preview Nota & Input Harga / Pembayaran oleh Orang Kantor
     */
    public function preview(Penjualan $record, string $jenis)
    {
        $jenis = strtolower($jenis) === 'sales' ? 'sales' : 'kantor';
        [$items, $grandTotal] = $this->resolvePenjualanItems($record, $jenis);
        [$itemsKantor] = $this->resolvePenjualanItems($record, 'kantor');
        [$itemsSales] = $this->resolvePenjualanItems($record, 'sales');
        $rekeningList = RekeningPerusahaan::all();

        return view('penjualan.preview', [
            'record' => $record,
            'jenis' => $jenis,
            'items' => $items,
            'itemsKantor' => $itemsKantor,
            'itemsSales' => $itemsSales,
            'grandTotal' => $grandTotal,
            'rekeningList' => $rekeningList,
        ]);
    }

    /**
     * Update harga, potongan, nama custom barang oleh Orang Kantor
     */
    public function updateItems(Request $request, Penjualan $record)
    {
        $itemsData = $request->input('items', []);

        foreach ($itemsData as $id => $data) {
            $detail = DetailPenjualan::find($id);
            if ($detail && $detail->penjualan_id == $record->id) {
                if (isset($data['nama_barang'])) {
                    $detail->custom_nama = $data['nama_barang'];
                }
                $ppnPersen = (float) ($record->ppn_persen ?: 11.0);
                $pakaiPpn = (bool) ($record->pakai_ppn ?? false);

                if (isset($data['harga'])) {
                    $hargaInput = self::parseRupiahInput($data['harga']);
                    $detail->harga     = $hargaInput;
                    // Harga yang diinput user SELALU dianggap harga DPP (sebelum PPN).
                    // Jangan coba deteksi apakah gross/DPP — percayakan ke user.
                    $detail->harga_dpp = $hargaInput;
                }
                if (isset($data['potongan'])) {
                    $detail->potongan = self::parseRupiahInput($data['potongan']);
                }

                if (isset($data['hit_kbk'])) {
                    $detail->hit_kbk = $data['hit_kbk'] === 'm' ? 'm' : 'b';
                }

                // Jika user mengisi subtotal → pakai langsung (user yang menentukan).
                // Jika tidak ada subtotal → recalculate dari harga_dpp.
                if (isset($data['subtotal']) && filled($data['subtotal'])) {
                    $detail->subtotal = self::parseRupiahInput($data['subtotal']);
                } else {
                    $qty        = (float) ($detail->jumlah ?? 0);
                    $m3         = $detail->custom_m3 !== null ? (float) $detail->custom_m3 : null;
                    $dpp        = (float) ($detail->harga_dpp ?? $detail->harga ?? 0);
                    $pot        = (float) ($detail->potongan ?? 0);
                    $hitKbk     = $detail->hit_kbk ?? 'b';
                    $multiplier = ($hitKbk === 'm' && $m3 !== null) ? $m3 : $qty;
                    if ($pakaiPpn) {
                        $detail->subtotal = max(0, round($multiplier * $dpp * (1 + $ppnPersen / 100)) - ($qty * $pot));
                    } else {
                        $detail->subtotal = max(0, round($multiplier * $dpp) - ($qty * $pot));
                    }
                }

                $detail->save();
            }
        }

        // Update total di tabel penjualans
        [$items, $grandTotal] = $this->resolvePenjualanItems($record, 'kantor');
        $pakaiPpn = (bool) ($record->pakai_ppn ?? false);
        $ppnPersen = $pakaiPpn ? (float) ($record->ppn_persen ?: 11) : 0;
        $ppnNominal = round(($grandTotal * $ppnPersen) / 100);
        $ongkir = (float) ($record->ongkir ?? 0);
        $totalAkhir = $grandTotal + $ppnNominal + $ongkir;

        $record->update([
            'sub_total' => $grandTotal,
            'ppn_nominal' => $ppnNominal,
            'total' => $totalAkhir,
        ]);

        return redirect()->back()->with('success', 'Perubahan harga dan rincian barang berhasil disimpan.');
    }

    /**
     * Reset harga ke kosong / default
     */
    public function resetItems(Request $request, Penjualan $record)
    {
        $details = DetailPenjualan::with('jenisKayu')
            ->where('penjualan_id', $record->id)
            ->get();

        $pakaiPpn = (bool) ($record->pakai_ppn ?? false);
        $ppnPersen = (float) ($record->ppn_persen ?: 11.0);

        foreach ($details as $detail) {
            $updates = [
                'custom_nama' => null,
                'harga' => null,
                'potongan' => 0,
                'subtotal' => 0,
            ];

            if (! empty($detail->ukuran_key) && ! empty($detail->id_jenis_kayu)) {
                $parts = explode('|', $detail->ukuran_key);
                $tebal = $parts[2] ?? null;
                if ($tebal !== null && $tebal !== '') {
                    $tebalStr = ((float) $tebal == (int) $tebal ? (int) $tebal : $tebal).' mm';
                    $namaKayu = $detail->jenisKayu?->nama_kayu ?? '';
                    $grade = $detail->kw_grade ?? '';
                    $namaRaw = "Plywood - {$tebalStr} - {$namaKayu} - KW {$grade}";
                    $updates['nama_barang'] = trim(preg_replace('/\s+/', ' ', $namaRaw));
                }

                if (count($parts) >= 3) {
                    [$a, $b, $tebalFloat] = array_map('floatval', $parts);
                    $matchedUkuranIds = Ukuran::where('tebal', $tebalFloat)
                        ->where(function ($q) use ($a, $b) {
                            $q->where(fn ($s) => $s->where('panjang', $a)->where('lebar', $b))
                                ->orWhere(fn ($s) => $s->where('panjang', $b)->where('lebar', $a));
                        })
                        ->pluck('id');

                    $namaKayu = $detail->jenisKayu?->nama_kayu ?? '';
                    $grade = $detail->kw_grade ?? '';
                    $jenisBarang = $namaKayu ? JenisBarang::where('nama_jenis_barang', 'like', $namaKayu)->first() : null;
                    $gradeObj = $grade !== '' ? Grade::whereRaw('LOWER(TRIM(nama_grade)) = ?', [strtolower(trim($grade))])->first() : null;

                    $bshp = null;
                    if ($matchedUkuranIds->isNotEmpty()) {
                        $bshp = BarangSetengahJadiHp::whereIn('id_ukuran', $matchedUkuranIds)
                            ->when($jenisBarang, fn ($q) => $q->where('id_jenis_barang', $jenisBarang->id))
                            ->when($gradeObj, fn ($q) => $q->where('id_grade', $gradeObj->id))
                            ->first();

                        if (! $bshp) {
                            $bshp = BarangSetengahJadiHp::whereIn('id_ukuran', $matchedUkuranIds)
                                ->when($gradeObj, fn ($q) => $q->where('id_grade', $gradeObj->id))
                                ->first();
                        }
                    }

                    if ($bshp && filled($bshp->harga)) {
                        $harga = (float) $bshp->harga;
                        $qty = (float) ($detail->jumlah ?? 0);
                        $m3 = $detail->custom_m3 !== null ? (float) $detail->custom_m3 : null;
                        $hitKbk = $detail->hit_kbk ?? 'b';
                        $multiplier = ($hitKbk === 'm' && $m3 !== null) ? $m3 : $qty;

                        // Harga di master BSHP adalah harga DPP (sebelum PPN)
                        $hargaDpp = $harga;
                        $updates['harga'] = $hargaDpp;
                        $updates['harga_dpp'] = $hargaDpp;

                        // Subtotal = DPP × multiplier × (1 + PPN%), dibulatkan ke integer agar pas
                        if ($pakaiPpn) {
                            $gross = $hargaDpp * (1 + ($ppnPersen / 100));
                            $updates['subtotal'] = max(0, round($multiplier * $gross));
                        } else {
                            $updates['subtotal'] = max(0, round($multiplier * $hargaDpp));
                        }
                    }
                }
            }

            $detail->update($updates);
        }

        [$items, $grandTotal] = $this->resolvePenjualanItems($record, 'kantor');
        $ppnPersenTotal = $pakaiPpn ? $ppnPersen : 0;
        $ppnNominal = round(($grandTotal * $ppnPersenTotal) / 100, 2);
        $ongkir = (float) ($record->ongkir ?? 0);
        $totalAkhir = $grandTotal + $ppnNominal + $ongkir;

        $record->update([
            'sub_total' => $grandTotal,
            'ppn_nominal' => $ppnNominal,
            'total' => $totalAkhir,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Berhasil mereset harga dan nama barang ke default.',
                'items' => collect($items)->map(fn ($item) => [
                    'id_detail' => $item->id_detail ?? null,
                    'nama_barang' => $item->nama_barang,
                    'harga' => $item->harga ?? 0,
                    'potongan' => $item->potongan ?? 0,
                    'subtotal' => $item->subtotal ?? 0,
                    'harga_formatted' => self::formatRupiah($item->harga ?? 0),
                    'subtotal_formatted' => self::formatRupiah($item->subtotal ?? 0),
                ])->values(),
                'grand_total' => $grandTotal,
                'ppn_nominal' => $ppnNominal,
                'total_akhir' => $totalAkhir,
            ]);
        }

        return redirect()->back()->with('success', 'Berhasil mereset harga dan nama barang ke default.');
    }

    /**
     * Auto-save status pakai_ppn saat checkbox PPN diubah
     */
    public function togglePpn(Request $request, Penjualan $record)
    {
        $pakaiPpn = $request->boolean('pakai_ppn');
        $ppnPersen = $pakaiPpn ? (float) ($record->ppn_persen ?: 12.0) : 0;
        $subTotal = (float) ($record->sub_total ?? 0);
        $ppnNominal = round(($subTotal * $ppnPersen) / 100, 2);
        $ongkir = (float) ($record->ongkir ?? 0);

        $record->update([
            'pakai_ppn' => $pakaiPpn,
            'ppn_nominal' => $ppnNominal,
            'total' => $subTotal + $ppnNominal + $ongkir,
        ]);

        return response()->json([
            'ok' => true,
            'pakai_ppn' => $pakaiPpn,
        ]);
    }

    /**
     * Simpan metode pembayaran & Cetak / Otomatis Buat Penjualan di Web Akuntansi
     */
    public function savePayment(Request $request, Penjualan $record)
    {
        $validated = $request->validate([
            'metode_pembayaran' => 'required|string|in:Tunai,Transfer,Cek / Giro',
            'id_rekening_perusahaan' => 'nullable|integer|exists:rekening_perusahaan,id',
            'jenis' => 'required|string|in:kantor,sales',
            'cetak_action'           => 'required|string|in:nota,nota_kantor,nota_sales,sj,semua,invoice_resmi,save',
            'pakai_ppn' => 'nullable|boolean',
            'no_nota' => 'nullable|string|max:255',
            'custom_no_sj' => 'nullable|string|max:255',
            'no_invoice_resmi' => 'nullable|string|max:255',
            'pkp_nama' => 'nullable|string|max:255',
            'pkp_alamat' => 'nullable|string|max:500',
            'pkp_npwp' => 'nullable|string|max:100',
            'pembeli_bkp_nama' => 'nullable|string|max:255',
            'pembeli_bkp_alamat' => 'nullable|string|max:500',
            'pembeli_bkp_npwp' => 'nullable|string|max:100',
        ]);

        [$items, $grandTotal] = $this->resolvePenjualanItems($record, $validated['jenis']);

        $pakaiPpn = $request->has('pakai_ppn') ? (bool) $request->input('pakai_ppn') : false;
        $ppnPersen = $pakaiPpn ? 11.0 : 0.0;
        $ppnNominal = round(($grandTotal * $ppnPersen) / 100);
        $ongkir = $request->has('ongkir') ? self::parseRupiahInput($request->input('ongkir')) : (float) ($record->ongkir ?? 0);
        $totalAkhir = $grandTotal + $ppnNominal + $ongkir;

        $record->update([
            'no_nota' => filled($validated['no_nota'] ?? null) ? trim($validated['no_nota']) : $record->no_nota,
            'metode_pembayaran' => $validated['metode_pembayaran'],
            'id_rekening_perusahaan' => $validated['metode_pembayaran'] === 'Transfer'
                ? $validated['id_rekening_perusahaan']
                : null,
            'pakai_ppn' => $pakaiPpn,
            'ppn_persen' => $ppnPersen,
            'ppn_nominal' => $ppnNominal,
            'ongkir' => $ongkir,
            'sub_total' => $grandTotal,
            'total' => $totalAkhir,
            'custom_no_sj' => $pakaiPpn
                ? (filled($validated['custom_no_sj'] ?? null) ? trim($validated['custom_no_sj']) : $record->custom_no_sj)
                : null,
            'no_invoice_resmi' => $request->input('no_invoice_resmi', $record->no_invoice_resmi),
            'pkp_nama' => $request->input('pkp_nama', $record->pkp_nama),
            'pkp_alamat' => $request->input('pkp_alamat', $record->pkp_alamat),
            'pkp_npwp' => $request->input('pkp_npwp', $record->pkp_npwp),
            'pembeli_bkp_nama' => $request->input('pembeli_bkp_nama', $record->pembeli_bkp_nama),
            'pembeli_bkp_alamat' => $request->input('pembeli_bkp_alamat', $record->pembeli_bkp_alamat),
            'pembeli_bkp_npwp' => $request->input('pembeli_bkp_npwp', $record->pembeli_bkp_npwp),
        ]);

        // Otomatis kirim / sinkronkan ke web Akuntansi HANYA jika transaksi sudah divalidasi
        if (! empty($record->divalidasi_oleh)) {
            try {
                $syncService = app(PenjualanSyncService::class);
                $syncResult = $syncService->kirimPenjualan($record, $items, $grandTotal);

                if ($syncResult['success']) {
                    $record->update([
                        'status_sync_akuntansi' => 'synced',
                        'sync_response' => json_encode($syncResult['data'] ?? []),
                    ]);
                } else {
                    $record->update([
                        'status_sync_akuntansi' => 'failed',
                        'sync_response' => $syncResult['message'] ?? 'Error',
                    ]);
                }
            } catch (\Throwable $e) {
                Log::error('Gagal sinkronisasi penjualan ke Akuntansi: '.$e->getMessage());
                $record->update([
                    'status_sync_akuntansi' => 'failed',
                    'sync_response' => $e->getMessage(),
                ]);
            }
        }

        if ($validated['cetak_action'] === 'save') {
            return back()->with('success', 'Data pembayaran & faktur berhasil disimpan.');
        } elseif ($validated['cetak_action'] === 'invoice_resmi') {
            return redirect()->route('penjualan.invoice-resmi', $record);
        } elseif ($validated['cetak_action'] === 'nota_kantor') {
            return redirect()->route('penjualan.nota-kantor', $record);
        } elseif ($validated['cetak_action'] === 'nota_sales') {
            return redirect()->route('penjualan.nota-sales', $record);
        } elseif ($validated['cetak_action'] === 'nota') {
            $targetRoute = $validated['jenis'] === 'sales' ? 'penjualan.nota-sales' : 'penjualan.nota-kantor';

            return redirect()->route($targetRoute, $record);
        } elseif ($validated['cetak_action'] === 'sj') {
            return redirect()->route('penjualan.surat-jalan', ['record' => $record->id, 'jenis' => $validated['jenis']]);
        } else {
            return redirect()->route('penjualan.cetak-semua', ['record' => $record->id, 'jenis' => $validated['jenis']]);
        }
    }

    /**
     * Cetak Invoice Resmi
     */
    public function printInvoiceResmi(Penjualan $record)
    {
        [$items, $grandTotal] = $this->resolvePenjualanItems($record, 'kantor');

        return view('penjualan.invoice-resmi', [
            'record' => $record,
            'items' => $items,
            'grandTotal' => $grandTotal,
        ]);
    }

    /**
     * Cetak Nota Kantor
     */
    public function printNotaKantor(Penjualan $record)
    {
        [$items, $grandTotal] = $this->resolvePenjualanItems($record, 'kantor');

        return view('penjualan.nota-kantor', [
            'record' => $record,
            'items' => $items,
            'grandTotal' => $grandTotal,
        ]);
    }

    /**
     * Cetak Nota Sales
     */
    public function printNotaSales(Penjualan $record)
    {
        [$items, $grandTotal] = $this->resolvePenjualanItems($record, 'sales');

        return view('penjualan.nota-sales', [
            'record' => $record,
            'items' => $items,
            'grandTotal' => $grandTotal,
        ]);
    }

    /**
     * Cetak Surat Jalan (SJ)
     */
    public function printSuratJalan(Penjualan $record, $jenis = 'kantor')
    {
        [$items, $grandTotal] = $this->resolvePenjualanItems($record, $jenis);

        return view('penjualan.surat-jalan', [
            'record' => $record,
            'nota' => $record,
            'items' => $items,
            'details' => $record->detail,
            'jenis' => $jenis,
        ]);
    }

    /**
     * Cetak Semua (SJ + Nota)
     */
    public function cetakSemua(Penjualan $record, $jenis = 'kantor')
    {
        [$items, $grandTotal] = $this->resolvePenjualanItems($record, $jenis);

        return view('penjualan.cetak-semua', [
            'record' => $record,
            'nota' => $record,
            'jenis' => $jenis,
            'items' => $items,
            'grandTotal' => $grandTotal,
            'details' => $record->detail,
        ]);
    }
}
