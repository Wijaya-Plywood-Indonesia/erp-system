<?php

namespace App\Filament\Pages\OngkosHotpress\Queries;

use App\Models\BahanPenolongProduksi;
use App\Models\Mesin;
use App\Models\ProduksiHp;
use Illuminate\Database\Eloquent\Collection;

class LoadOngkosHotpress
{
    private const HASIL = [
        'barangSetengahJadi.ukuran',
        'barangSetengahJadi.grade.kategoriBarang',
        'barangSetengahJadi.jenisBarang',
    ];

    public static function produksi(string $start, string $end, string $shift): Collection
    {
        $hasil = fn ($rel) => array_map(fn ($r) => "{$rel}.{$r}", self::HASIL);

        return ProduksiHp::query()
            ->with(array_merge(
                ['bahanPenolongHp', 'detailPegawaiHp', 'kendalaHps'],
                $hasil('platformHasilHp'),
                $hasil('triplekHasilHp'),
            ))
            ->whereBetween('tanggal_produksi', [$start, $end])
            ->whereRaw('LOWER(shift) = ?', [strtolower($shift)])
            ->get();
    }

    /** Mesin kategori HOTPRESS untuk pilihan filter. */
    public static function mesinHotpress(): Collection
    {
        return Mesin::query()
            ->whereHas('kategoriMesin', fn ($q) => $q->where('nama_kategori_mesin', 'HOTPRESS'))
            ->orderBy('nama_mesin')
            ->get();
    }

    public static function bahanPenolong(): Collection
    {
        return BahanPenolongProduksi::query()
            ->whereRaw('LOWER(kategori_produksi) LIKE ?', ['%hot%'])   // "Hot Press"
            ->orderBy('id')
            ->get();
    }
}
