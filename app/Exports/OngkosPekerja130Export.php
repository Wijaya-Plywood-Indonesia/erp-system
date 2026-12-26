<?php

namespace App\Exports;

/** Tampilan mengikuti sheet "130" Excel akunting: susunan sama dengan 260, tanpa kolom solasi. */
class OngkosPekerja130Export extends OngkosPekerja260Export
{
    protected const UKURAN = '130';
    protected const PAKAI_SOLASI = false;

    /** Sanji, Yuequn, lalu mesin lainnya */
    protected function urutan(string $kategori): int
    {
        return match (true) {
            str_contains($kategori, 'SANJI') => 0,
            str_contains($kategori, 'YUEQUN') => 1,
            default => 2,
        };
    }

    protected function judul(string $kategori): string
    {
        return 'Kupas 130 ' . ucwords(strtolower(str_replace('KUPASAN 130 - ', '', $kategori)));
    }
}
