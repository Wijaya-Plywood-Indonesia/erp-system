<?php

namespace App\Filament\Pages\OngkosGrajiSanding\Transformers;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Sheet "graji+sending" Wahana.
 *   m3 = p x l x t x byk / 10.000.000
 *   ongkos/m3 = (pekerja x tarif) / m3      ongkos/lembar = (pekerja x tarif) / byk
 *   ongkos/m3+mesin = (pekerja x tarif + ongkos mesin) / m3
 * Graji dihitung per hari, sanding per hari per mesin.
 */
class OngkosGrajiSandingDataMap
{
    public const TARIF_PEKERJA_DEFAULT = 115000;
    public const ONGKOS_MESIN = 650000;

    public static function graji(Collection $produksi, float $tarif): array
    {
        $blok = $produksi
            ->groupBy(fn ($p) => Carbon::parse($p->tanggal_produksi)->format('Y-m-d'))
            ->sortKeys()
            ->map(function (Collection $list, string $tgl) use ($tarif) {
                // Baris hasil gunting (parent_id) tidak dihitung lagi; lembar yang
                // dipotong dikembalikan ke barang asal = yang benar-benar digergaji.
                $hasil = $list->flatMap->hasilGrajiTriplek
                    ->whereNull('parent_id')
                    ->map(fn ($h) => [
                        'barang' => $h->barangSetengahJadiHp,
                        'byk' => (float) $h->isi + (float) $h->children->sum('jumlah_dipotong'),
                    ]);

                return self::blok(
                    $tgl, 'Graji Otomatis', $hasil,
                    $list->flatMap->pegawaiGrajiTriplek,
                    $list->pluck('kendala')->concat($list->flatMap->kendalaGrajiTripleks->pluck('kendala')),
                    fn ($b) => strtoupper(trim((string) $b->grade?->nama_grade)),
                    $tarif,
                );
            })
            ->filter()->values();

        return self::ringkas($blok);
    }

    public static function sanding(Collection $produksi, float $tarif): array
    {
        $blok = $produksi
            ->groupBy(fn ($p) => Carbon::parse($p->tanggal)->format('Y-m-d') . '|' . strtoupper((string) $p->mesin?->nama_mesin))
            ->sortKeys()
            ->map(function (Collection $list, string $key) use ($tarif) {
                [$tgl, $mesin] = explode('|', $key, 2);

                return self::blok(
                    $tgl, $mesin ?: 'TANPA MESIN',
                    $list->flatMap->hasilSandings->map(fn ($h) => [
                        'barang' => $h->barangSetengahJadi,
                        'byk' => (float) $h->kuantitas,
                    ]),
                    $list->flatMap->pegawaiSandings,
                    $list->pluck('kendala')->concat($list->flatMap->kendalaSandings->pluck('kendala')),
                    fn ($b) => strtoupper(trim($b->grade?->kategoriBarang?->nama_kategori . ' - ' . $b->grade?->nama_grade)),
                    $tarif,
                );
            })
            ->filter()->values();

        return self::ringkas($blok);
    }

    private static function blok(string $tgl, string $mesin, Collection $hasil, Collection $pegawai, Collection $kendala, callable $jenis, float $tarif): ?array
    {
        $tanpaUkuran = $hasil->filter(fn ($h) => ! $h['barang']?->ukuran)->sum('byk');

        $rows = $hasil
            ->filter(fn ($h) => $h['barang']?->ukuran && $h['byk'] > 0)
            ->groupBy(function ($h) use ($jenis) {
                $u = $h['barang']->ukuran;

                return $u->panjang . '|' . $u->lebar . '|' . $u->tebal . '|' . $jenis($h['barang']);
            })
            ->map(function (Collection $g) use ($jenis) {
                $barang = $g->first()['barang'];
                $u = $barang->ukuran;
                [$p, $l, $t] = [(float) $u->panjang, (float) $u->lebar, (float) $u->tebal];
                $byk = (float) $g->sum('byk');

                return ['p' => $p, 'l' => $l, 't' => $t, 'jenis' => $jenis($barang), 'byk' => $byk, 'm3' => $p * $l * $t * $byk / 10000000];
            })
            ->sortBy(fn ($r) => sprintf('%s|%06.2f', $r['jenis'], $r['t']))
            ->values()->all();

        $pkj = $pegawai
            ->reject(fn ($p) => filled($p->ijin) && (blank($p->masuk) || blank($p->pulang)))
            ->unique('id_pegawai');
        $nama = $pkj->map(fn ($p) => [
            'nama' => ($p->pegawai ?? $p->pegawaiGrajiTriplek)?->nama_pegawai ?? 'Tanpa nama',
            'ket' => trim((string) $p->ket),
        ])->values()->all();
        $pkj = count($nama);

        if (! $rows && ! $pkj) {
            return null;
        }

        $byk = array_sum(array_column($rows, 'byk'));
        $m3 = array_sum(array_column($rows, 'm3'));
        $harga = $pkj * $tarif;

        return [
            'tanggal' => $tgl, 'mesin' => $mesin, 'rows' => $rows,
            'byk' => $byk, 'm3' => $m3, 'pkj' => $pkj, 'harga' => $harga,
            'ongkos_mesin' => self::ONGKOS_MESIN,
            'per_m3' => $m3 > 0 ? $harga / $m3 : null,
            'per_lb' => $byk > 0 ? $harga / $byk : null,
            'per_m3_mesin' => $m3 > 0 ? ($harga + self::ONGKOS_MESIN) / $m3 : null,
            'pegawai' => $nama,
            'kendala' => $kendala->map(fn ($k) => trim((string) $k))->filter()->unique()->values()->all(),
            'peringatan' => array_values(array_filter([
                $tanpaUkuran > 0 ? "$tanpaUkuran lembar tanpa ukuran, tidak dihitung" : null,
                $pkj === 0 ? 'Belum ada data pekerja' : null,
                ! $rows ? 'Belum ada hasil produksi' : null,
            ])),
        ];
    }

    private static function ringkas(Collection $blok): array
    {
        return [
            'blok' => $blok->all(),
            'summary' => [
                'hari' => $blok->pluck('tanggal')->unique()->count(),
                'byk' => $blok->sum('byk'),
                'm3' => $blok->sum('m3'),
                'pkj' => $blok->avg('pkj'),
                'per_m3' => $blok->avg('per_m3'),
                'per_lb' => $blok->avg('per_lb'),
                'per_m3_mesin' => $blok->avg('per_m3_mesin'),
            ],
        ];
    }
}
