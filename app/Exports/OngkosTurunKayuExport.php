<?php

namespace App\Exports;

use App\Filament\Pages\OngkosTurunKayu\Transformers\OngkosTurunKayuDataMap as Map;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export sheet "Turun Kayu" (Wijaya) memakai template Excel asli. Hanya input yang diisi:
 *   F = jumlah kendaraan (per baris Pikep/Truk/Fuso), I = TTL PKJ, L = keterangan.
 * G, H, J, K dan tanggal tetap RUMUS Excel. Tiap hari = 3 baris (baris 4 + 3 x (hari-1)).
 */
class OngkosTurunKayuExport
{
    private const TEMPLATE = 'ongkos-turun-kayu-wijaya.xlsx';
    private const BARIS_AWAL = 4;
    private const TINGGI_BLOK = 3;

    public static function download(array $laporan, Carbon $bulan, string $filename): StreamedResponse
    {
        $path = resource_path('excel-templates/' . self::TEMPLATE);
        if (! is_file($path)) {
            throw new \RuntimeException("Template Excel tidak ditemukan: {$path}");
        }
        $spreadsheet = IOFactory::load($path);
        $master = $spreadsheet->getSheetByName('Master') ?? throw new \RuntimeException("Sheet 'Master' tidak ada di template");
        $sheet = $spreadsheet->getSheetByName('Turun Kayu') ?? throw new \RuntimeException("Sheet 'Turun Kayu' tidak ada di template");

        $master->setCellValue('E1', Date::PHPToExcel($bulan->copy()->startOfMonth()->setTime(0, 0)));
        $tarif = (float) $laporan['tarif']['pekerja'];

        foreach ($laporan['days'] as $day) {
            $blok = $day['blok'] ?? null;
            if (! $blok) {
                continue;
            }
            $top = self::BARIS_AWAL + (Carbon::parse($day['tanggal'])->day - 1) * self::TINGGI_BLOK;

            foreach ($blok['rows'] as $i => $r) {
                if ($r['jumlah'] > 0) {
                    $sheet->setCellValue('F' . ($top + $i), $r['jumlah']);
                }
            }

            $sheet->setCellValue('I' . $top, $blok['ttl_pkj']);
            if ($tarif != Map::TARIF_PEKERJA_DEFAULT) {
                $sheet->setCellValue('J' . $top, "=I{$top}*{$tarif}");
            }

            $catatan = array_merge($blok['kendala'], $blok['peringatan']);
            if ($catatan) {
                $sheet->setCellValue('L' . $top, implode('; ', $catatan));
            }
        }

        $spreadsheet->setActiveSheetIndexByName('Turun Kayu');

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->setPreCalculateFormulas(true);
            $writer->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
