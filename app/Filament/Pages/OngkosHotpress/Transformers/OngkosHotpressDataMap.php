<?php

namespace App\Filament\Pages\OngkosHotpress\Transformers;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Sheet "HP" (Hotpress) Wijaya. Per hari satu blok 21 baris:
 *   bahan penolong (banyak x harga) + penyusutan mesin + bulanan + pekerja = TOTAL biaya
 *   hasil (p, l, t, byk, jenis) -> kubikasi = p x l x t x byk / 10.000.000
 * Rumus (sama dengan Excel):
 *   ongkos tanpa bahan = biaya pekerja / m3
 *   ongkos dg bahan    = total bahan / m3
 *   HARGA/M3 DG PKJ    = TOTAL / m3          HARGA/LB DG PKJ = TOTAL / byk
 */
class OngkosHotpressDataMap
{
    public const TARIF_PEKERJA_DEFAULT = 115000;
    public const PENYUSUTAN_DEFAULT = 635000;
    public const BULANAN_DEFAULT = 220000;
    public const MAX_BARIS = 20;

    /** Label bahan di Excel => [offset baris dalam blok, harga cadangan dari Master Excel]. */
    public const BAHAN = [
        'Lem PAI (kg)'      => [0, 7.881],
        'Lem Dover (kg)'    => [1, 7714.5],
        'Pewarna (gr)'      => [2, 33],
        'AIR'               => [3, 8.85],
        'HDR (gr)'          => [4, 13.764],
        'TEPUNG BGS (kg)'   => [5, 4850],
        'Lem aruki (kg)'    => [6, 7770],
        'Isi  Steples'      => [7, 1510],
        'Solasi Putih'      => [8, 2513.04],
        'Kalsium (kg)'      => [10, 1250],
        'Semen putih (kg)'  => [11, 1875],
        'Tepung (kg)'       => [12, 4750],
        'Lem PVAC (kg)'     => [13, 17750],
        'lem Dempul (kg)'   => [14, 5500],
    ];

    /**
     * Penulisan nama bahan di sistem yang berbeda dari Excel (nama ternormalisasi => label Excel).
     * Tambahkan di sini bila ada bahan lain yang tidak terbaca.
     */
    public const ALIAS_BAHAN = [
        'hadner'        => 'HDR (gr)',
        'hardener'      => 'HDR (gr)',
        'hdr'           => 'HDR (gr)',
        'isi staples'   => 'Isi  Steples',
        'isi steples'   => 'Isi  Steples',
        'staples'       => 'Isi  Steples',
        'semen'         => 'Semen putih (kg)',
        'semen putih'   => 'Semen putih (kg)',
    ];

    /**
     * @param array $opsi mesin_ids (array, kosong = semua), tarif_pekerja, penyusutan, bulanan, bahan_db (daftar [nama, harga])
     */
    public static function make(Collection $produksis, Carbon $start, Carbon $end, array $opsi): array
    {
        $perHari = $produksis->groupBy(fn ($p) => Carbon::parse($p->tanggal_produksi)->format('Y-m-d'));

        // Harga bahan akhir per label Excel:
        //   1) harga di menu Bahan Penolong Produksi (kategori Hot Press), dicocokkan lewat nama / alias
        //   2) bila tidak ada / 0 -> harga cadangan dari Master Excel
        // Bila ada beberapa baris dengan nama sama dan harga berbeda, dipakai baris TERBARU (id terbesar) + diberi tanda.
        $perNama = [];
        foreach ($opsi['bahan_db'] ?? [] as $row) {
            $perNama[self::norm($row['nama'])][] = (float) $row['harga'];
        }
        $harga = [];
        $hargaInfo = [];
        foreach (self::BAHAN as $label => [$offset, $default]) {
            $kunci = array_merge([self::norm($label)], array_keys(array_filter(self::ALIAS_BAHAN, fn ($l) => $l === $label)));
            $kandidat = [];
            foreach ($kunci as $k) {
                foreach ($perNama[$k] ?? [] as $h) {
                    $kandidat[] = $h;
                }
            }
            $kandidat = array_values(array_filter($kandidat, fn ($h) => $h > 0));
            $dipakai = $kandidat ? end($kandidat) : (float) $default;
            $harga[$label] = $dipakai;
            $hargaInfo[$label] = [
                'harga' => $dipakai,
                'sumber' => $kandidat ? 'sistem' : 'excel',
                'ganda' => count(array_unique($kandidat)) > 1 ? array_values(array_unique($kandidat)) : [],
                'excel' => (float) $default,
            ];
        }

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $tgl = $d->format('Y-m-d');
            $days[] = ['tanggal' => $tgl, 'blok' => self::blok($perHari->get($tgl), $opsi, $harga)];
        }

