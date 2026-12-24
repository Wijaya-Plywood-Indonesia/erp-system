<?php

namespace App\Filament\Pages\OngkosTembelTriplek\Transformers;

use App\Filament\Pages\OngkosHotpress\Transformers\OngkosHotpressDataMap as Hp;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Sheet "tembel triplek" Wahana. Satu blok per hari.
 *   ongkos tnp bahan = biaya pekerja / m3
 *   ongkos dg bahan  = (bahan kecuali solasi + bulanan) / m3   (persis rumus Excel)
 *   HARGA/M3 = TOTAL / m3          HARGA/LB = TOTAL / byk
 */
class OngkosTembelTriplekDataMap
{
    public const TARIF_PEKERJA_DEFAULT = 115000;
    public const TARIF_PENYUSUTAN = 635000;
    public const TARIF_BULANAN = 220000;

    // Di Excel kolom BANYAK untuk penyusutan & bulanan kosong. Isi 1 bila ingin dibebankan.
    public const JML_PENYUSUTAN = 0;
    public const JML_BULANAN = 0;

    /** Label Excel => harga cadangan dari sheet Master. */
    public const BAHAN = [
        'Lem Aruki (kg)' => 7770,
        'Lem Dover (kg)' => 7714.5,
        'Pewarna (gr)' => 33,
        'AIR' => 885,
        'HDR (gr)' => 13764,
        'TEPUNG BGS (kg)' => 4850,
        'Tepung PJP/industri  (kg)' => 3400,
        'Isi  Steples' => 1510,
        'Solasi Putih' => 2513.04,
    ];

    /** Pemakaian standar Excel (per 900 lembar), dipakai bila bahan tidak dicatat di sistem. */
    public const PER_900_LEMBAR = [
        'Lem Dover (kg)' => 20,
        'TEPUNG BGS (kg)' => 5,
    ];

    public static function make(Collection $produksi, array $bahanDb, float $tarif): array
    {
        $peta = [];
        foreach (self::BAHAN as $label => $_) {
            $peta[Hp::norm($label)] = $label;
        }
        $peta += Hp::ALIAS_BAHAN;

        $harga = self::BAHAN;
        foreach ($bahanDb as $b) {
            $label = $peta[Hp::norm($b['nama'])] ?? null;
            if (isset($harga[$label]) && $b['harga'] > 0) {
                $harga[$label] = $b['harga'];
            }
        }

        $blok = $produksi
            ->groupBy(fn ($p) => Carbon::parse($p->tanggal)->format('Y-m-d'))
            ->sortKeys()
            ->map(fn (Collection $list, string $tgl) => self::blok($tgl, $list, $peta, $harga, $tarif))
            ->filter()->values();

        return [
            'blok' => $blok->all(),
            'summary' => [
                'hari' => $blok->count(),
                'byk' => $blok->sum('byk'),
                'm3' => $blok->sum('m3'),
                'total' => $blok->sum('total'),
                'pkj' => $blok->avg('pkj'),
                'tnp_bahan' => $blok->avg('tnp_bahan'),
                'dg_bahan' => $blok->avg('dg_bahan'),
                'per_m3' => $blok->avg('per_m3'),
                'per_lb' => $blok->avg('per_lb'),
            ],
        ];
    }

