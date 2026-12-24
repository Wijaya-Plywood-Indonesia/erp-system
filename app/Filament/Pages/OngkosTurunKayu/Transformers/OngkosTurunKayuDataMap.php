<?php

namespace App\Filament\Pages\OngkosTurunKayu\Transformers;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Sheet "Turun Kayu" (Wijaya): per hari 3 baris kendaraan (Pikep, Truk, Fuso).
 *   m3 = jumlah kendaraan x kapasitas ; HARGA = TTL PKJ x tarif ; ONGKOS/M3 = HARGA / total m3
 * Jumlah kendaraan = jumlah kayu masuk (unik) per jenis kendaraan pada hari tersebut.
 */
class OngkosTurunKayuDataMap
{
    public const TARIF_PEKERJA_DEFAULT = 115000;

    /** Urutan & kapasitas (m3) per kendaraan, sesuai kolom E di Excel. */
    public const KENDARAAN = ['Pikep' => 3.5, 'Truk' => 9.5, 'Fuso' => 30.0];

    public static function make(Collection $turun, Carbon $start, Carbon $end, float $tarifPkj): array
    {
        $perHari = $turun->groupBy(fn ($t) => Carbon::parse($t->tanggal)->format('Y-m-d'));

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $tgl = $d->format('Y-m-d');
            $days[] = ['tanggal' => $tgl, 'blok' => self::blok($perHari->get($tgl), $tarifPkj)];
        }

        $blok = collect($days)->pluck('blok')->filter();
        $avg = fn ($k) => $blok->pluck($k)->filter(fn ($v) => $v !== null)->avg();

        return [
            'days' => $days,
            'summary' => [
                'hari' => $blok->count(),
                'total_kendaraan' => $blok->sum('total_kendaraan'),
                'total_m3' => $blok->sum('m3'),
                'total_biaya' => $blok->sum('harga'),
                'avg_pkj' => $blok->avg('ttl_pkj'),
                'avg_per_m3' => $avg('ongkos_per_m3'),
            ],
            'tarif' => ['pekerja' => $tarifPkj],
        ];
    }

    private static function blok(?Collection $list, float $tarifPkj): ?array
    {
        if (! $list || $list->isEmpty()) {
            return null;
        }

        // kayu masuk unik per jenis kendaraan
        $perJenis = [];
        $lain = [];
        foreach ($list->flatMap->detailTurunKayu as $d) {
            $km = $d->kayuMasuk;
            if (! $km) {
                continue;
            }
            $jenis = self::normalisasi($km->penggunaanKendaraanSupplier?->jenis_kendaraan);
            if ($jenis === null) {
                $lain[$km->id] = $km->penggunaanKendaraanSupplier?->jenis_kendaraan ?: '(kosong)';
                continue;
            }
            $perJenis[$jenis][$km->id] = true;
        }

        $rows = [];
        foreach (self::KENDARAAN as $nama => $kapasitas) {
            $jml = count($perJenis[$nama] ?? []);
            $rows[] = ['nama' => $nama, 'kapasitas' => $kapasitas, 'jumlah' => $jml, 'm3' => $jml * $kapasitas];
        }

        $m3 = array_sum(array_column($rows, 'm3'));
        $ttlPkj = $list->flatMap->pegawaiTurunKayu
            ->filter(fn ($p) => blank($p->izin))
            ->unique('id_pegawai')->count();
        $harga = $ttlPkj * $tarifPkj;

        $kendala = $list->pluck('kendala')->filter(fn ($k) => filled($k))->map(fn ($k) => trim($k))->values()->all();
        $peringatan = $lain
            ? ['Kendaraan "' . implode('", "', array_unique($lain)) . '" (' . count($lain) . ' kayu masuk) tidak dikenali dan tidak dihitung']
            : [];

        return [
            'rows' => $rows,
            'total_kendaraan' => array_sum(array_column($rows, 'jumlah')),
            'm3' => $m3,
            'ttl_pkj' => $ttlPkj,
            'harga' => $harga,
            'ongkos_per_m3' => $m3 > 0 ? $harga / $m3 : null,
            'kendala' => $kendala,
            'peringatan' => $peringatan,
        ];
    }

    /** "Pick-Up", "pickup", "Pikep" -> Pikep; "Truk" -> Truk; "Fuso" -> Fuso; lainnya null. */
    public static function normalisasi(?string $jenis): ?string
    {
        $j = preg_replace('/[^a-z]/', '', strtolower((string) $jenis));

        return match (true) {
            str_contains($j, 'pick'), str_contains($j, 'pikep') => 'Pikep',
            str_contains($j, 'fuso') => 'Fuso',
            str_contains($j, 'truk'), str_contains($j, 'truck') => 'Truk',
            default => null,
        };
    }
}
