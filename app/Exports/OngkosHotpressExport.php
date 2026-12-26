<?php

namespace App\Exports;

use App\Filament\Pages\OngkosHotpress\Transformers\OngkosHotpressDataMap as Map;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export sheet "HP" (Hotpress) Wijaya memakai template Excel asli.
 * Hanya sel input yang diisi (banyak bahan, p/l/t/byk/jenis, jumlah mesin & pekerja, tarif, catatan);
 * seluruh hitungan (harga bahan, total, kubikasi, harga/m3, harga/lb) tetap RUMUS Excel.
 * Tiap hari = blok 21 baris (baris 4 + 21 x (hari-1)).
 */
class OngkosHotpressExport
{
    private const TEMPLATE = 'ongkos-hp-wijaya.xlsx';
    private const BARIS_AWAL = 4;
    private const TINGGI_BLOK = 21;

    public static function download(array $laporan, Carbon $bulan, string $judul, string $filename): StreamedResponse
    {
        $path = resource_path('excel-templates/' . self::TEMPLATE);
        if (! is_file($path)) {
            throw new \RuntimeException("Template Excel tidak ditemukan: {$path}");
        }
        $spreadsheet = IOFactory::load($path);
        $master = $spreadsheet->getSheetByName('Master') ?? throw new \RuntimeException("Sheet 'Master' tidak ada di template");
        $sheet = $spreadsheet->getSheetByName('HP') ?? throw new \RuntimeException("Sheet 'HP' tidak ada di template");

        $master->setCellValue('E1', Date::PHPToExcel($bulan->copy()->startOfMonth()->setTime(0, 0)));
        $sheet->setCellValue('A1', $judul);

        // Harga bahan di Master (dipakai VLOOKUP di sheet HP) disamakan dengan harga di sistem
        $normHarga = [];
        foreach ($laporan['harga_bahan'] as $label => $harga) {
            $normHarga[Map::norm($label)] = $harga;
        }
        for ($r = 2; $r <= 53; $r++) {
            $nama = $master->getCell("A{$r}")->getValue();
            $key = Map::norm(is_string($nama) ? $nama : '');
            if ($key !== '' && isset($normHarga[$key])) {
                $master->setCellValue("B{$r}", $normHarga[$key]);
            }
        }

        $t = $laporan['tarif'];

        foreach ($laporan['days'] as $day) {
            $blok = $day['blok'] ?? null;
            if (! $blok) {
                continue;
            }
            $top = self::BARIS_AWAL + (Carbon::parse($day['tanggal'])->day - 1) * self::TINGGI_BLOK;

            // Banyak bahan
            foreach ($blok['bahan'] as $label => $qty) {
                $offset = Map::BAHAN[$label][0] ?? null;
                if ($offset !== null && $qty > 0) {
                    $sheet->setCellValue('C' . ($top + $offset), $qty);
                }
            }

            // Hasil (kolom F..J)
            foreach (array_slice($blok['rows'], 0, Map::MAX_BARIS) as $i => $r) {
                $row = $top + $i;
                $sheet->setCellValue("F{$row}", $r['p']);
                $sheet->setCellValue("G{$row}", $r['l']);
                $sheet->setCellValue("H{$row}", $r['t']);
                $sheet->setCellValue("I{$row}", $r['byk']);
                $sheet->setCellValue("J{$row}", $r['jenis']);
            }

            // Penyusutan, bulanan, pekerja: jumlah + tarif
            $sheet->setCellValue('C' . ($top + 16), $blok['jml_mesin']);
            $sheet->setCellValue('C' . ($top + 17), $blok['jml_bulanan']); // Bulanan = 1 per hari
            $sheet->setCellValue('C' . ($top + 18), $blok['ttl_pkj']);
            if ($t['penyusutan'] != Map::PENYUSUTAN_DEFAULT) {
                $sheet->setCellValue('D' . ($top + 16), $t['penyusutan']);
            }
            if ($t['bulanan'] != Map::BULANAN_DEFAULT) {
                $sheet->setCellValue('D' . ($top + 17), $t['bulanan']);
            }
            if ($t['pekerja'] != Map::TARIF_PEKERJA_DEFAULT) {
                $sheet->setCellValue('D' . ($top + 18), $t['pekerja']);
            }

            // Catatan di kolom P (di samping tabel)
            foreach (array_slice(array_merge($blok['kendala'], $blok['peringatan']), 0, Map::MAX_BARIS) as $i => $teks) {
                $sheet->setCellValue('P' . ($top + $i), $teks);
            }
        }

        $spreadsheet->setActiveSheetIndexByName('HP');

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->setPreCalculateFormulas(true);
            $writer->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
