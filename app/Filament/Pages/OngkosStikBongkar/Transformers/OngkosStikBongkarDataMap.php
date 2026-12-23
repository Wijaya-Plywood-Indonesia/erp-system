<?php

namespace App\Filament\Pages\OngkosStikBongkar\Transformers;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Struktur data sama dengan sheet "Stik + Bongkar" di Excel Wijaya.
 *
 * STIK    : ONGKOS/M3 = HARGA / m3 ; ONGKOS/LB = HARGA / lembar
 * BONGKAR : + ONGKOS MESIN (jumlah kedi x tarif kedi) ; ONGKOS/M3+MESIN = (HARGA + MESIN) / m3
 */
class OngkosStikBongkarDataMap
{
    public const TARIF_PEKERJA_DEFAULT = 115000;
    public const TARIF_KEDI_DEFAULT = 250000;

    /** Kode jenis kayu di Excel. Selain yang terdaftar: huruf pertama nama kayu. SESUAIKAN. */
    private const ALIAS_JENIS = [
        'sengon' => 's',
    ];

    public static function make(Collection $stik, Collection $bongkar, Carbon $start, Carbon $end, float $tarifPkj, float $tarifKedi): array
    {
        $stikPerHari = $stik->groupBy(fn ($p) => Carbon::parse($p->tanggal_produksi)->format('Y-m-d'));
        $bongkarPerHari = $bongkar->groupBy(fn ($p) => Carbon::parse($p->tanggal_actual_bongkar ?? $p->tanggal_bongkar)->format('Y-m-d'));

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $tgl = $d->format('Y-m-d');
            $days[] = [
                'tanggal' => $tgl,
                'stik'    => self::blokStik($stikPerHari->get($tgl), $tarifPkj),
                'bongkar' => self::blokBongkar($bongkarPerHari->get($tgl), $tarifPkj, $tarifKedi),
            ];
        }

