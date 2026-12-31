<?php

namespace App\Exports;

use App\Filament\Pages\OngkosDryer\Transformers\OngkosDryerDataMap as Map;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export Ongkos Dryer (Wijaya).
 *
 * Tidak membuat sheet dari nol: file template (hasil salinan sheet "Dryer" + "Master"
 * dari Excel asli) dibuka, lalu HANYA sel input yang diisi. Semua sel hitungan
 * (K, L, N, O, Q, R, S, AE, AF, AH, AI, AK, AL, AM, tanggal) tetap berupa RUMUS Excel,
 * jadi tampilan, merge, warna, dan perhitungannya sama persis dengan file aslinya.
 */
class OngkosDryerExport
{
    private const TEMPLATE = 'ongkos-dryer-wijaya.xlsx';

    /** Tiap hari = 6 baris, mulai baris 4. */
    private const BARIS_AWAL = 4;
    private const TINGGI_BLOK = 6;

    /** Kolom input per shift (sesuai header sheet Dryer). */
    private const KOLOM = [
        'pagi' => [
            'p' => 'B', 'l' => 'C', 't' => 'D', 'jenis' => 'E',
            'kw' => [1 => 'F', 2 => 'G', 3 => 'H', 4 => 'I'],
            'af' => 'J', 'pkj' => 'M', 'mesin' => 'P', 'ket' => 'T',
            'harga' => 'N', 'ongkos_mesin' => 'Q',
        ],
        'malam' => [
            'p' => 'V', 'l' => 'W', 't' => 'X', 'jenis' => 'Y',
            'kw' => [1 => 'Z', 2 => 'AA', 3 => 'AB', 4 => 'AC'],
            'af' => 'AD', 'pkj' => 'AG', 'mesin' => 'AJ', 'ket' => 'AN',
            'harga' => 'AH', 'ongkos_mesin' => 'AK',
        ],
    ];

    public static function download(array $laporan, Carbon $bulan, string $filename): StreamedResponse
    {
        $path = resource_path('excel-templates/' . self::TEMPLATE);
        if (! is_file($path)) {
            throw new \RuntimeException("Template Excel tidak ditemukan: {$path}");
        }
        $spreadsheet = IOFactory::load($path);
        $master = $spreadsheet->getSheetByName('Master') ?? throw new \RuntimeException("Sheet 'Master' tidak ada di template");
        $dryer  = $spreadsheet->getSheetByName('Dryer') ?? throw new \RuntimeException("Sheet 'Dryer' tidak ada di template");

        // Master!E1 = tanggal awal; kolom A (tanggal) di sheet Dryer adalah rumus dari sini
        $master->setCellValue('E1', Date::PHPToExcel($bulan->copy()->startOfMonth()->setTime(0, 0)));

        $tarifPkj   = (float) $laporan['tarif']['pekerja'];
        $tarifMesin = (float) $laporan['tarif']['mesin'];

        foreach ($laporan['days'] as $day) {
            $tgl = Carbon::parse($day['tanggal']);
            $idx = $tgl->day - 1;                       // hari ke-n = blok ke-n
            $top = self::BARIS_AWAL + $idx * self::TINGGI_BLOK;

            foreach (['pagi', 'malam'] as $shift) {
                $blok = $day[$shift] ?? null;
                if (! $blok) {
                    continue;
                }
                $c = self::KOLOM[$shift];

                // Baris ukuran (maks 6 sesuai layout Excel)
                foreach (array_slice($blok['rows'], 0, Map::MAX_BARIS) as $i => $r) {
                    $row = $top + $i;
                    $dryer->setCellValue($c['p'] . $row, $r['p']);
                    $dryer->setCellValue($c['l'] . $row, $r['l']);
                    $dryer->setCellValue($c['t'] . $row, $r['t']);
                    $dryer->setCellValue($c['jenis'] . $row, $r['jenis']);
                    if (($r['af'] ?? 0) > 0) {
                        $dryer->setCellValue($c['af'] . $row, $r['af']); // af(cm): m3 = p x l x af
                    }
                    foreach ($r['kw'] as $k => $jumlah) {
                        if ($jumlah > 0) {
                            $dryer->setCellValue($c['kw'][$k] . $row, $jumlah);
                        }
                    }
                }

                // Pekerja & mesin (sel merge: tulis di baris paling atas blok)
                $dryer->setCellValue($c['pkj'] . $top, $blok['ttl_pkj']);
                $dryer->setCellValue($c['mesin'] . $top, $blok['jml_mesin']);

                // Tarif: rumus asli =M4*115000 / =P4*335000. Hanya diubah bila tarif di sistem berbeda.
                if ($tarifPkj != Map::TARIF_PEKERJA_DEFAULT) {
                    $dryer->setCellValue($c['harga'] . $top, "={$c['pkj']}{$top}*{$tarifPkj}");
                }
                if ($tarifMesin != Map::TARIF_MESIN_DEFAULT) {
                    $dryer->setCellValue($c['ongkos_mesin'] . $top, "={$c['mesin']}{$top}*{$tarifMesin}");
                }

                // Keterangan / kendala: satu baris per kendala
                $ket = array_merge($blok['kendala'], $blok['peringatan'] ?? []);
                if ($blok['overflow'] > 0) {
                    $ket[] = "Ada {$blok['overflow']} ukuran lain yang tidak muat (maks " . Map::MAX_BARIS . " baris) - lihat di web";
                }
                foreach (array_slice($ket, 0, self::TINGGI_BLOK) as $i => $teks) {
                    $dryer->setCellValue($c['ket'] . ($top + $i), $teks);
                }
            }
        }

        // MIN & MAX "Ongkos per M3" di sebelah baris rata-rata: pagi (kolom O) di T, malam (kolom AI) di AN.
        // Nilai 0 (hari tanpa pekerja) tidak dihitung sebagai MIN.
        foreach (['O' => 'T', 'AI' => 'AN'] as $sumber => $tujuan) {
            $data = "{$sumber}4:{$sumber}189";
            $dryer->setCellValue("{$tujuan}2", "=IFERROR(SMALL({$data},COUNTIF({$data},0)+1),\"-\")");
            $dryer->setCellValue("{$tujuan}3", "=IFERROR(MAX({$data}),\"-\")");
            $dryer->getStyle("{$tujuan}2")->getNumberFormat()->setFormatCode('"MIN ONGKOS/M3: "#,##0');
            $dryer->getStyle("{$tujuan}3")->getNumberFormat()->setFormatCode('"MAX ONGKOS/M3: "#,##0');

            $gaya = $dryer->getStyle("{$tujuan}2:{$tujuan}3");
            $gaya->getFont()->setBold(true);
            $gaya->getFill()->setFillType('solid')->getStartColor()->setRGB('FFFF00');
            $gaya->getAlignment()->setHorizontal('left')->setVertical('center');
            $gaya->getBorders()->getAllBorders()->setBorderStyle('thin');
        }
        $dryer->getColumnDimension('AN')->setWidth(32);

        $spreadsheet->setActiveSheetIndexByName('Dryer');

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->setPreCalculateFormulas(true); // simpan hasil hitung supaya terbaca di preview/HP
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
