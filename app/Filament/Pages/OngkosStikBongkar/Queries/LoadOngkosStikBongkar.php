<?php

namespace App\Filament\Pages\OngkosStikBongkar\Queries;

use App\Models\ProduksiKedi;
use App\Models\ProduksiStik;
use Illuminate\Database\Eloquent\Collection;

class LoadOngkosStikBongkar
{
    /** Produksi STIK dalam periode. */
    public static function stik(string $start, string $end): Collection
    {
        return ProduksiStik::query()
            ->with([
                'detailHasilStik.ukuran',
                'detailHasilStik.jenisKayu',
                'detailPegawaiStik',
            ])
            ->whereBetween('tanggal_produksi', [$start, $end])
            ->orderBy('tanggal_produksi')
            ->get();
    }

    /**
     * Produksi BONGKAR KEDI dalam periode.
     * Tanggal bongkar = tanggal_actual_bongkar, kalau kosong memakai tanggal_bongkar.
     */
    public static function bongkar(string $start, string $end): Collection
    {
        return ProduksiKedi::query()
            ->with([
                'mesin',
                'detailBongkarKedi.ukuran',
                'detailBongkarKedi.jenisKayu',
                'detailPegawaiKedi',
                'kendalaKedis',
            ])
            ->whereHas('detailBongkarKedi')
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('tanggal_actual_bongkar', [$start, $end])
                    ->orWhere(function ($q2) use ($start, $end) {
                        $q2->whereNull('tanggal_actual_bongkar')
                            ->whereBetween('tanggal_bongkar', [$start, $end]);
                    });
            })
            ->get();
    }
}
