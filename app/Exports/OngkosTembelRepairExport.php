<?php

namespace App\Exports;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Susunan mengikuti Excel "Tembel": Rekap + satu sheet per tebal (AF di sheet T_AFM). */
class OngkosTembelRepairExport
{
    private const JUDUL = [
        'Tanggal', 'p', 'l', 't', 'jenis', 'kw', 'byk', 'm3', 'TTL PKJ', 'HARGA', 'TTL SOLASI', 'harga SOLASI',
        'solasi/m3', 'solasi/lbr', 'ONGKOS PER M3', 'ONGKOS PER M3+SOLASI', 'ongkos pkj/hasil', 'per lbr+solasi', 'Ket',
    ];

    public static function download(array $blok, Carbon $bulan, string $brand, string $filename): StreamedResponse
    {
        $book = new Spreadsheet();
        $book->getDefaultStyle()->getFont()->setName('Times New Roman')->setSize(9);
        $rekap = $book->getActiveSheet()->setTitle('Rekap');

        $baris = [];   // nama sheet => baris berikutnya
        $utama = [];
        $afalan = [];

        foreach ($blok as $b) {
            $af = str_starts_with($b['kw'], 'af');
            $nama = $af ? 'T_AFM' : 'T_' . $b['t'] . '_' . ($b['jenis'] === '-' ? 's' : $b['jenis']);
            $nama = mb_substr(preg_replace('/[\\\\\/?*\[\]:\']/', '', $nama), 0, 31);

            if (! isset($baris[$nama])) {
                self::siapkan($book->createSheet()->setTitle($nama));
                $baris[$nama] = 1;
            }
            [$baris[$nama], $rata, $rentang] = self::blok($book->getSheetByName($nama), $baris[$nama], $b, $bulan);

            $label = "{$b['t']} (" . strtoupper($b['kw']) . ") {$b['jenis']}  {$b['p']}x{$b['l']}";
            $item = ['label' => $label, 'sheet' => $nama, 'rata' => $rata, 'rentang' => $rentang];
            $af ? $afalan[] = $item : $utama[] = $item;
        }

        self::rekap($rekap, $brand, $bulan, $utama, $afalan);
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $filename);
    }

    private static function siapkan(Worksheet $s): void
    {
        foreach ([10, 4.5, 4.5, 6, 5, 5, 8, 7, 7, 9, 8, 10, 8, 8, 10, 12, 10, 10, 60] as $i => $lebar) {
            $s->getColumnDimension(chr(65 + $i))->setWidth($lebar);
        }
    }

    /** @return array{0:int,1:int,2:array{0:int,1:int}} [baris blok berikutnya, baris rata-rata, rentang data] */
    private static function blok(Worksheet $s, int $r, array $b, Carbon $bulan): array
    {
        $s->setCellValue("A$r", "ONGKOS TEMBEL {$b['p']}x{$b['l']}x{$b['t']} {$b['jenis']} kw " . strtoupper($b['kw']));
        $s->mergeCells("A$r:S$r");
        $s->getStyle("A$r")->getFont()->setBold(true)->setSize(14);
        $judul = $r + 1;
        $rata = $r + 2;
        $awal = $r + 3;
        $akhir = $awal + $bulan->daysInMonth - 1;
        $s->fromArray(self::JUDUL, null, "A$judul");

        for ($i = 0, $x = $awal; $x <= $akhir; $i++, $x++) {
            $tgl = $bulan->copy()->startOfMonth()->addDays($i);
            $s->setCellValue("A$x", Date::PHPToExcel($tgl));
            $s->fromArray([$b['p'], $b['l'], $b['t'], $b['jenis'], strtoupper($b['kw'])], null, "B$x", true);

            if (! $h = $b['hari'][$tgl->format('Y-m-d')] ?? null) {
                continue;
            }
            $isi = [
                'G' => $h['byk'],
                'H' => "=B$x*C$x*D$x*G$x/10000000",
                'I' => $h['pkj'],
                'J' => "=I$x*{$h['tarif']}",
                'K' => round($h['roll'], 4),
                'L' => round($h['harga_solasi'], 2),
                'M' => "=IFERROR(L$x/H$x,\"\")",
                'N' => "=IFERROR(L$x/G$x,\"\")",
                'O' => "=IFERROR(J$x/H$x,\"\")",
                'P' => "=IFERROR(O$x+M$x,\"\")",
                'Q' => "=IFERROR(J$x/G$x,\"\")",
                'R' => "=IFERROR(Q$x+N$x,\"\")",
            ];
            foreach ($isi as $k => $v) {
                $s->setCellValue($k . $x, $v);
            }
            $s->setCellValueExplicit("S$x", $h['ket'], DataType::TYPE_STRING);
        }

        foreach (['G', 'H', 'I', 'O', 'P', 'Q', 'R'] as $k) {
            $s->setCellValue($k . $rata, "=IFERROR(AVERAGE({$k}{$awal}:{$k}{$akhir}),\"\")");
        }

        $s->getStyle("A$judul:S$akhir")->getBorders()->getAllBorders()->setBorderStyle('thin');
        $s->getStyle("A$judul:R$akhir")->getAlignment()->setHorizontal('center')->setVertical('center');
        $s->getStyle("A$judul:S$rata")->getFont()->setBold(true);
        foreach (['G', 'O', 'P'] as $k) {
            $s->getStyle($k . $rata)->getFill()->setFillType('solid')->getStartColor()->setRGB('FFFF00');
        }
        $s->getStyle("A$awal:A$akhir")->getFill()->setFillType('solid')->getStartColor()->setRGB('99CCFF');
        $s->getStyle("A$awal:A$akhir")->getNumberFormat()->setFormatCode('dd-mmm');
        $s->getStyle("G$rata:R$akhir")->getNumberFormat()->setFormatCode('#,##0');
        $s->getStyle("H$rata:H$akhir")->getNumberFormat()->setFormatCode('#,##0.00');
        $s->getStyle("I$rata:I$akhir")->getNumberFormat()->setFormatCode('0.##');
        $s->getStyle("K$awal:K$akhir")->getNumberFormat()->setFormatCode('0.##');

        return [$akhir + 3, $rata, [$awal, $akhir]];
    }

    private static function rekap(Worksheet $s, string $brand, Carbon $bulan, array $utama, array $afalan): void
    {
        $periode = $bulan->copy()->locale('id')->translatedFormat('F Y');
        $s->setCellValue('A1', strtoupper($brand) . " - RATA RATA ONGKOS TEMBEL $periode");
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $s->fromArray(['', 'ukuran', 'banyak', 'M3', 'PEKERJA', 'ONGKOS PER M3', 'ONGKOS PER M3+SOLASI',
            'ongkos pkj/hasil', 'per lbr', 'MIN PER M3', 'MAX PER M3'], null, 'A2');

        $r = 3;
        foreach (['Tembel' => $utama, 'Afalan' => $afalan] as $grup => $daftar) {
            if (! $daftar) {
                continue;
            }
            $awal = $r;
            $s->setCellValue("A$r", $grup);
            foreach ($daftar as $d) {
                $ref = "'{$d['sheet']}'!";
                $s->setCellValue("B$r", $d['label']);
                foreach (['C' => 'G', 'D' => 'H', 'E' => 'I', 'F' => 'O', 'G' => 'P', 'H' => 'Q', 'I' => 'R'] as $ke => $dari) {
                    $s->setCellValue("$ke$r", "={$ref}{$dari}{$d['rata']}");
                }
                $o = "{$ref}O{$d['rentang'][0]}:O{$d['rentang'][1]}";
                $s->setCellValue("J$r", "=IFERROR(SMALL($o,COUNTIF($o,0)+1),\"-\")");
                $s->setCellValue("K$r", "=IFERROR(SMALL($o,COUNT($o)),\"-\")");
                $r++;
            }
            $s->setCellValue("A$r", 'Rata-rata');
            foreach (range('C', 'I') as $k) {
                $s->setCellValue("$k$r", "=IFERROR(AVERAGE({$k}{$awal}:{$k}" . ($r - 1) . '),"")');
            }
            $s->getStyle("A$r:K$r")->getFont()->setBold(true);
            $r++;
        }

        $akhir = max($r - 1, 2);
        $s->getStyle("A2:K$akhir")->getBorders()->getAllBorders()->setBorderStyle('thin');
        $s->getStyle('A2:K2')->getFont()->setBold(true);
        $s->getStyle("C3:K$akhir")->getNumberFormat()->setFormatCode('#,##0');
        $s->getStyle("D3:D$akhir")->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (['A' => 11, 'B' => 30, 'C' => 9, 'D' => 8, 'E' => 10, 'F' => 16, 'G' => 22, 'H' => 16, 'I' => 10, 'J' => 13, 'K' => 13] as $k => $lebar) {
            $s->getColumnDimension($k)->setWidth($lebar);
        }
    }
}
