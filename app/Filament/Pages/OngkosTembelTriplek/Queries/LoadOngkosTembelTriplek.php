<?php

namespace App\Filament\Pages\OngkosTembelTriplek\Queries;

use App\Models\BahanPenolongProduksi;
use App\Models\ProduksiTembeltriplek;
use Illuminate\Database\Eloquent\Collection;

class LoadOngkosTembelTriplek
{
    public static function produksi(string $start, string $end): Collection
    {
        return ProduksiTembeltriplek::query()
            ->with([
                'pegawaiTembeltriplek.pegawai',
                'bahanPenolongTembeltriplek',
                'hasilTembeltriplek.barangSetengahJadi.ukuran',
                'hasilTembeltriplek.barangSetengahJadi.grade',
            ])
            ->whereDate('tanggal', '>=', $start)
            ->whereDate('tanggal', '<=', $end)
            ->get();
    }

    /** Semua harga bahan; kategori "tembel" ditaruh terakhir supaya diutamakan. */
    public static function bahanPenolong(): array
    {
        return BahanPenolongProduksi::query()
            ->orderBy('id')
            ->get()
            ->sortBy(fn ($b) => str_contains(strtolower((string) $b->kategori_produksi), 'tembel') ? 1 : 0)
            ->map(fn ($b) => ['nama' => $b->nama_bahan_penolong, 'harga' => (float) $b->harga])
            ->values()->all();
    }
}
