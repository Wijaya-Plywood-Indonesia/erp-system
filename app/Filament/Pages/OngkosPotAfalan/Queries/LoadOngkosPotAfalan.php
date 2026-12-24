<?php

namespace App\Filament\Pages\OngkosPotAfalan\Queries;

use App\Models\produksi_guellotine;
use App\Models\ProduksiPotJelek;
use App\Models\ProduksiPotSiku;
use Illuminate\Support\Collection;

class LoadOngkosPotAfalan
{
    /** @return array{siku: Collection, jelek: Collection, guillotine: Collection} */
    public static function fetch(string $start, string $end): array
    {
        return [
            'siku' => ProduksiPotSiku::query()
                ->with(['detailBarangDikerjakanPotSiku.ukuran', 'detailBarangDikerjakanPotSiku.jenisKayu', 'pegawaiPotSiku'])
                ->whereBetween('tanggal_produksi', [$start, $end])->get(),

            'jelek' => ProduksiPotJelek::query()
                ->with(['detailBarangDikerjakanPotJelek.ukuran', 'detailBarangDikerjakanPotJelek.jenisKayu', 'pegawaiPotJelek'])
                ->whereBetween('tanggal_produksi', [$start, $end])->get(),

            'guillotine' => produksi_guellotine::query()
                ->with(['hasilGuellotine.ukuran', 'hasilGuellotine.jenisKayu', 'pegawaiGuellotine'])
                ->whereBetween('tanggal_produksi', [$start, $end])->get(),
        ];
    }
}
