<?php

namespace App\Filament\Pages\OngkosPilihNyusup\Transformers;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Sheet "pilih + nyusup" Wahana.
 *   m3 = p x l x t x byk / 10.000.000
 *   ongkos/m3 = (pekerja x tarif) / m3      ongkos/lembar = (pekerja x tarif) / byk
 */
class OngkosPilihNyusupDataMap
{
    public const TARIF_PEKERJA_DEFAULT = 115000;

    /** true: byk pilih = bagus + cacat (semua lembar yang dipilih). false: bagus saja. */
    public const HITUNG_CACAT = true;

    public static function pilih(Collection $produksi, float $tarif): array
    {
        return self::susun($produksi, 'PILIH', $tarif, function (Collection $list) {
            $hasil = $list->flatMap->hasilPilihPlywood;

            $baris = $hasil->map(fn ($h) => [
                'barang' => $h->barangSetengahJadiHp,
                'byk' => (float) $h->jumlah_bagus + (self::HITUNG_CACAT ? (float) $h->jumlah : 0),
            ]);

            // Rincian cacat per barang, mis. "9 M BETTER: pecah 9, benggang 2"
            $cacat = $hasil
                ->filter(fn ($h) => $h->jumlah > 0 && filled($h->jenis_cacat) && $h->barangSetengahJadiHp?->ukuran)
                ->groupBy(fn ($h) => ($h->barangSetengahJadiHp->ukuran->tebal + 0) . ' ' . self::jenisPilih($h->barangSetengahJadiHp))
                ->map(fn ($g, $nama) => $nama . ': ' . $g->groupBy('jenis_cacat')
                    ->map(fn ($x, $jenis) => $jenis . ' ' . ($x->sum('jumlah') + 0))
                    ->implode(', '))
                ->values();

            return [
                'baris' => $baris,
                'pegawai' => $list->flatMap->pegawaiPilihPlywood,
                'keterangan' => $list->pluck('kendala')->concat($cacat)->concat($hasil->pluck('ket')),
            ];
        }, fn ($b) => self::jenisPilih($b));
    }

    public static function nyusup(Collection $produksi, float $tarif): array
    {
        return self::susun($produksi, 'NYUSUP', $tarif, fn (Collection $list) => [
            'baris' => $list->flatMap->detailBarangDikerjakan->map(fn ($d) => [
                'barang' => $d->barangSetengahJadiHp,
                'byk' => (float) $d->hasil,
            ]),
            'pegawai' => $list->flatMap->pegawaiNyusup,
            'keterangan' => $list->pluck('kendala'),
        ], fn ($b) => strtoupper(trim((string) $b->grade?->nama_grade)));
    }

    /** "M BETTER LOCAL" / "S UTY": huruf depan jenis kayu + grade. */
    private static function jenisPilih($barang): string
    {
        $kayu = strtoupper(substr(trim((string) $barang->jenisBarang?->nama_jenis_barang), 0, 1));

        return trim($kayu . ' ' . strtoupper(trim((string) $barang->grade?->nama_grade)));
    }

    private static function susun(Collection $produksi, string $mesin, float $tarif, callable $ambil, callable $jenis): array
    {
        $blok = $produksi
            ->groupBy(fn ($p) => Carbon::parse($p->tanggal_produksi)->format('Y-m-d'))
            ->sortKeys()
            ->map(function (Collection $list, string $tgl) use ($mesin, $tarif, $ambil, $jenis) {
                $data = $ambil($list);
                $tanpaUkuran = $data['baris']->filter(fn ($h) => ! $h['barang']?->ukuran)->sum('byk');

                $rows = $data['baris']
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

                $pegawai = $data['pegawai']
                    ->reject(fn ($p) => filled($p->ijin) && (blank($p->masuk) || blank($p->pulang)))
                    ->unique('id_pegawai')
                    ->map(fn ($p) => ['nama' => $p->pegawai?->nama_pegawai ?? 'Tanpa nama', 'ket' => trim((string) $p->ket)])
                    ->values()->all();
                $pkj = count($pegawai);

                if (! $rows && ! $pkj) {
                    return null;
                }

                $byk = array_sum(array_column($rows, 'byk'));
                $m3 = array_sum(array_column($rows, 'm3'));
                $harga = $pkj * $tarif;

                return [
                    'tanggal' => $tgl, 'mesin' => $mesin, 'rows' => $rows,
                    'byk' => $byk, 'm3' => $m3, 'pkj' => $pkj, 'harga' => $harga,
                    'per_m3' => $m3 > 0 ? $harga / $m3 : null,
                    'per_lb' => $byk > 0 ? $harga / $byk : null,
                    'pegawai' => $pegawai,
                    'keterangan' => $data['keterangan']->map(fn ($k) => trim((string) $k))->filter()->unique()->values()->all(),
                    'peringatan' => array_values(array_filter([
                        $tanpaUkuran > 0 ? "$tanpaUkuran lembar tanpa ukuran, tidak dihitung" : null,
                        $pkj === 0 ? 'Belum ada data pekerja' : null,
                        ! $rows ? 'Belum ada hasil produksi' : null,
                    ])),
                ];
            })
            ->filter()->values();

        return [
            'blok' => $blok->all(),
            'summary' => [
                'hari' => $blok->count(),
                'byk' => $blok->sum('byk'),
                'm3' => $blok->sum('m3'),
                'pkj' => $blok->avg('pkj'),
                'per_m3' => $blok->avg('per_m3'),
                'per_lb' => $blok->avg('per_lb'),
            ],
        ];
    }
}
