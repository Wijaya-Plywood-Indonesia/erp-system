<?php

namespace App\Exports;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export Ongkos Pekerja 130 / 260 dengan susunan SAMA dengan Excel admin:
 *  - 130: tiga tabel berdampingan (Sanji | Yuequn | 2 Meter)
 *  - 260: Spindless (+solasi) | tabel cadangan (kosong) | Meranti (+solasi)
 * Per hari satu "band" baris (minimal 3 baris, bertambah bila ukurannya lebih banyak). Kolom tanggal, pekerja,
 * harga, ongkos, dst di-merge per band dan seluruh hitungan memakai RUMUS Excel (bukan angka mati).
 */
class OngkosPekerjaBandExport
{
    private const MIN_TINGGI = 3;
    private const BARIS_AWAL = 4;
    private const TARIF_DEFAULT = 115000;

    /** date, p, l, t, j, kw[], byk, m3, pkj, harga, pm3, mesin, pmm, plb, ket, solasi[total, harga, per m3, per lembar] */
    private const SPEC = [
        '130' => [
            ['date' => 'A', 'p' => 'B', 'l' => 'C', 't' => 'D', 'j' => 'E', 'kw' => ['F', 'G', 'H', 'I', 'J'], 'byk' => 'K', 'm3' => 'L', 'pkj' => 'M', 'harga' => 'N', 'pm3' => 'O', 'mesin' => 'P', 'pmm' => 'Q', 'plb' => 'R', 'ket' => 'S', 'solasi' => null],
            ['date' => 'U', 'p' => 'V', 'l' => 'W', 't' => 'X', 'j' => 'Y', 'kw' => ['Z', 'AA', 'AB', 'AC', 'AD'], 'byk' => 'AE', 'm3' => 'AF', 'pkj' => 'AG', 'harga' => 'AH', 'pm3' => 'AI', 'mesin' => 'AJ', 'pmm' => 'AK', 'plb' => 'AL', 'ket' => 'AM', 'solasi' => null],
            ['date' => 'AO', 'p' => 'AP', 'l' => 'AQ', 't' => 'AR', 'j' => 'AS', 'kw' => ['AT', 'AU', 'AV', 'AW', 'AX'], 'byk' => 'AY', 'm3' => 'AZ', 'pkj' => 'BA', 'harga' => 'BB', 'pm3' => 'BC', 'mesin' => 'BD', 'pmm' => 'BE', 'plb' => 'BF', 'ket' => 'BG', 'solasi' => null],
        ],
        '260' => [
            ['date' => 'A', 'p' => 'B', 'l' => 'C', 't' => 'D', 'j' => 'E', 'kw' => ['F', 'G', 'H', 'I', 'J'], 'byk' => 'K', 'm3' => 'L', 'pkj' => 'M', 'harga' => 'N', 'pm3' => 'S', 'mesin' => 'T', 'pmm' => 'U', 'plb' => 'V', 'ket' => 'W', 'solasi' => ['O', 'P', 'Q', 'R']],
            null,
            ['date' => 'AS', 'p' => 'AT', 'l' => 'AU', 't' => 'AV', 'j' => 'AW', 'kw' => ['AX', 'AY', 'AZ', 'BA', 'BB'], 'byk' => 'BC', 'm3' => 'BD', 'pkj' => 'BE', 'harga' => 'BF', 'pm3' => 'BK', 'mesin' => 'BL', 'pmm' => 'BM', 'plb' => 'BN', 'ket' => 'BO', 'solasi' => ['BG', 'BH', 'BI', 'BJ']],
        ],
    ];

    /** Nama mesin (kategori_mesin dari DataMap) -> indeks tabel. */
    private static function indeksTabel(string $jenis, string $kategori): ?int
    {
        $k = strtoupper($kategori);
        if ($jenis === '130') {
            return str_contains($k, 'SANJI') ? 0 : (str_contains($k, 'YUEQUN') ? 1 : 2);
        }

        return str_contains($k, 'MERANTI') ? 2 : 0;
    }

    public static function raw(string $jenis, array $data, Carbon $start, Carbon $end): string
    {
        $spreadsheet = self::bangun($jenis, $data, $start, $end);
        $tmp = tempnam(sys_get_temp_dir(), 'ongkos');
        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->setPreCalculateFormulas(false);
        $writer->save($tmp);
        $isi = file_get_contents($tmp);
        @unlink($tmp);

        return $isi;
    }

