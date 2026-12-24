<?php

namespace App\Exports;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Susunan blok per hari seperti sheet "tembel triplek", hitungan berupa rumus. */
class OngkosTembelTriplekExport
{
    private const JUDUL = ['Tgl', 'BAHAN', 'BANYAK', 'HARGA', 'TOTAL', 'p', 'l', 't', 'byk', 'jenis', 'kubikasi', 'ongkos tnp bhn', 'ongkos dg bhn', 'HARGA/M3 DENGAN PKJ', 'HARGA/LB DENGAN PKJ', 'Pegawai', 'Keterangan'];

    public static function download(array $laporan, string $filename): StreamedResponse
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('tembel triplek');
        $sheet->fromArray(self::JUDUL, null, 'A1');
        $r = 2;

        foreach ($laporan['blok'] as $b) {
            $awal = $r;
            $n = max(count($b['baris']), count($b['rows']));
            $akhir = $awal + $n - 1;
            $tot = $akhir + 1;
            $pekerja = null;
            $solasi = null;
            $bulanan = null;

            $sheet->setCellValue("A$awal", Carbon::parse($b['tanggal'])->format('d/m/Y'));
            for ($i = 0; $i < $n; $i++, $r++) {
                if ($x = $b['baris'][$i] ?? null) {
                    $sheet->setCellValue("B$r", $x['label']);
                    $sheet->setCellValue("C$r", $x['qty']);
                    $sheet->setCellValue("D$r", $x['harga']);
                    $sheet->setCellValue("E$r", "=C$r*D$r");
                    if ($x['label'] === 'Pekerja') $pekerja = "E$r";
                    if ($x['label'] === 'Solasi Putih') $solasi = "E$r";
                    if ($x['label'] === 'Bulanan') $bulanan = "E$r";
                }
                if ($h = $b['rows'][$i] ?? null) {
                    $sheet->fromArray([$h['p'], $h['l'], $h['t'], $h['byk'], $h['jenis']], null, "F$r", true);
                    $sheet->setCellValue("K$r", "=F$r*G$r*H$r*I$r/10000000");
                }
            }
            // Bahan = 9 baris pertama blok
            $bahanAkhir = $awal + 8;
            $sheet->setCellValue("B$tot", 'TOTAL :');
            $sheet->setCellValue("E$tot", "=SUM(E$awal:E$akhir)");
            $sheet->setCellValue("I$tot", "=SUM(I$awal:I$akhir)");
            $sheet->setCellValue("K$tot", "=SUM(K$awal:K$akhir)");
            $sheet->setCellValue("L$awal", "=IFERROR($pekerja/K$tot,\"\")");
            $sheet->setCellValue("M$awal", "=IFERROR((SUM(E$awal:E$bahanAkhir)-$solasi+$bulanan)/K$tot,\"\")");
            $sheet->setCellValue("N$awal", "=IFERROR(E$tot/K$tot,\"\")");
            $sheet->setCellValue("O$awal", "=IFERROR(E$tot/I$tot,\"\")");
            $sheet->setCellValue("P$awal", implode(', ', array_column($b['pegawai'], 'nama')));
            $sheet->setCellValue("Q$awal", implode('; ', $b['keterangan']));
            $sheet->getStyle("A$tot:Q$tot")->getFont()->setBold(true);
            $sheet->getStyle("A$tot:Q$tot")->getBorders()->getBottom()->setBorderStyle('medium');
            $r = $tot + 1;
        }

        $sheet->getStyle('A1:Q1')->getFont()->setBold(true);
        $sheet->getStyle("C2:C$r")->getNumberFormat()->setFormatCode('#,##0.##');
        $sheet->getStyle("D2:E$r")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("K2:K$r")->getNumberFormat()->setFormatCode('#,##0.000');
        $sheet->getStyle("L2:O$r")->getNumberFormat()->setFormatCode('#,##0');
        foreach (range('A', 'O') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getColumnDimension('P')->setWidth(40);
        $sheet->getColumnDimension('Q')->setWidth(50);
        $sheet->freezePane('A2');

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $filename);
    }
}