        return [
            'days'    => $days,
            'summary' => ['stik' => self::ringkasan($days, 'stik'), 'bongkar' => self::ringkasan($days, 'bongkar')],
            'tarif'   => ['pekerja' => $tarifPkj, 'kedi' => $tarifKedi],
        ];
    }

    // ── STIK ────────────────────────────────────────────────────────────────────
    private static function blokStik(?Collection $list, float $tarifPkj): ?array
    {
        if (! $list || $list->isEmpty()) {
            return null;
        }

        $rows = self::barisUkuran(
            $list->flatMap->detailHasilStik->map(fn ($h) => [
                'ukuran' => $h->ukuran, 'kayu' => $h->jenisKayu?->nama_kayu, 'kw' => $h->kw, 'jml' => (int) $h->total_lembar, 'kedi' => null,
            ])
        );

        $ttlPkj = self::hitungPekerja($list->flatMap->detailPegawaiStik);
        $m3 = array_sum(array_column($rows, 'm3'));
        $byk = array_sum(array_column($rows, 'byk'));
        $harga = $ttlPkj * $tarifPkj;

        return [
            'rows' => $rows, 'overflow' => 0, 'peringatan' => self::peringatanKw($rows),
            'byk' => $byk, 'm3' => $m3,
            'ttl_pkj' => $ttlPkj, 'harga' => $harga,
            'ongkos_per_m3' => $m3 > 0 ? $harga / $m3 : null,
            'ongkos_per_lb' => $byk > 0 ? $harga / $byk : null,
            'kendala' => $list->pluck('kendala')->filter(fn ($k) => filled($k))->map(fn ($k) => trim($k))->values()->all(),
        ];
    }

    // ── BONGKAR KEDI ────────────────────────────────────────────────────────────
    private static function blokBongkar(?Collection $list, float $tarifPkj, float $tarifKedi): ?array
    {
        if (! $list || $list->isEmpty()) {
            return null;
        }

        $rows = self::barisUkuran(
            $list->flatMap(fn ($p) => $p->detailBongkarKedi->map(fn ($h) => [
                'ukuran' => $h->ukuran, 'kayu' => $h->jenisKayu?->nama_kayu, 'kw' => $h->kw, 'jml' => (int) $h->jumlah,
                'kedi' => self::labelKedi($h->kode_kedi ?: $p->kode_kedi ?: $p->mesin?->nama_mesin),
            ]))
        );

        // Satu orang yang ikut bongkar di dua kedi pada hari yang sama dihitung sekali
        $pegawai = $list->flatMap->detailPegawaiKedi
            ->filter(fn ($p) => ! (filled($p->ijin) && (blank($p->masuk) || blank($p->pulang))))
            ->unique('id_pegawai');
        $ttlPkj = $pegawai->count();

        $jmlMesin = collect($rows)->pluck('kedi')->filter()->unique()->count();
        $m3 = array_sum(array_column($rows, 'm3'));
        $byk = array_sum(array_column($rows, 'byk'));
        $harga = $ttlPkj * $tarifPkj;
        $ongkosMesin = $jmlMesin * $tarifKedi;

        $kendala = [];
        foreach ($list as $p) {
            foreach ($p->kendalaKedis as $k) {
                $waktu = ($k->waktu_mulai && $k->waktu_selesai)
                    ? $k->waktu_mulai->format('H:i') . '-' . $k->waktu_selesai->format('H:i') : null;
                $kendala[] = trim($k->kendala . ($k->durasi_menit ? " ({$k->durasi_menit} menit" . ($waktu ? ": {$waktu}" : '') . ')' : ''));
            }
            if ($p->kendalaKedis->isEmpty() && filled($p->kendala)) {
                $kendala[] = trim($p->kendala);
            }
        }

        return [
            'rows' => $rows, 'overflow' => 0, 'peringatan' => self::peringatanKw($rows),
            'byk' => $byk, 'm3' => $m3,
            'ttl_pkj' => $ttlPkj, 'jml_mesin' => $jmlMesin,
            'harga' => $harga, 'ongkos_mesin' => $ongkosMesin,
            'ongkos_per_m3' => $m3 > 0 ? $harga / $m3 : null,
            'ongkos_m3_mesin' => $m3 > 0 ? ($harga + $ongkosMesin) / $m3 : null,
            'ongkos_per_lb' => $byk > 0 ? ($harga + $ongkosMesin) / $byk : null,
            'kendala' => $kendala,
        ];
    }

    /**
     * Kelompokkan per (kedi, p, l, t, jenis, af?) dan pecah per KW 1-5.
     *
     * Aturan KW (kolom kw di database berupa teks bebas):
     *  - berisi "af" (af, afs, afm, afval)  -> kolom AF (cm), baris TERPISAH, volume = p x l x af / 1.000.000
     *  - angka 1-5 ("2", "KW 3")            -> kolom KW1..KW5
     *  - selain itu (kosong, "-", huruf lain) -> kolom KW5 dan DITANDAI sebagai peringatan,
     *    supaya tidak hilang diam-diam.
     * Label kedi hanya dicantumkan di baris pertama tiap kedi (seperti di Excel).
     */
    private static function barisUkuran(Collection $items): array
    {
        $rows = $items
            ->filter(fn ($i) => $i['ukuran'])
            ->map(function ($i) {
                [$tipe, $no] = self::klasifikasiKw($i['kw']);
                $i['tipe'] = $tipe;
                $i['no'] = $no;
                $i['kw_label'] = trim((string) $i['kw']) === '' ? '(kosong)' : trim((string) $i['kw']);

                return $i;
            })
            ->groupBy(fn ($i) => ($i['kedi'] ?? '') . '|' . $i['ukuran']->panjang . '|' . $i['ukuran']->lebar . '|' . $i['ukuran']->tebal . '|' . self::kodeJenis($i['kayu']) . '|' . ($i['tipe'] === 'af' ? 'af' : 'kw'))
            ->map(function ($g) {
                $u = $g->first()['ukuran'];
                $kw = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
                $af = 0;
                $lain = [];
                foreach ($g as $i) {
                    if ($i['tipe'] === 'af') {
                        $af += $i['jml'];
                    } else {
                        $kw[$i['no']] += $i['jml'];
                        if ($i['tipe'] === 'lain') {
                            $lain[] = $i['kw_label'];
                        }
                    }
                }
                [$p, $l, $t] = [(float) $u->panjang, (float) $u->lebar, (float) $u->tebal];
                $byk = array_sum($kw) + $af;                       // Excel: byk = SUM(kw1..kw5, af)
                $m3 = $af > 0
                    ? ($p * $l * $af) / 1000000                    // rumus af(cm)
                    : ($p * $l * $t * $byk) / 10000000;

                return [
                    'kedi' => $g->first()['kedi'], 'kedi_label' => null,
                    'p' => $p, 'l' => $l, 't' => $t,
                    'jenis' => self::kodeJenis($g->first()['kayu']),
                    'kw' => $kw, 'af' => $af, 'byk' => $byk, 'm3' => $m3,
                    'kw_lain' => array_values(array_unique($lain)),
                ];
            })
            ->sortBy(fn ($r) => sprintf('%s|%06.1f|%06.1f|%06.2f|%s|%d', $r['kedi'], $r['p'], $r['l'], $r['t'], $r['jenis'], $r['af'] > 0 ? 1 : 0))
            ->values()
            ->all();

        $prev = null;
        foreach ($rows as &$r) {
            $r['kedi_label'] = ($r['kedi'] && $r['kedi'] !== $prev) ? $r['kedi'] : null;
            $prev = $r['kedi'];
        }

        return $rows;
    }

    /** @return array{0:string,1:?int} [tipe 'af'|'kw'|'lain', nomor KW] */
    private static function klasifikasiKw($kw): array
    {
        $raw = strtolower(trim((string) $kw));

        if (str_contains($raw, 'af')) {
            return ['af', null];
        }
        if (preg_match('/^\D*([1-5])\D*$/', $raw, $m)) {
            return ['kw', (int) $m[1]];
        }

        return ['lain', 5];
    }

    /** Daftar KW tidak standar pada satu blok -> teks peringatan. */
    private static function peringatanKw(array $rows): array
    {
        $lain = collect($rows)->pluck('kw_lain')->flatten()->unique()->values();

        return $lain->isEmpty() ? [] : ['KW "' . $lain->implode('", "') . '" tidak standar, dimasukkan ke kolom KW5'];
    }

    private static function hitungPekerja($pegawai): int
    {
        return $pegawai
            ->filter(fn ($p) => ! (filled($p->ijin) && (blank($p->masuk) || blank($p->pulang))))
            ->count();
    }

    private static function ringkasan(array $days, string $sisi): array
    {
        $blok = collect($days)->pluck($sisi)->filter();
        $avg = fn ($k) => $blok->pluck($k)->filter(fn ($v) => $v !== null)->avg();

        return [
            'hari_produksi' => $blok->count(),
            'total_byk'     => $blok->sum('byk'),
            'total_m3'      => $blok->sum('m3'),
            'total_biaya'   => $blok->sum('harga') + $blok->sum('ongkos_mesin'),
            'avg_pkj'       => $blok->avg('ttl_pkj'),
            'avg_per_m3'    => $avg('ongkos_per_m3'),
            'avg_m3_mesin'  => $avg('ongkos_m3_mesin'),
            'avg_per_lb'    => $avg('ongkos_per_lb'),
        ];
    }

    public static function labelKedi(?string $kode): ?string
    {
        $k = strtoupper(trim((string) $kode));
        if ($k === '') {
            return null;
        }

        return preg_match('/^\d+$/', $k) ? "KEDI {$k}" : $k;
    }

    public static function kodeJenis(?string $nama): string
    {
        $nama = strtolower(trim((string) $nama));

        return $nama === '' ? 's' : (self::ALIAS_JENIS[$nama] ?? substr($nama, 0, 1));
    }
}
