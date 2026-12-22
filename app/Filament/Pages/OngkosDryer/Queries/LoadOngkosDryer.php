<?php

namespace App\Filament\Pages\OngkosDryer\Queries;

use App\Models\ProduksiPressDryer;
use Illuminate\Database\Eloquent\Collection;

class LoadOngkosDryer
{
    /**
     * Ambil semua produksi dryer (pagi & malam) dalam satu periode,
     * lengkap dengan hasil, pegawai, mesin, dan kendala.
     */
    public static function fetch(string $startDate, string $endDate): Collection
    {
        return ProduksiPressDryer::query()
            ->with([
                'detailHasils.ukuran',
                'detailHasils.jenisKayu',
                'detailPegawais',
                'detailMesins.mesin',
                'kendalaPressDryers',
            ])
            ->whereBetween('tanggal_produksi', [$startDate, $endDate])
            ->orderBy('tanggal_produksi')
            ->get();
    }
}
