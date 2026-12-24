<?php

namespace App\Filament\Pages\OngkosGrajiSanding\Queries;

use App\Models\ProduksiGrajitriplek;
use App\Models\ProduksiSanding;
use Illuminate\Database\Eloquent\Collection;

class LoadOngkosGrajiSanding
{
    private const BARANG = ['ukuran', 'grade.kategoriBarang'];

    public static function graji(string $start, string $end, string $shift): Collection
    {
        return ProduksiGrajitriplek::query()
            ->with(array_merge(
                ['pegawaiGrajiTriplek.pegawaiGrajiTriplek', 'kendalaGrajiTripleks'],
                array_map(fn ($r) => "hasilGrajiTriplek.barangSetengahJadiHp.$r", self::BARANG),
                ['hasilGrajiTriplek.children'],
            ))
            ->whereDate('tanggal_produksi', '>=', $start)
            ->whereDate('tanggal_produksi', '<=', $end)
            ->whereRaw('LOWER(shift) = ?', [$shift])
            ->get();
    }

    public static function sanding(string $start, string $end, string $shift): Collection
    {
        return ProduksiSanding::query()
            ->with(array_merge(
                ['mesin', 'pegawaiSandings.pegawai', 'kendalaSandings'],
                array_map(fn ($r) => "hasilSandings.barangSetengahJadi.$r", self::BARANG),
            ))
            ->whereDate('tanggal', '>=', $start)
            ->whereDate('tanggal', '<=', $end)
            ->whereRaw('LOWER(shift) = ?', [$shift])
            ->get();
    }
}