    public static function download(string $jenis, array $data, Carbon $start, Carbon $end, string $filename): StreamedResponse
    {
        $spreadsheet = self::bangun($jenis, $data, $start, $end);

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->setPreCalculateFormulas(true);
            $writer->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private static function bangun(string $jenis, array $data, Carbon $start, Carbon $end)
    {
        $path = resource_path('excel-templates/ongkos-' . $jenis . '-wijaya.xlsx');
        if (! is_file($path)) {
            throw new \RuntimeException("Template Excel tidak ditemukan: {$path}");
        }
        $spreadsheet = IOFactory::load($path);
        $master = $spreadsheet->getSheetByName('Master') ?? throw new \RuntimeException("Sheet 'Master' tidak ada di template");
        $ws = $spreadsheet->getSheetByName($jenis) ?? throw new \RuntimeException("Sheet '{$jenis}' tidak ada di template");

        $master->setCellValue('E1', Date::PHPToExcel($start->copy()->setTime(0, 0)));
        $spec = self::SPEC[$jenis];

        // ── kelompokkan data: tabel -> tanggal -> baris ─────────────────────────────
        $perTabel = [];
        foreach ($data as $row) {
            $i = self::indeksTabel($jenis, (string) ($row['kategori_mesin'] ?? ''));
            if (isset($spec[$i])) {
                $perTabel[$i][$row['tgl']][] = $row;
            }
        }
        $tarif = self::TARIF_DEFAULT;
        foreach ($data as $row) {
            if (($row['ttl_pkj'] ?? 0) > 0 && ($row['harga'] ?? 0) > 0) {
                $tarif = round($row['harga'] / $row['ttl_pkj']);
                break;
            }
        }
        if ($jenis === '260') {
            foreach ($data as $row) {
                if (($row['harga_roll'] ?? 0) > 0) {
                    $master->setCellValue('B22', $row['harga_roll']); // dipakai rumus Harga solasi (=Total solasi x Master!B22)
                    break;
                }
            }
        }

        // ── gaya prototipe: 3 baris pertama template (atas / tengah / bawah) ───────────
        $maxCol = max(array_map(fn ($c) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($c), self::semuaKolom($spec)));
        $proto = [];
        for ($ci = 1; $ci <= $maxCol; $ci++) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci);
            foreach ([0, 1, 2] as $k) {
                $proto[$col][$k] = $ws->getCell($col . (self::BARIS_AWAL + $k))->getXfIndex();
            }
        }

        // ── band per hari ────────────────────────────────────────────────────────────
        $hari = [];
        for ($d = $start->copy(); $d->lte($end) && count($hari) < 62; $d->addDay()) {
            $hari[] = $d->format('Y-m-d');
        }

