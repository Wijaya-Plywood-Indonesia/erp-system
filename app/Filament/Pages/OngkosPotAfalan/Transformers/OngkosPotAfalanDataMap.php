<?php

namespace App\Filament\Pages\OngkosPotAfalan\Transformers;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Sheet "Pot Afalan" (Wijaya): tiga tabel per hari, masing-masing maksimal 10 baris ukuran.
 *   POT AFF SIKU   : jumlah = tinggi
 *   POT AFF JELEK  : jumlah = tinggi (kolom kw4)
 *   GUILLOTINE     : jumlah = jumlah hasil (kolom kw3)
 * Rumus (sama dengan Excel):
 *   m3 = p x l x jumlah / 1.000.000        (jumlah = tinggi dalam cm, tebal tidak dipakai)
 *   HARGA = TTL PKJ x tarif ; ONGKOS/M3 = HARGA / m3 ; ONGKOS/LB = HARGA / jumlah
 */
class OngkosPotAfalanDataMap
{
    public const TARIF_PEKERJA_DEFAULT = 115000;
    public const MAX_BARIS = 10;

    /** Kode jenis kayu di Excel. Selain yang terdaftar: huruf pertama. SESUAIKAN bila perlu. */
    private const ALIAS_JENIS = [
        'sengon' => 's',
        'waru' => 'wr',
        'meranti' => 'mh',
        'jabon' => 'j',
    ];

    public const TABEL = [
        'siku'       => ['judul' => 'Pot Aff Siku',  'detail' => 'detailBarangDikerjakanPotSiku',  'jumlah' => 'tinggi', 'pegawai' => 'pegawaiPotSiku'],
        'jelek'      => ['judul' => 'Pot Aff Jelek', 'detail' => 'detailBarangDikerjakanPotJelek', 'jumlah' => 'tinggi', 'pegawai' => 'pegawaiPotJelek'],
        'guillotine' => ['judul' => 'Guillotine',    'detail' => 'hasilGuellotine',                'jumlah' => 'jumlah', 'pegawai' => 'pegawaiGuellotine'],
    ];

    public static function make(array $sumber, Carbon $start, Carbon $end, float $tarifPkj): array
    {
        $grup = [];
        foreach (self::TABEL as $kunci => $_) {
            $grup[$kunci] = ($sumber[$kunci] ?? collect())
                ->groupBy(fn ($p) => Carbon::parse($p->tanggal_produksi)->format('Y-m-d'));
        }

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $tgl = $d->format('Y-m-d');
            $hari = ['tanggal' => $tgl];
            foreach (self::TABEL as $kunci => $cfg) {
                $hari[$kunci] = self::blok($grup[$kunci]->get($tgl), $cfg, $tarifPkj);
            }
            $days[] = $hari;
        }

        $summary = [];
        foreach (self::TABEL as $kunci => $_) {
            $summary[$kunci] = self::ringkasan($days, $kunci);
        }

        return ['days' => $days, 'summary' => $summary, 'tarif' => ['pekerja' => $tarifPkj]];
    }

    private static function blok(?Collection $list, array $cfg, float $tarifPkj): ?array
    {
        if (! $list || $list->isEmpty()) {
            return null;
        }

        $rows = $list->flatMap->{$cfg['detail']}
            ->filter(fn ($h) => $h->ukuran)
            ->groupBy(fn ($h) => $h->ukuran->panjang . '|' . $h->ukuran->lebar . '|' . $h->ukuran->tebal . '|' . self::kodeJenis($h->jenisKayu?->nama_kayu))
            ->map(function ($g) use ($cfg) {
                $u = $g->first()->ukuran;
                [$p, $l, $t] = [(float) $u->panjang, (float) $u->lebar, (float) $u->tebal];
                $jml = (float) $g->sum(fn ($h) => (float) $h->{$cfg['jumlah']});

                return [
                    'p' => $p, 'l' => $l, 't' => $t,
                    'jenis' => self::kodeJenis($g->first()->jenisKayu?->nama_kayu),
                    'jumlah' => $jml,
                    'm3' => ($p * $l * $jml) / 1000000,
                ];
            })
            ->sortBy(fn ($r) => sprintf('%06.1f|%06.1f|%06.2f|%s', $r['p'], $r['l'], $r['t'], $r['jenis']))
            ->values()->all();

        $ttlPkj = $list->flatMap->{$cfg['pegawai']}
            ->filter(fn ($p) => ! (filled($p->ijin) && (blank($p->masuk) || blank($p->pulang))))
            ->unique('id_pegawai')->count();

        $m3 = array_sum(array_column($rows, 'm3'));
        $byk = array_sum(array_column($rows, 'jumlah'));
        $harga = $ttlPkj * $tarifPkj;

        return [
            'rows' => $rows,
            'overflow' => max(0, count($rows) - self::MAX_BARIS),
            'byk' => $byk, 'm3' => $m3,
            'ttl_pkj' => $ttlPkj, 'harga' => $harga,
            'ongkos_per_m3' => $m3 > 0 ? $harga / $m3 : null,
            'ongkos_per_lb' => $byk > 0 ? $harga / $byk : null,
            'kendala' => $list->pluck('kendala')->filter(fn ($k) => filled($k))->map(fn ($k) => trim($k))->values()->all(),
        ];
    }

    private static function ringkasan(array $days, string $tabel): array
    {
        $blok = collect($days)->pluck($tabel)->filter();
        $avg = fn ($k) => $blok->pluck($k)->filter(fn ($v) => $v !== null)->avg();

        return [
            'hari_produksi' => $blok->count(),
            'total_byk' => $blok->sum('byk'),
            'total_m3' => $blok->sum('m3'),
            'total_biaya' => $blok->sum('harga'),
            'avg_pkj' => $blok->avg('ttl_pkj'),
            'avg_per_m3' => $avg('ongkos_per_m3'),
            'avg_per_lb' => $avg('ongkos_per_lb'),
        ];
    }

    public static function kodeJenis(?string $nama): string
    {
        $nama = strtolower(trim((string) $nama));

        return $nama === '' ? 's' : (self::ALIAS_JENIS[$nama] ?? substr($nama, 0, 1));
    }
}
