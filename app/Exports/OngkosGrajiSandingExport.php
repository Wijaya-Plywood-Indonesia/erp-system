<?php

namespace App\Exports;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Satu sheet per bagian + sheet Rekap. Hitungan tetap berupa rumus Excel. */
class OngkosGrajiSandingExport
{
    private const JUDUL = ['Tanggal', 'Mesin', 'p', 'l', 't', 'jenis', 'byk', 'm3', 'TTL PKJ', 'HARGA', 'ONGKOS PER M3', 'ONGKOS PER LB', 'ONGKOS MESIN', 'ONGKOS PER M3+mesin', 'Kendala'];

    public static function download(array $laporan, array $bagian, string $filename): StreamedResponse
    {
        $book = new Spreadsheet();
        $rekap = $book->getActiveSheet()->setTitle('Rekap');
        $rekap->fromArray(['Bagian', 'm3', 'ONGKOS PER M3', 'PEKERJA', 'ONGKOS PER M3+mesin', 'ONGKOS PER LB'], null, 'A1');
        $baris = 2;

        foreach ($bagian as $key => $nama) {
            $sheet = $book->createSheet()->setTitle($nama);
            $sheet->fromArray(self::JUDUL, null, 'A1');
            $r = 3; // baris 2 = ringkasan

            foreach ($laporan[$key]['blok'] ?? [] as $b) {
                $awal = $r;
                $rows = $b['rows'] ?: [null];
                $akhir = $awal + count($rows) - 1;

                foreach ($rows as $h) {
                    $sheet->setCellValue("A$r", Carbon::parse($b['tanggal'])->format('d/m/Y'));
                    $sheet->setCellValue("B$r", $b['mesin']);
                    if ($h) {
                        $sheet->fromArray([$h['p'], $h['l'], $h['t'], $h['jenis'], $h['byk']], null, "C$r", true);
                        $sheet->setCellValue("H$r", "=C$r*D$r*E$r*G$r/10000000");
                    }
                    $r++;
                }

                $m3 = "SUM(H$awal:H$akhir)";
                $byk = "SUM(G$awal:G$akhir)";
                $sheet->setCellValue("I$awal", $b['pkj']);
                $sheet->setCellValue("J$awal", $b['pkj'] > 0 ? "=I$awal*" . ($b['harga'] / $b['pkj']) : 0);
                $sheet->setCellValue("K$awal", "=IFERROR(J$awal/$m3,\"\")");
                $sheet->setCellValue("L$awal", "=IFERROR(J$awal/$byk,\"\")");
                $sheet->setCellValue("M$awal", $b['ongkos_mesin']);
                $sheet->setCellValue("N$awal", "=IFERROR((J$awal+M$awal)/$m3,\"\")");
                $sheet->setCellValue("O$awal", implode('; ', $b['kendala']));
                $sheet->getStyle("A$akhir:O$akhir")->getBorders()->getBottom()->setBorderStyle('medium');
            }

            $max = max($r - 1, 3);
            $sheet->setCellValue('F2', 'RINGKASAN');
            foreach (['G' => 'SUM', 'H' => 'SUM', 'I' => 'AVERAGE', 'K' => 'AVERAGE', 'L' => 'AVERAGE', 'N' => 'AVERAGE'] as $col => $fn) {
                $sheet->setCellValue("{$col}2", "=IFERROR($fn({$col}3:{$col}$max),\"\")");
            }
            $sheet->getStyle('A1:O2')->getFont()->setBold(true);
            $sheet->getStyle("H2:H$max")->getNumberFormat()->setFormatCode('#,##0.000');
            foreach (['G', 'J', 'K', 'L', 'M', 'N'] as $col) {
                $sheet->getStyle("{$col}2:{$col}$max")->getNumberFormat()->setFormatCode('#,##0');
            }
            foreach (range('A', 'N') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
            $sheet->getColumnDimension('O')->setWidth(60);
            $sheet->freezePane('A3');

            $rekap->setCellValue("A$baris", $nama);
            foreach (['B' => 'H', 'C' => 'K', 'D' => 'I', 'E' => 'N', 'F' => 'L'] as $ke => $dari) {
                $rekap->setCellValue("$ke$baris", "='$nama'!{$dari}2");
            }
            $baris++;
        }

        $rekap->getStyle('A1:F1')->getFont()->setBold(true);
        $rekap->getStyle('B2:B5')->getNumberFormat()->setFormatCode('#,##0.000');
        $rekap->getStyle('C2:F5')->getNumberFormat()->setFormatCode('#,##0');
        foreach (range('A', 'F') as $col) {
            $rekap->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $filename);
    }
}
