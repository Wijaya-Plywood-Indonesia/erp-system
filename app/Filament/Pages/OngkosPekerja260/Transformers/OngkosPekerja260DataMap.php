<?php

namespace App\Filament\Pages\OngkosPekerja260\Transformers;

use App\Models\HargaPegawai;
use Carbon\Carbon;

class OngkosPekerja260DataMap
{
    public static function make($collection): array
    {
        $results = [];

        // 1. Ambil Data Master Harga dengan Fallback 0
        $masterHargaPkj = HargaPegawai::first()->harga ?? 0;

        foreach ($collection as $produksi) {
            $namaMesin = strtoupper($produksi->mesin->nama_mesin ?? '');
            $kategoriLaporan = (str_contains($namaMesin, 'SPINDLESS') || str_contains($namaMesin, 'MERANTI'))
                ? "KUPASAN 260 - " . $namaMesin
                : "KUPASAN 130 - " . $namaMesin;

            $groupedDetails = $produksi->detailPaletRotary->groupBy(function ($item) {
                $u = $item->ukuran;
                $jenis = $item->penggunaanLahan?->lahan?->jenisKayu?->nama_jenis_barang ?? 'S';
                return ($u->panjang ?? 0) . '-' . ($u->lebar ?? 0) . '-' . ($u->tebal ?? 0) . '-' . $jenis;
            });

            // ============================================================
            // LOGIKA HITUNG AKUMULASI HARIAN (KOLEKTIF)
            // ============================================================
            $totalM3Harian = 0;
            $totalBykHarian = 0;

            foreach ($groupedDetails as $items) {
                $u = $items->first()->ukuran;
                $byk = $items->sum('total_lembar');

                // Rumus M3: (P * L * T * Qty) / 10^7
                $m3Baris = (($u->panjang ?? 0) * ($u->lebar ?? 0) * ($u->tebal ?? 0) * $byk) / 10000000;

                $totalM3Harian += $m3Baris;
                $totalBykHarian += $byk;
            }

            // Solasi = pemakaian nyata dari tab "Bahan Digunakan" (roll), bukan dari jumlah lembar
            $solasi = $produksi->bahanPenolongRotary->filter(fn ($b) => preg_match(
                '/tape|solasi|isolasi/i',
                $b->bahanPenolong->nama_bahan_penolong ?? $b->nama_bahan ?? ''
            ));
            $totalSolasi = (float) $solasi->sum('jumlah');
            $hargaSolasiTotal = (float) $solasi->sum(fn ($b) => $b->jumlah * ($b->bahanPenolong->harga ?? 0));
            $solasiPerM3 = $totalM3Harian > 0 ? $hargaSolasiTotal / $totalM3Harian : 0;
            $solasiPerLbr = $totalBykHarian > 0 ? $hargaSolasiTotal / $totalBykHarian : 0;

            $totalPekerja = $produksi->detailPegawaiRotary->count();
            $totalHargaPekerja = $masterHargaPkj * $totalPekerja;
            $ongkosMesin = (float) ($produksi->mesin->ongkos_mesin ?? 0);

            // ============================================================
            // PROSES MAPPING HASIL PER BARIS
            // ============================================================
            foreach ($groupedDetails as $items) {
                $first = $items->first();
                $u = $first->ukuran;
                $totalBanyak = $items->sum('total_lembar');
                $m3 = (($u->panjang ?? 0) * ($u->lebar ?? 0) * ($u->tebal ?? 0) * $totalBanyak) / 10000000;

                $results[] = [
                    'kategori_mesin' => $kategoriLaporan,
                    'tgl' => Carbon::parse($produksi->tgl_produksi)->format('Y-m-d'),
                    'tanggal' => Carbon::parse($produksi->tgl_produksi)->format('d-M'),
                    'p' => $u->panjang,
                    'l' => $u->lebar,
                    't' => $u->tebal,
                    'jenis' => strtoupper(substr($first->penggunaanLahan?->lahan?->jenisKayu?->nama_jenis_barang ?? 'S', 0, 1)),
                    'kw1' => $items->where('kw', '1')->sum('total_lembar'),
                    'kw2' => $items->where('kw', '2')->sum('total_lembar'),
                    'kw3' => $items->where('kw', '3')->sum('total_lembar'),
                    'kw4' => $items->where('kw', '4')->sum('total_lembar'),
                    'kw5' => $items->where('kw', '5')->sum('total_lembar'),
                    'byk' => $totalBanyak,
                    'm3' => $m3,
                    'ttl_pkj' => $totalPekerja,
                    'harga' => $totalHargaPekerja,
                    'total_solasi' => $totalSolasi,
                    'harga_solasi' => $hargaSolasiTotal,
                    'solasi_m3' => $solasiPerM3,
                    'solasi_lbr' => $solasiPerLbr,

                    // Logika Kolektif Aman
                    'ongkos_per_m3' => $totalM3Harian > 0 ? $totalHargaPekerja / $totalM3Harian : 0,
                    'ongkos_mesin' => $ongkosMesin,

                    // Rumus: (Gaji + Mesin + Solasi/m3), sama dengan Excel akunting / Total M3 Harian
                    'ongkos_m3_mesin' => $totalM3Harian > 0
                        ? ($totalHargaPekerja + $ongkosMesin + $solasiPerM3) / $totalM3Harian
                        : 0,

                    'ongkos_per_lb' => $totalBykHarian > 0 ? ($totalHargaPekerja + $ongkosMesin) / $totalBykHarian : 0,
                    'ket' => $produksi->kendala ?? '-',
                ];
            }
        }
        return $results;
    }
}
