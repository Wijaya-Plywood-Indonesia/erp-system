<?php

namespace App\Exports;

use App\Filament\Pages\OngkosStikBongkar\Transformers\OngkosStikBongkarDataMap as Map;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export sheet "Stik + Bongkar" (Wijaya).
 *
 * Template berisi judul kolom + satu blok contoh 10 baris (hanya sebagai contoh gaya/format).
 * Karena jumlah ukuran per hari berbeda-beda, tinggi blok dibuat dinamis (minimal 10 baris,
 * mengikuti jumlah ukuran terbanyak di Stik / Bongkar hari itu). Gaya sel (border, format angka,
 * warna) disalin dari blok contoh, dan semua hitungan ditulis sebagai RUMUS Excel.
 */
class OngkosStikBongkarExport
{
    private const TEMPLATE = 'ongkos-stik-bongkar-wijaya.xlsx';
    private const SHEET = 'Stik + Bongkar';
    private const BARIS_AWAL = 4;
    private const TINGGI_MIN = 10;

    /** Kolom A..AO kecuali S (kolom pemisah). */
    private const KOLOM = [
        'A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R',
        'T','U','V','W','X','Y','Z','AA','AB','AC','AD','AE','AF','AG','AH','AI','AJ','AK','AL','AM','AN','AO',
    ];
    private const KW_STIK = ['G', 'H', 'I', 'J', 'K'];
    private const KW_BONGKAR = ['Z', 'AA', 'AB', 'AC', 'AD'];

