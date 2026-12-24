<?php

namespace App\Exports;

use App\Filament\Pages\OngkosPotAfalan\Transformers\OngkosPotAfalanDataMap as Map;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export sheet "Pot Afalan" (Wijaya) dengan mengisi template Excel asli.
 * Hanya sel input yang diisi; seluruh hitungan tetap rumus Excel.
 * Tiap hari = blok 10 baris (baris 4 + 10 x (hari-1)).
 */
class OngkosPotAfalanExport
{
    private const TEMPLATE = 'ongkos-pot-afalan-wijaya.xlsx';
    private const BARIS_AWAL = 4;
    private const TINGGI_BLOK = 10;

    private const KOLOM = [
        'siku'       => ['p' => 'B',  'l' => 'C',  't' => 'D',  'jenis' => 'E',  'jumlah' => 'F',  'pkj' => 'I',  'harga' => 'J'],
        'jelek'      => ['p' => 'P',  'l' => 'Q',  't' => 'R',  'jenis' => 'S',  'jumlah' => 'T',  'pkj' => 'W',  'harga' => 'X'],
        'guillotine' => ['p' => 'AC', 'l' => 'AD', 't' => 'AE', 'jenis' => 'AF', 'jumlah' => 'AG', 'pkj' => 'AK', 'harga' => 'AL'],
    ];

    public static function download(array $laporan, Carbon $bulan, string $filename): StreamedResponse
    {
        $path = resource_path('excel-templates/' . self::TEMPLATE);
        if (! is_file($path)) {
            throw new \RuntimeException("Template Excel tidak ditemukan: {$path}");
        }
        $spreadsheet = IOFactory::load($path);
        $master = $spreadsheet->getSheetByName('Master') ?? throw new \RuntimeException("Sheet 'Master' tidak ada di template");
        $sheet = $spreadsheet->getSheetByName('Pot Afalan') ?? throw new \RuntimeException("Sheet 'Pot Afalan' tidak ada di template");

        $master->setCellValue('E1', Date::PHPToExcel($bulan->copy()->startOfMonth()->setTime(0, 0)));
        $tarif = (float) $laporan['tarif']['pekerja'];

        foreach ($laporan['days'] as $day) {
            $top = self::BARIS_AWAL + (Carbon::parse($day['tanggal'])->day - 1) * self::TINGGI_BLOK;

            foreach (self::KOLOM as $kunci => $c) {
                $blok = $day[$kunci] ?? null;
                if (! $blok) {
                    continue;
                }

                foreach (array_slice($blok['rows'], 0, Map::MAX_BARIS) as $i => $r) {
                    $row = $top + $i;
                    $sheet->setCellValue($c['p'] . $row, $r['p']);
                    $sheet->setCellValue($c['l'] . $row, $r['l']);
                    $sheet->setCellValue($c['t'] . $row, $r['t']);
                    $sheet->setCellValue($c['jenis'] . $row, $r['jenis']);
                    $sheet->setCellValue($c['jumlah'] . $row, $r['jumlah']);
                }

                $sheet->setCellValue($c['pkj'] . $top, $blok['ttl_pkj']);
                if ($tarif != Map::TARIF_PEKERJA_DEFAULT) {
                    $sheet->setCellValue($c['harga'] . $top, "={$c['pkj']}{$top}*{$tarif}");
                }
            }
        }

        $spreadsheet->setActiveSheetIndexByName('Pot Afalan');

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->setPreCalculateFormulas(true);
            $writer->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