        $blok = collect($days)->pluck('blok')->filter();
        $avg = fn ($k) => $blok->pluck($k)->filter(fn ($v) => $v !== null)->avg();

        return [
            'days' => $days,
            'harga_bahan' => $harga,
            'harga_info' => $hargaInfo,
            'tarif' => [
                'pekerja' => $opsi['tarif_pekerja'], 'penyusutan' => $opsi['penyusutan'], 'bulanan' => $opsi['bulanan'],
            ],
            'summary' => [
                'hari' => $blok->count(),
                'total_byk' => $blok->sum('byk'),
                'total_m3' => $blok->sum('m3'),
                'total_biaya' => $blok->sum('total'),
                'avg_per_m3' => $avg('harga_per_m3'),
                'avg_per_lb' => $avg('harga_per_lb'),
                'avg_pkj' => $blok->avg('ttl_pkj'),
            ],
        ];
    }

    private static function blok(?Collection $list, array $opsi, array $harga): ?array
    {
        if (! $list || $list->isEmpty()) {
            return null;
        }

        $mesinIds = array_map('intval', $opsi['mesin_ids'] ?? []);
        $pakaiMesin = fn ($idMesin) => empty($mesinIds) || in_array((int) $idMesin, $mesinIds, true);

        // ── Hasil: platform + triplek ───────────────────────────────────────────
        $hasil = $list->flatMap(fn ($p) => $p->platformHasilHp->concat($p->triplekHasilHp))
            ->filter(fn ($h) => $pakaiMesin($h->id_mesin) && $h->barangSetengahJadi?->ukuran);

        $rows = $hasil
            ->groupBy(function ($h) {
                $u = $h->barangSetengahJadi->ukuran;

                return $u->panjang . '|' . $u->lebar . '|' . $u->tebal . '|' . self::labelJenis($h->barangSetengahJadi);
            })
            ->map(function ($g) {
                $b = $g->first()->barangSetengahJadi;
                [$p, $l, $t] = [(float) $b->ukuran->panjang, (float) $b->ukuran->lebar, (float) $b->ukuran->tebal];
                $byk = (float) $g->sum(fn ($h) => (float) $h->isi);

                return [
                    'p' => $p, 'l' => $l, 't' => $t, 'byk' => $byk,
                    'jenis' => self::labelJenis($b),
                    'm3' => ($p * $l * $t * $byk) / 10000000,
                ];
            })
            ->sortBy(fn ($r) => sprintf('%s|%06.2f|%06.1f|%06.1f', $r['jenis'], $r['t'], $r['p'], $r['l']))
            ->values()->all();

        $m3 = array_sum(array_column($rows, 'm3'));
        $byk = array_sum(array_column($rows, 'byk'));

        // ── Pekerja & mesin ─────────────────────────────────────────────────────
        $pegawai = $list->flatMap->detailPegawaiHp
            ->filter(fn ($p) => $pakaiMesin($p->id_mesin))
            ->filter(fn ($p) => ! (filled($p->ijin) && (blank($p->masuk) || blank($p->pulang))))
            ->unique('id_pegawai');
        $ttlPkj = $pegawai->count();

        // Mesin yang dihitung = mesin yang MENGHASILKAN produksi hari itu (sama dengan Excel).
        // Mesin yang hanya muncul di data pekerja tidak dihitung; dipakai hanya bila hari itu tidak ada hasil sama sekali.
        $jmlMesin = $hasil->pluck('id_mesin')->filter()->unique()->count();
        if ($jmlMesin === 0) {
            $jmlMesin = $pegawai->pluck('id_mesin')->filter()->unique()->count();
        }

        // ── Bahan penolong (dicocokkan ke baris bahan di Excel lewat nama) ───────
        $peta = [];
        foreach (self::BAHAN as $label => $_) {
            $peta[self::norm($label)] = $label;
        }
        foreach (self::ALIAS_BAHAN as $alias => $label) {
            $peta[$alias] = $label;
        }
        $bahan = [];
        $peringatan = [];
        foreach ($list->flatMap->bahanPenolongHp as $b) {
            $label = $peta[self::norm($b->nama_bahan)] ?? null;
            if ($label === null) {
                $peringatan[$b->nama_bahan] = true;
                continue;
            }
            $bahan[$label] = ($bahan[$label] ?? 0) + (float) $b->jumlah;
        }
        $totalBahan = 0.0;
        $bahanRows = [];
        foreach ($bahan as $label => $qty) {
            $biaya = $qty * $harga[$label];
            $totalBahan += $biaya;
            $bahanRows[] = ['label' => $label, 'qty' => $qty, 'harga' => $harga[$label], 'biaya' => $biaya];
        }
        $peringatanTeks = $peringatan
            ? ['Bahan tidak ada di Excel dan tidak dihitung: ' . implode(', ', array_keys($peringatan))]
            : [];
        if (! empty($mesinIds) && ($list->flatMap->bahanPenolongHp->isNotEmpty())) {
            $peringatanTeks[] = 'Bahan penolong dicatat per produksi, tidak per mesin (semua mesin ikut terhitung)';
        }
        if (count($rows) > self::MAX_BARIS) {
            $peringatanTeks[] = 'Ada ' . (count($rows) - self::MAX_BARIS) . ' baris hasil yang tidak muat di Excel (maks ' . self::MAX_BARIS . ')';
        }

        // ── Biaya lain ──────────────────────────────────────────────────────────
        $pekerja = $ttlPkj * $opsi['tarif_pekerja'];
        $penyusutan = $jmlMesin * $opsi['penyusutan'];
        $jmlBulanan = 1;                                   // Excel: Bulanan = 1 x tarif per hari (bukan per mesin)
        $bulanan = $jmlBulanan * $opsi['bulanan'];
        $totalLain = $penyusutan + $bulanan + $pekerja;
        $total = $totalBahan + $totalLain;

        $kendala = $list->flatMap->kendalaHps
            ->filter(fn ($k) => $pakaiMesin($k->mesin_id))
            ->map(fn ($k) => trim($k->kendala . ($k->durasi_menit ? " ({$k->durasi_menit} menit)" : '')))
            ->filter()->values()->all();

        return [
            'rows' => $rows,
            'bahan' => $bahan, 'bahan_rows' => $bahanRows,
            'jml_mesin' => $jmlMesin, 'jml_bulanan' => $jmlBulanan, 'ttl_pkj' => $ttlPkj,
            'total_bahan' => $totalBahan,
            'penyusutan' => $penyusutan, 'bulanan' => $bulanan, 'pekerja' => $pekerja,
            'total_lain' => $totalLain, 'total' => $total,
            'byk' => $byk, 'm3' => $m3,
            'ongkos_tnp_bahan' => $m3 > 0 ? $pekerja / $m3 : null,
            'ongkos_dg_bahan' => $m3 > 0 ? $totalBahan / $m3 : null,
            'harga_per_m3' => $m3 > 0 ? $total / $m3 : null,
            'harga_per_lb' => $byk > 0 ? $total / $byk : null,
            'kendala' => $kendala,
            'peringatan' => $peringatanTeks,
        ];
    }

    /** "TRIPLEK BETTER LOCAL": kategori (PLYWOOD ditulis TRIPLEK) + grade. */
    private static function labelJenis($barang): string
    {
        $kategori = strtoupper(trim((string) $barang->grade?->kategoriBarang?->nama_kategori));
        $kategori = $kategori === 'PLYWOOD' ? 'TRIPLEK' : $kategori;

        return trim($kategori . ' ' . strtoupper(trim((string) $barang->grade?->nama_grade)));
    }

    /** Samakan penulisan nama bahan: tanpa satuan "(kg)", huruf kecil, spasi tunggal. */
    public static function norm(?string $nama): string
    {
        $n = preg_replace('/\(.*?\)/', '', (string) $nama);

        return trim(preg_replace('/\s+/', ' ', strtolower($n)));
    }
}