    public static function download(array $laporan, Carbon $bulan, string $filename): StreamedResponse
    {
        $path = resource_path('excel-templates/' . self::TEMPLATE);
        if (! is_file($path)) {
            throw new \RuntimeException("Template Excel tidak ditemukan: {$path}");
        }
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheetByName(self::SHEET) ?? throw new \RuntimeException('Sheet "' . self::SHEET . '" tidak ada di template');
        $spreadsheet->getSheetByName('Master')
            ->setCellValue('E1', Date::PHPToExcel($bulan->copy()->startOfMonth()->setTime(0, 0)));

        // Simpan indeks gaya blok contoh (baris 4-13) SEBELUM ditimpa
        $proto = [];
        foreach (range(0, 9) as $i) {
            foreach (self::KOLOM as $c) {
                $proto[$i][$c] = $sheet->getCell($c . (self::BARIS_AWAL + $i))->getXfIndex();
            }
        }

        $tpk = self::angka($laporan['tarif']['pekerja']);
        $tkd = self::angka($laporan['tarif']['kedi']);

        $top = self::BARIS_AWAL;
        $prevTop = null;

        foreach ($laporan['days'] as $day) {
            $stik = $day['stik'] ?? null;
            $bongkar = $day['bongkar'] ?? null;
            $nS = count($stik['rows'] ?? []);
            $nB = count($bongkar['rows'] ?? []);
            $H = max(self::TINGGI_MIN, $nS, $nB);
            $end = $top + $H - 1;

            // Gaya + rumus per baris
            for ($i = 0; $i < $H; $i++) {
                $r = $top + $i;
                $k = $i === 0 ? 0 : ($i === $H - 1 ? 9 : 1 + (($i - 1) % 8));
                foreach (self::KOLOM as $c) {
                    $sheet->getCell($c . $r)->setXfIndex($proto[$k][$c]);
                }
                $sheet->getRowDimension($r)->setRowHeight(13.5);

                $sheet->setCellValue("B{$r}", 'stik');
                $sheet->setCellValue("M{$r}", "=SUM(G{$r}:L{$r})");
                $sheet->setCellValue("N{$r}", "=IF(L{$r}=\"\",C{$r}*D{$r}*E{$r}*M{$r}/10000000,C{$r}*D{$r}*L{$r}/1000000)");
                $sheet->setCellValue("AF{$r}", "=SUM(Z{$r}:AE{$r})");
                $sheet->setCellValue("AG{$r}", "=IF(AE{$r}=\"\",V{$r}*W{$r}*X{$r}*AF{$r}/10000000,V{$r}*W{$r}*AE{$r}/1000000)");

                if ($i < $nS) {
                    self::isiBaris($sheet, $r, $stik['rows'][$i], ['C', 'D', 'E', 'F'], self::KW_STIK, 'L', null);
                }
                if ($i < $nB) {
                    self::isiBaris($sheet, $r, $bongkar['rows'][$i], ['V', 'W', 'X', 'Y'], self::KW_BONGKAR, 'AE', 'U');
                }
            }

            // Kolom blok (tanggal & ongkos): hanya di baris paling atas, lalu di-merge
            foreach (['A', 'T'] as $c) {
                $sheet->setCellValue($c . $top, $prevTop === null ? '=Master!$E$1' : "={$c}{$prevTop}+1");
            }
            if ($stik) {
                $sheet->setCellValue("O{$top}", $stik['ttl_pkj']);
            }
            $sheet->setCellValue("P{$top}", "=O{$top}*{$tpk}");
            $sheet->setCellValue("Q{$top}", "=IFERROR(P{$top}/SUM(N{$top}:N{$end}),\"\")");
            $sheet->setCellValue("R{$top}", "=IFERROR((P{$top})/SUM(M{$top}:M{$end}),\"\")");

            if ($bongkar) {
                $sheet->setCellValue("AH{$top}", $bongkar['ttl_pkj']);
                $sheet->setCellValue("AJ{$top}", $bongkar['jml_mesin']);
            }
            $sheet->setCellValue("AI{$top}", "={$tpk}*AH{$top}");
            $sheet->setCellValue("AK{$top}", "=IFERROR(AI{$top}/SUM(AG{$top}:AG{$end}),\"\")");
            $sheet->setCellValue("AL{$top}", "=AJ{$top}*{$tkd}");
            $sheet->setCellValue("AM{$top}", "=IFERROR((AI{$top}+AL{$top})/SUM(AG{$top}:AG{$end}),\"\")");
            $sheet->setCellValue("AN{$top}", "=IFERROR((AI{$top}+AL{$top})/SUM(AF{$top}:AF{$end}),\"\")");

            $kolomMerge = ['A', 'O', 'P', 'Q', 'R', 'T', 'AH', 'AI', 'AJ', 'AK', 'AL', 'AM', 'AN'];
            foreach ($kolomMerge as $c) {
                $sheet->mergeCells("{$c}{$top}:{$c}{$end}");
            }

            // Garis tabel dipasang eksplisit, tidak mengandalkan baris contoh template. Di template, sel hasil
            // merge (A5:A13 dst.) tidak punya border, jadi garis kiri/kanan/bawah blok hanya muncul di baris
            // paling atas dan terlihat terputus di Excel. Di Excel asli, SEMUA sel dalam rentang merge berborder.
            $hitam = ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']];
            foreach (["B{$top}:N{$end}", "U{$top}:AG{$end}"] as $area) { // rincian ukuran Stik & Bongkar
                $sheet->getStyle($area)->applyFromArray(['borders' => ['allBorders' => $hitam]]);
            }
            foreach ($kolomMerge as $c) { // blok per hari: garis luar di tiap baris tepi
                $sheet->getStyle("{$c}{$top}:{$c}{$end}")->applyFromArray(['borders' => ['outline' => $hitam]]);
            }

            // Keterangan bongkar (kolom AO) – satu baris per kendala
            $catatan = array_merge($bongkar['kendala'] ?? [], array_map(fn ($t) => '[Stik] ' . $t, $stik['peringatan'] ?? []), $bongkar['peringatan'] ?? []);
            foreach (array_slice($catatan, 0, $H) as $i => $teks) {
                $sheet->setCellValue('AO' . ($top + $i), $teks);
            }

            $prevTop = $top;
            $top = $end + 1;
        }

        // Baris 3 = rata-rata bulanan (rumus sama dengan Excel, rentang disesuaikan)
        $last = $top - 1;
        $sheet->setCellValue('M3', "=IFERROR(SUM(M4:M{$last})/COUNT(\$R\$4:\$R\${$last}),\"\")");
        $sheet->setCellValue('N3', "=IFERROR(SUM(N4:N{$last})/COUNT(\$R\$4:\$R\${$last}),\"\")");
        foreach (['O', 'Q', 'R', 'AH', 'AK', 'AM', 'AN'] as $c) {
            $sheet->setCellValue("{$c}3", "=IFERROR(AVERAGE({$c}4:{$c}{$last}),\"\")");
        }
        $sheet->setCellValue('AF3', "=IFERROR(SUM(AF4:AF{$last})/COUNT(\$AN\$4:\$AN\${$last}),\"\")");
        $sheet->setCellValue('AG3', "=IFERROR(SUM(AG4:AG{$last})/COUNT(\$AN\$4:\$AN\${$last}),\"\")");

        $spreadsheet->setActiveSheetIndexByName(self::SHEET);

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->setPreCalculateFormulas(true);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private static function isiBaris($sheet, int $r, array $row, array $kolomUkuran, array $kolomKw, string $kolomAf, ?string $kolomKedi): void
    {
        [$cp, $cl, $ct, $cj] = $kolomUkuran;
        $sheet->setCellValue($cp . $r, $row['p']);
        $sheet->setCellValue($cl . $r, $row['l']);
        $sheet->setCellValue($ct . $r, $row['t']);
        $sheet->setCellValue($cj . $r, $row['jenis']);
        foreach ($row['kw'] as $k => $jumlah) {
            if ($jumlah > 0) {
                $sheet->setCellValue($kolomKw[$k - 1] . $r, $jumlah);
            }
        }
        if (($row['af'] ?? 0) > 0) {
            $sheet->setCellValue($kolomAf . $r, $row['af']); // af(cm): volume memakai rumus p x l x af
        }
        if ($kolomKedi && ! empty($row['kedi_label'])) {
            $sheet->setCellValue($kolomKedi . $r, $row['kedi_label']);
        }
    }

    /** Angka tarif untuk disisipkan ke rumus (tanpa pemisah ribuan/desimal koma). */
    private static function angka(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
