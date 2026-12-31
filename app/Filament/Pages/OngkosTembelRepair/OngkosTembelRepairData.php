<?php

namespace App\Filament\Pages\OngkosTembelRepair;

use App\Models\HargaPegawai;
use App\Models\ProduksiRepair;
use Carbon\Carbon;

/** Data ongkos tembel (produksi Repair), dikelompokkan per tebal + ukuran + jenis + kw, lalu per tanggal. */
class OngkosTembelRepairData
{
    private const TARIF_DEFAULT = 115000;

    public static function bulan(Carbon $bulan): array
    {
        $tarif = (float) (HargaPegawai::first()->harga ?? self::TARIF_DEFAULT);

        $produksi = ProduksiRepair::with([
            'detailHasilRepairs.ukuran',
            'detailHasilRepairs.modalRepair.jenisKayu',
            'detailHasilRepairs.jenisKayu',
            'detailHasilRepairs.rencanaPegawais',
            'bahanPenolongRepair.bahanPenolong',
        ])
            ->whereDate('tanggal', '>=', $bulan->copy()->startOfMonth()->toDateString())
            ->whereDate('tanggal', '<=', $bulan->copy()->endOfMonth()->toDateString())
            ->orderBy('tanggal')
            ->get();

        $blok = [];
        foreach ($produksi as $hari) {
            $tgl = Carbon::parse($hari->tanggal)->format('Y-m-d');
            $hasil = [];
            $kerja = []; // id pegawai => daftar kelompok yang dikerjakan hari itu

            foreach ($hari->detailHasilRepairs as $d) {
                $u = $d->ukuran;
                if (! $u || (int) $d->jumlah <= 0) {
                    continue;
                }
                $jenis = strtolower((string) ($d->modalRepair?->jenisKayu?->kode_kayu ?? $d->jenisKayu?->kode_kayu ?? '-'));
                $kw = strtolower((string) ($d->kw ?? '-'));
                $key = implode('|', [$u->tebal, $u->panjang, $u->lebar, $jenis, $kw]);

                $blok[$key] ??= [
                    'p' => (float) $u->panjang, 'l' => (float) $u->lebar, 't' => (float) $u->tebal,
                    'jenis' => $jenis, 'kw' => $kw, 'hari' => [],
                ];
                $hasil[$key] = ($hasil[$key] ?? 0) + (int) $d->jumlah;
                foreach ($d->rencanaPegawais as $rp) {
                    $kerja[$rp->id_pegawai][$key] = true;
                }
            }

            // Pekerja yang mengerjakan beberapa kelompok dibagi rata, supaya upahnya tidak terhitung dobel
            $pkj = [];
            foreach ($kerja as $kelompok) {
                foreach (array_keys($kelompok) as $key) {
                    $pkj[$key] = ($pkj[$key] ?? 0) + 1 / count($kelompok);
                }
            }

            // Solasi = pemakaian nyata hari itu, dibagi ke kelompok sesuai jumlah lembar
            $solasi = $hari->bahanPenolongRepair->filter(fn ($b) => preg_match(
                '/tape|solasi|isolasi/i',
                $b->bahanPenolong->nama_bahan_penolong ?? $b->nama_bahan ?? ''
            ));
            $roll = (float) $solasi->sum('jumlah');
            $harga = (float) $solasi->sum(fn ($b) => $b->jumlah * ($b->bahanPenolong->harga ?? 0));
            $totalByk = array_sum($hasil);

            foreach ($hasil as $key => $byk) {
                $b = $blok[$key];
                $orang = round($pkj[$key] ?? 0, 2);
                $bagian = $byk / $totalByk;
                $m3 = $b['p'] * $b['l'] * $b['t'] * $byk / 10000000;
                $upah = $orang * $tarif;
                $hargaSolasi = $harga * $bagian;
                $bagi = fn ($a, $c) => $c > 0 ? $a / $c : null;
                $perM3 = $bagi($upah, $m3);
                $perLbr = $bagi($upah, $byk);

                $blok[$key]['hari'][$tgl] = [
                    'byk' => $byk, 'm3' => $m3, 'pkj' => $orang, 'upah' => $upah, 'tarif' => $tarif,
                    'roll' => $roll * $bagian, 'harga_solasi' => $hargaSolasi,
                    'solasi_m3' => $bagi($hargaSolasi, $m3), 'solasi_lbr' => $bagi($hargaSolasi, $byk),
                    'per_m3' => $perM3,
                    'per_m3_solasi' => $perM3 === null ? null : $perM3 + $hargaSolasi / $m3,
                    'per_lbr' => $perLbr,
                    'per_lbr_solasi' => $perLbr === null ? null : $perLbr + $hargaSolasi / $byk,
                    'ket' => trim((string) $hari->kendala),
                ];
            }
        }

        uasort($blok, fn ($a, $b) => [$a['t'], $a['p'], $a['l'], $a['jenis'], $a['kw']]
            <=> [$b['t'], $b['p'], $b['l'], $b['jenis'], $b['kw']]);

        return array_values($blok);
    }
}
