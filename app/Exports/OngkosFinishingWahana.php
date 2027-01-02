<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Menyusun sheet "graji+sending" dan "pilih + nyusup" persis seperti Excel admin Wahana.
 * Sumber datanya sheet per menu yang sudah ada di workbook gabungan; tampilan & rumus dari template.
 * Di template, kolom tanggal berisi nomor hari (1-31) sebagai penanda blok.
 */
class OngkosFinishingWahana
{
    private const TEMPLATE = 'excel-templates/ongkos-finishing-wahana.xlsx';

    // sumber => [sheet tujuan, kolom tanggal, kolom mesin, kolom p l t jenis byk m3 pkj catatan]
    private const PETA = [
        'Graji Pagi' => ['graji+sending', 'A', null, 'C D E F G H I O'],
        'Graji Malam' => ['graji+sending', 'Q', null, 'S T U V W X Y AE'],
        'Sanding Pagi' => ['graji+sending', 'AG', 'AH', 'AI AJ AK AL AM AN AO AU'],
        'Sanding Malam' => ['graji+sending', 'AV', 'AW', 'AX AY AZ BA BB BC BD BJ'],
        'Pilih Plywood' => ['pilih + nyusup', 'A', null, 'C D E F G H I M'],
        'Nyusup' => ['pilih + nyusup', 'N', null, 'P Q R S T U V Z'],
    ];

    // sumber => sel ringkasan [byk, m3, pekerja, /m3, /m3+mesin, /lb]
    private const RINGKASAN = [
        'Graji Pagi' => ['G3', 'H3', 'I3', 'K3', 'N3', 'L3'],
        'Graji Malam' => ['W3', 'X3', 'Y3', 'AA3', 'AD3', 'AB3'],
        'Sanding Pagi' => ['AM3', 'AN3', 'AO', 'AQ3', 'AT3', 'AR3'],
        'Sanding Malam' => ['BB3', 'BC3', 'BD', 'BF3', 'BI3', 'BG3'],
        'Pilih Plywood' => ['G3', 'H3', 'I', 'K3', null, 'L3'],
        'Nyusup' => ['T3', 'U3', 'V', 'X3', null, 'Y3'],
    ];

    /** Mengganti sheet per menu dengan dua sheet gaya admin, dan mengarahkan ulang rumus Rekap. */
    public static function terapkan(Spreadsheet $book, array &$rekap): void
    {
        $ada = array_filter(array_keys(self::PETA), fn ($n) => $book->getSheetByName($n) !== null);
        if (! $ada) {
            return;
        }

        $tpl = IOFactory::load(resource_path(self::TEMPLATE));
        $bulan = null;

        foreach ($ada as $sumber) {
            [$tujuan, $kolomTgl, $kolomMesin, $kolom] = self::PETA[$sumber];
            $data = self::baca($book->getSheetByName($sumber), $kolomMesin !== null);
            $bulan ??= $data['bulan'];
            self::isi($tpl->getSheetByName($tujuan), $kolomTgl, $kolomMesin, explode(' ', $kolom), $data['kelompok']);
        }

        foreach (self::PETA as [$tujuan, $kolomTgl]) {
            self::tulisTanggal($tpl->getSheetByName($tujuan), $kolomTgl, $bulan);
        }

        $posisi = min(array_map(fn ($n) => $book->getIndex($book->getSheetByName($n)), $ada));
        foreach ($ada as $sumber) {
            $book->removeSheetByIndex($book->getIndex($book->getSheetByName($sumber)));
        }
        foreach (['graji+sending', 'pilih + nyusup'] as $nama) {
            $book->addExternalSheet($tpl->getSheetByName($nama), $posisi++);
        }

        self::arahkanRekap($rekap);
    }

    /** Membaca sheet per menu: kelompok[hari|MESIN] = daftar baris. */
    private static function baca(Worksheet $s, bool $perMesin): array
    {
        $rows = $s->toArray(null, false, false, false);
        $judul = array_flip(array_map(fn ($v) => trim((string) $v), $rows[0]));
        $kelompok = [];
        $bulan = null;

        foreach (array_slice($rows, 2) as $r) {
            $tgl = $r[$judul['Tanggal']] ?? null;
            if ($tgl === null || $tgl === '') {
                continue;
            }
            $tgl = is_numeric($tgl)
                ? Date::excelToDateTimeObject($tgl)
                : \DateTime::createFromFormat('!d/m/Y', substr((string) $tgl, 0, 10));
            if (! $tgl) {
                continue;
            }
            $bulan ??= $tgl->format('Y-m');
            $mesin = $perMesin ? strtoupper(trim((string) $r[$judul['Mesin']])) : '';
            $catatan = $judul['Kendala'] ?? $judul['Pegawai'] ?? null;

            $kelompok[(int) $tgl->format('j') . '|' . $mesin][] = [
                'p' => $r[$judul['p']], 'l' => $r[$judul['l']], 't' => $r[$judul['t']],
                'jenis' => $r[$judul['jenis']], 'byk' => (float) $r[$judul['byk']],
                'pkj' => $r[$judul['TTL PKJ']] ?? null,
                'catatan' => $catatan === null ? null : $r[$catatan],
            ];
        }

        return ['kelompok' => $kelompok, 'bulan' => $bulan];
    }