        $top = self::BARIS_AWAL;
        $tops = [];
        foreach ($hari as $b => $tgl) {
            $tinggi = self::MIN_TINGGI;
            foreach ($spec as $i => $s) {
                $tinggi = max($tinggi, count($perTabel[$i][$tgl] ?? []));
            }
            $end2 = $top + $tinggi - 1;
            $tops[$b] = $top;

            foreach ($spec as $i => $s) {
                if (! $s) {
                    continue;
                }
                $rows = $perTabel[$i][$tgl] ?? [];

                // gaya + rumus per baris
                for ($k = 0; $k < $tinggi; $k++) {
                    $r = $top + $k;
                    $tipe = $k === 0 ? 0 : ($k === $tinggi - 1 ? 2 : 1);
                    for ($ci = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($s['date']); $ci <= \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($s['ket']); $ci++) {
                        $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci);
                        $ws->getCell($col . $r)->setXfIndex($proto[$col][$tipe]);
                    }
                    $ws->getRowDimension($r)->setRowHeight(15);

                    $ws->setCellValue("{$s['byk']}{$r}", "=SUM({$s['kw'][0]}{$r}:{$s['kw'][4]}{$r})");
                    $ws->setCellValue("{$s['m3']}{$r}", "={$s['p']}{$r}*{$s['l']}{$r}*{$s['t']}{$r}*{$s['byk']}{$r}/10000000");

                    if (isset($rows[$k])) {
                        $x = $rows[$k];
                        $ws->setCellValue("{$s['p']}{$r}", $x['p']);
                        $ws->setCellValue("{$s['l']}{$r}", $x['l']);
                        $ws->setCellValue("{$s['t']}{$r}", $x['t']);
                        $ws->setCellValue("{$s['j']}{$r}", strtolower((string) $x['jenis']));
                        foreach ($s['kw'] as $n => $col) {
                            $v = $x['kw' . ($n + 1)] ?? 0;
                            if ($v > 0) {
                                $ws->setCellValue("{$col}{$r}", $v);
                            }
                        }
                    }
                }

                // kolom tingkat blok (di baris atas, lalu di-merge)
                $ws->setCellValue("{$s['date']}{$top}", $b === 0 ? '=Master!$E$1' : "={$s['date']}" . $tops[$b - 1] . '+1');
                $rng = fn (string $c) => "{$c}{$top}:{$c}{$end2}";
                $ket = collect($rows)->pluck('ket')->first(fn ($v) => filled($v) && $v !== '-');
                if ($rows) {
                    $ws->setCellValue("{$s['pkj']}{$top}", $rows[0]['ttl_pkj']);
                    $ws->setCellValue("{$s['mesin']}{$top}", $rows[0]['ongkos_mesin']);
                    if ($ket) {
                        $ws->setCellValue("{$s['ket']}{$top}", $ket);
                    }
                }
                $ws->setCellValue("{$s['harga']}{$top}", "={$s['pkj']}{$top}*{$tarif}");
                $ws->setCellValue("{$s['pm3']}{$top}", "=IFERROR({$s['harga']}{$top}/SUM(" . $rng($s['m3']) . '),"")');
                $ws->setCellValue("{$s['plb']}{$top}", "=IFERROR(({$s['harga']}{$top}+{$s['mesin']}{$top})/SUM(" . $rng($s['byk']) . '),"")');

                if ($s['solasi']) {
                    [$so, $hs, $sm, $sl] = $s['solasi'];
                    if ($rows && isset($rows[0]['total_solasi'])) {
                        $ws->setCellValue("{$so}{$top}", $rows[0]['total_solasi']);
                    }
                    $ws->setCellValue("{$hs}{$top}", "=IFERROR(({$so}{$top}*Master!\$B\$22),\"\")");
                    $ws->setCellValue("{$sm}{$top}", "=IFERROR({$hs}{$top}/SUM(" . $rng($s['m3']) . '),"")');
                    $ws->setCellValue("{$sl}{$top}", "=IFERROR({$hs}{$top}/SUM(" . $rng($s['byk']) . '),"")');
                    $ws->setCellValue("{$s['pmm']}{$top}", "=IFERROR(({$s['harga']}{$top}+{$s['mesin']}{$top}+{$sm}{$top})/SUM(" . $rng($s['m3']) . '),"")');
                } else {
                    $ws->setCellValue("{$s['pmm']}{$top}", "=IFERROR(({$s['harga']}{$top}+{$s['mesin']}{$top})/SUM(" . $rng($s['m3']) . '),"")');
                }

                $merge = [$s['date'], $s['pkj'], $s['harga'], $s['pm3'], $s['mesin'], $s['pmm'], $s['plb']];
                if ($s['solasi']) {
                    $merge = array_merge($merge, $s['solasi']);
                }
                foreach ($merge as $c) {
                    $ws->mergeCells($rng($c));
                }
            }
            $top = $end2 + 1;
        }

        // ── baris 3: rata-rata bulanan (rumus sama dengan Excel, rentang disesuaikan) ──
        $last = $top - 1;
        foreach ($spec as $s) {
            if (! $s) {
                continue;
            }
            $cnt = "COUNT(\${$s['plb']}\$4:\${$s['plb']}\${$last})";
            foreach ([$s['byk'], $s['m3']] as $c) {
                $ws->setCellValue("{$c}3", "=IFERROR(SUM({$c}4:{$c}{$last})/{$cnt},\"\")");
            }
            foreach ([$s['pkj'], $s['pm3'], $s['pmm'], $s['plb']] as $c) {
                $ws->setCellValue("{$c}3", "=IFERROR(AVERAGE({$c}4:{$c}{$last}),\"\")");
            }
        }

        $spreadsheet->setActiveSheetIndexByName($jenis);

        return $spreadsheet;
    }

    private static function semuaKolom(array $spec): array
    {
        $k = [];
        foreach ($spec as $s) {
            if ($s) {
                $k[] = $s['ket'];
            }
        }

        return $k;
    }
}