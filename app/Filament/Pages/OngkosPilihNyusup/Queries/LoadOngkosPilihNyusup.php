<?php

namespace App\Filament\Pages\OngkosPilihNyusup\Queries;

use App\Models\ProduksiNyusup;
use App\Models\ProduksiPilihPlywood;
use Illuminate\Database\Eloquent\Collection;

class LoadOngkosPilihNyusup
{
    private const BARANG = ['ukuran', 'grade', 'jenisBarang'];

    public static function pilih(string $start, string $end): Collection
    {
        return ProduksiPilihPlywood::query()
            ->with(array_merge(
                ['pegawaiPilihPlywood.pegawai'],
                array_map(fn ($r) => "hasilPilihPlywood.barangSetengahJadiHp.$r", self::BARANG),
            ))
            ->whereDate('tanggal_produksi', '>=', $start)
            ->whereDate('tanggal_produksi', '<=', $end)
            ->get();
    }

    public static function nyusup(string $start, string $end): Collection
    {
        return ProduksiNyusup::query()
            ->with(array_merge(
                ['pegawaiNyusup.pegawai'],
                array_map(fn ($r) => "detailBarangDikerjakan.barangSetengahJadiHp.$r", self::BARANG),
            ))
            ->whereDate('tanggal_produksi', '>=', $start)
            ->whereDate('tanggal_produksi', '<=', $end)
            ->get();
    }
}