    /** Posisi tiap blok hari (dan mesin) di template: kunci => [baris awal, baris akhir]. */
    private static function blok(Worksheet $s, string $kolomTgl, ?string $kolomMesin, string $byk): array
    {
        $awal = [];
        $subtotal = [];
        $hari = null;
        $akhir = $s->getHighestRow();

        for ($r = 4; $r <= $akhir; $r++) {
            $v = $s->getCell($kolomTgl . $r)->getValue();
            if (is_numeric($v)) {
                $hari = (int) $v;
                if (! $kolomMesin) {
                    $awal["{$hari}|"] = $r;
                }
            }
            if ($kolomMesin && ($m = trim((string) $s->getCell($kolomMesin . $r)->getValue())) !== '') {
                $awal["{$hari}|" . strtoupper($m)] = $r;
            }
            if (str_starts_with((string) $s->getCell($byk . $r)->getValue(), '=SUM')) {
                $subtotal[] = $r;
            }
        }

        $batas = array_merge(array_values($awal), $subtotal, [$akhir + 1]);
        sort($batas);
        $blok = [];
        foreach ($awal as $kunci => $r) {
            foreach ($batas as $b) {
                if ($b > $r) {
                    $blok[$kunci] = [$r, $b - 1];
                    break;
                }
            }
        }

        return $blok;
    }

    private static function isi(Worksheet $s, string $kolomTgl, ?string $kolomMesin, array $k, array $kelompok): void
    {
        [$p, $l, $t, $jenis, $byk, $m3, $pkj, $catatan] = $k;

        foreach ($kelompok as $kunci => $baris) {
            $blok = self::blok($s, $kolomTgl, $kolomMesin, $byk);
            if (! isset($blok[$kunci])) {
                throw new \RuntimeException("Blok {$kunci} tidak ada di template finishing");
            }
            [$awal, $akhir] = $blok[$kunci];

            // Blok penuh: tambah baris di dalam blok supaya rumus SUM ikut melebar
            $kurang = count($baris) - ($akhir - $awal + 1);
            if ($kurang > 0) {
                $s->insertNewRowBefore($akhir, $kurang);
            }

            foreach ($baris as $i => $d) {
                $x = $awal + $i;
                $s->setCellValue("{$p}{$x}", $d['p']);
                $s->setCellValue("{$l}{$x}", $d['l']);
                $s->setCellValue("{$t}{$x}", $d['t']);
                $s->setCellValue("{$jenis}{$x}", $d['jenis']);
                $s->setCellValue("{$byk}{$x}", $d['byk']);
                $s->setCellValue("{$m3}{$x}", "={$p}{$x}*{$l}{$x}*{$t}{$x}*{$byk}{$x}/10000000");
            }

            if (is_numeric($baris[0]['pkj'])) {
                $s->setCellValue("{$pkj}{$awal}", $baris[0]['pkj']);
            }
            if ((string) $baris[0]['catatan'] !== '') {
                $s->setCellValueExplicit("{$catatan}{$awal}", (string) $baris[0]['catatan'], 's');
            }
        }
    }

    /** Nomor hari di template diganti tanggal asli; hari di luar bulan dikosongkan. */
    private static function tulisTanggal(Worksheet $s, string $kolom, ?string $bulan): void
    {
        if (! $bulan) {
            return;
        }
        [$tahun, $bln] = array_map('intval', explode('-', $bulan));
        $akhir = $s->getHighestRow();

        for ($r = 4; $r <= $akhir; $r++) {
            $v = $s->getCell($kolom . $r)->getValue();
            // Nilai 1-31 = penanda yang belum diganti (kolom dipakai dua sumber tidak diproses dua kali)
            if (! is_numeric($v) || $v > 31) {
                continue;
            }
            $s->setCellValue($kolom . $r, checkdate($bln, (int) $v, $tahun)
                ? Date::formattedPHPToExcel($tahun, $bln, (int) $v)
                : null);
            $s->getStyle($kolom . $r)->getNumberFormat()->setFormatCode('d/m/yyyy');
        }
    }

    private static function arahkanRekap(array &$rekap): void
    {
        foreach ($rekap as &$baris) {
            foreach ($baris as &$nilai) {
                if (! is_string($nilai) || ! preg_match("/^='?(.+?)'?!([HIKNL])2$/", $nilai, $m) || ! isset(self::RINGKASAN[$m[1]])) {
                    continue;
                }
                // Susunan rekap: [byk, m3, pekerja, /m3, /m3+mesin, /lb]
                $i = ['H' => 1, 'I' => 2, 'K' => 3, 'N' => 4, 'L' => 5][$m[2]];
                $sheet = self::PETA[$m[1]][0];
                $sel = self::RINGKASAN[$m[1]][$i];
                $nilai = match (true) {
                    $sel === null => '',
                    // Di template baris 3 kolom pekerja ini berisi total, jadi rata-ratanya dihitung di sini
                    ! preg_match('/\d/', $sel) => "=IFERROR(AVERAGE('{$sheet}'!{$sel}4:{$sel}900),\"\")",
                    default => "='{$sheet}'!{$sel}",
                };
            }
            unset($nilai);
        }
        unset($baris);
    }
}
