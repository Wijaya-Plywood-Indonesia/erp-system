<?php

namespace App\Filament\Pages\OngkosDryer\Transformers;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Mengubah data produksi dryer menjadi struktur yang SAMA dengan sheet "Dryer" di Excel:
 * per tanggal -> per shift (pagi/malam) -> baris ukuran (p, l, t, jenis, kw1-4)
 * + TTL PKJ, jumlah mesin, dan rumus ongkos.
 *
 * Rumus (identik dengan Excel):
 *   m3             = p * l * t * byk / 10.000.000
 *   HARGA          = TTL PKJ * tarif pekerja
 *   ONGKOS/M3      = HARGA / total m3 hari itu
 *   ONGKOS MESIN   = jumlah mesin * tarif mesin
 *   ONGKOS/M3+MSN  = (HARGA + ONGKOS MESIN) / total m3 hari itu
 *   ONGKOS/LB      = (HARGA + ONGKOS MESIN) / total lembar hari itu
 */
class OngkosDryerDataMap
{
    public const TARIF_PEKERJA_DEFAULT = 115000;
    public const TARIF_MESIN_DEFAULT = 335000;

    /** Excel hanya menyediakan 6 baris ukuran per shift per hari. */
    public const MAX_BARIS = 6;

    /** Penulisan kode jenis kayu di Excel ('s' = sengon). Selain ini: huruf pertama. */
    private const ALIAS_JENIS = [
        'sengon' => 's',
    ];

    public static function make(Collection $produksis, Carbon $start, Carbon $end, float $tarifPkj, float $tarifMesin): array
    {
        // Gabungkan per tanggal + shift (jaga-jaga kalau ada lebih dari satu produksi)
        $grup = $produksis->groupBy(fn ($p) => $p->tanggal_produksi->format('Y-m-d') . '|' . strtolower($p->shift));

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $tgl = $d->format('Y-m-d');
            $days[] = [
                'tanggal' => $tgl,
                'pagi'    => self::blok($grup->get("{$tgl}|pagi"), $tarifPkj, $tarifMesin),
                'malam'   => self::blok($grup->get("{$tgl}|malam"), $tarifPkj, $tarifMesin),
            ];
        }

        return [
            'days'    => $days,
            'summary' => self::ringkasan($days),
            'tarif'   => ['pekerja' => $tarifPkj, 'mesin' => $tarifMesin],
        ];
    }

    private static function blok(?Collection $list, float $tarifPkj, float $tarifMesin): ?array
    {
        if (! $list || $list->isEmpty()) {
            return null;
        }

        // ── Baris ukuran: kelompokkan per p-l-t-jenis, pecah per KW ──────────────
        $baris = $list->flatMap->detailHasils
            ->groupBy(function ($h) {
                $u = $h->ukuran;
                return ($u->panjang ?? 0) . '|' . ($u->lebar ?? 0) . '|' . ($u->tebal ?? 0) . '|' . self::kodeJenis($h->jenisKayu?->nama_kayu);
            })
            ->map(function ($items) {
                $u = $items->first()->ukuran;
                $kw = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
                foreach ($items as $h) {
                    $k = (int) $h->kw;
                    if ($k >= 1 && $k <= 4) {
                        $kw[$k] += (int) $h->isi;
                    }
                }
                $byk = array_sum($kw);
                $p = (float) ($u->panjang ?? 0);
                $l = (float) ($u->lebar ?? 0);
                $t = (float) ($u->tebal ?? 0);

                return [
                    'p' => $p, 'l' => $l, 't' => $t,
                    'jenis' => self::kodeJenis($items->first()->jenisKayu?->nama_kayu),
                    'kw' => $kw,
                    'byk' => $byk,
                    'm3' => ($p * $l * $t * $byk) / 10000000,
                ];
            })
            ->sortBy(fn ($r) => sprintf('%06.1f|%06.1f|%06.2f|%s', $r['p'], $r['l'], $r['t'], $r['jenis']))
            ->values()
            ->all();

        $totalM3  = array_sum(array_column($baris, 'm3'));
        $totalByk = array_sum(array_column($baris, 'byk'));

        // ── Pekerja & mesin ──────────────────────────────────────────────────────
        $ttlPkj = $list->flatMap->detailPegawais
            ->filter(fn ($p) => ! (filled($p->ijin) && (blank($p->masuk) || blank($p->pulang))))
            ->count();
        $jmlMesin = $list->flatMap->detailMesins->count();

        $harga = $ttlPkj * $tarifPkj;
        $ongkosMesin = $jmlMesin * $tarifMesin;

        // ── Kendala → keterangan (satu baris per kendala, seperti kolom T di Excel) ──
        $kendala = [];
        foreach ($list as $p) {
            foreach ($p->kendalaPressDryers as $k) {
                $waktu = ($k->waktu_mulai && $k->waktu_selesai)
                    ? $k->waktu_mulai->format('H:i') . '-' . $k->waktu_selesai->format('H:i')
                    : null;
                $kendala[] = trim($k->kendala
                    . ($k->durasi_menit ? " ({$k->durasi_menit} menit" . ($waktu ? ": {$waktu}" : '') . ')' : ''));
            }
            if (blank($p->kendalaPressDryers) && filled($p->kendala)) {
                $kendala[] = trim($p->kendala);
            }
        }

        return [
            'rows'            => $baris,
            'overflow'        => max(0, count($baris) - self::MAX_BARIS),
            'byk'             => $totalByk,
            'm3'              => $totalM3,
            'ttl_pkj'         => $ttlPkj,
            'jml_mesin'       => $jmlMesin,
            'harga'           => $harga,
            'ongkos_mesin'    => $ongkosMesin,
            'ongkos_per_m3'   => $totalM3 > 0 ? $harga / $totalM3 : null,
            'ongkos_m3_mesin' => $totalM3 > 0 ? ($harga + $ongkosMesin) / $totalM3 : null,
            'ongkos_per_lb'   => $totalByk > 0 ? ($harga + $ongkosMesin) / $totalByk : null,
            'kendala'         => $kendala,
        ];
    }

    /** Ringkasan bulanan per shift — sama dengan baris rata-rata (baris 3) di Excel. */
    private static function ringkasan(array $days): array
    {
        $hasil = [];
        foreach (['pagi', 'malam'] as $shift) {
            $blok = collect($days)->pluck($shift)->filter();
            $hasil[$shift] = [
                'hari_produksi'   => $blok->count(),
                'total_byk'       => $blok->sum('byk'),
                'total_m3'        => $blok->sum('m3'),
                'total_biaya'     => $blok->sum('harga') + $blok->sum('ongkos_mesin'),
                'avg_pkj'         => $blok->avg('ttl_pkj'),
                'avg_per_m3'      => $blok->pluck('ongkos_per_m3')->filter(fn ($v) => $v !== null)->avg(),
                'avg_m3_mesin'    => $blok->pluck('ongkos_m3_mesin')->filter(fn ($v) => $v !== null)->avg(),
                'avg_per_lb'      => $blok->pluck('ongkos_per_lb')->filter(fn ($v) => $v !== null)->avg(),
            ];
        }

        return $hasil;
    }

    public static function kodeJenis(?string $nama): string
    {
        $nama = strtolower(trim((string) $nama));
        if ($nama === '') {
            return 's';
        }

        return self::ALIAS_JENIS[$nama] ?? substr($nama, 0, 1);
    }
}