    private static function blok(string $tgl, Collection $list, array $peta, array $harga, float $tarif): ?array
    {
        $hasil = $list->flatMap->hasilTembeltriplek;
        $tanpaUkuran = $hasil->filter(fn ($h) => ! $h->barangSetengahJadi?->ukuran)->sum('hasil');

        $rows = $hasil
            ->filter(fn ($h) => $h->barangSetengahJadi?->ukuran && $h->hasil > 0)
            ->groupBy(function ($h) {
                $u = $h->barangSetengahJadi->ukuran;

                return $u->panjang . '|' . $u->lebar . '|' . $u->tebal . '|' . $h->barangSetengahJadi->grade?->nama_grade;
            })
            ->map(function ($g) {
                $b = $g->first()->barangSetengahJadi;
                [$p, $l, $t] = [(float) $b->ukuran->panjang, (float) $b->ukuran->lebar, (float) $b->ukuran->tebal];
                $byk = (float) $g->sum('hasil');

                return ['p' => $p, 'l' => $l, 't' => $t, 'byk' => $byk, 'jenis' => strtoupper(trim((string) $b->grade?->nama_grade)), 'm3' => $p * $l * $t * $byk / 10000000];
            })
            ->values()->all();

        $pegawai = $list->flatMap->pegawaiTembeltriplek
            ->reject(fn ($p) => filled($p->ijin) && (blank($p->jam_masuk) || blank($p->jam_pulang)))
            ->unique('id_pegawai')
            ->map(fn ($p) => ['nama' => $p->pegawai?->nama_pegawai ?? 'Tanpa nama', 'ket' => trim((string) $p->keterangan)])
            ->values()->all();
        $pkj = count($pegawai);

        $byk = array_sum(array_column($rows, 'byk'));
        $m3 = array_sum(array_column($rows, 'm3'));

        $qty = [];
        $asing = [];
        foreach ($list->flatMap->bahanPenolongTembeltriplek as $b) {
            $label = $peta[Hp::norm($b->nama_bahan)] ?? null;
            if (! isset(self::BAHAN[$label])) {
                $asing[] = $b->nama_bahan;
                continue;
            }
            $qty[$label] = ($qty[$label] ?? 0) + (float) $b->jumlah;
        }
        $pakaiRumus = [];
        foreach (self::PER_900_LEMBAR as $label => $per900) {
            if (! isset($qty[$label]) && $byk > 0) {
                $qty[$label] = $per900 * $byk / 900;
                $pakaiRumus[] = $label;
            }
        }

        if (! $rows && ! $pkj && ! $qty) {
            return null;
        }

        $biaya = [];
        foreach ($qty as $label => $q) {
            $biaya[$label] = $q * $harga[$label];
        }
        $pekerja = $pkj * $tarif;
        $penyusutan = self::JML_PENYUSUTAN * self::TARIF_PENYUSUTAN;
        $bulanan = self::JML_BULANAN * self::TARIF_BULANAN;
        $total = array_sum($biaya) + $penyusutan + $bulanan + $pekerja;
        $solasi = $biaya['Solasi Putih'] ?? 0;

        $baris = [];
        foreach (self::BAHAN as $label => $_) {
            $baris[] = ['label' => $label, 'qty' => $qty[$label] ?? null, 'harga' => $harga[$label], 'total' => $biaya[$label] ?? 0];
        }
        $baris[] = ['label' => 'Penyusutan', 'qty' => self::JML_PENYUSUTAN ?: null, 'harga' => self::TARIF_PENYUSUTAN, 'total' => $penyusutan];
        $baris[] = ['label' => 'Bulanan', 'qty' => self::JML_BULANAN ?: null, 'harga' => self::TARIF_BULANAN, 'total' => $bulanan];
        $baris[] = ['label' => 'Pekerja', 'qty' => $pkj, 'harga' => $tarif, 'total' => $pekerja];

        return [
            'tanggal' => $tgl, 'baris' => $baris, 'rows' => $rows, 'pegawai' => $pegawai, 'pkj' => $pkj,
            'byk' => $byk, 'm3' => $m3, 'total' => $total,
            'tnp_bahan' => $m3 > 0 ? $pekerja / $m3 : null,
            'dg_bahan' => $m3 > 0 ? (array_sum($biaya) - $solasi + $bulanan) / $m3 : null,
            'per_m3' => $m3 > 0 ? $total / $m3 : null,
            'per_lb' => $byk > 0 ? $total / $byk : null,
            'keterangan' => $list->pluck('kendala')->map(fn ($k) => trim((string) $k))->filter()->unique()->values()->all(),
            'peringatan' => array_values(array_filter([
                $pakaiRumus ? 'Dihitung pakai rumus standar: ' . implode(', ', $pakaiRumus) : null,
                $asing ? 'Bahan tidak dihitung: ' . implode(', ', array_unique($asing)) : null,
                $tanpaUkuran > 0 ? "$tanpaUkuran lembar tanpa ukuran, tidak dihitung" : null,
                $pkj === 0 ? 'Belum ada data pekerja' : null,
            ])),
        ];
    }
}
