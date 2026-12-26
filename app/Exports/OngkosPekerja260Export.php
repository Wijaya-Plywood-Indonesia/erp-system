<?php

namespace App\Exports;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Tampilan mengikuti sheet "260" Excel akunting: satu blok per mesin (berdampingan),
 * satu tanggal = minimal 3 baris ukuran, baris 3 = rata-rata, hitungan memakai rumus.
 */
class OngkosPekerja260Export implements FromArray, WithEvents
{
    private const HEADINGS = [
        'Tanggal', 'p', 'l', 't', 'jenis', 'kw1', 'kw2', 'kw3', 'kw4', 'kw5', 'byk', 'm3', 'TTL PKJ', 'HARGA',
        'Total solasi', 'Harga solasi', 'Solasi/m3', 'Solasi/lbr', 'ONGKOS PER M3', 'ONGKOS MESIN',
        'ONGKOS PER M3+mesin+solasi', 'ONGKOS PER LB', 'Ket',
    ];

    private const WIDTHS = [9.5, 4.6, 4.6, 4.6, 5.5, 4.6, 5.1, 5, 4.6, 5.6, 7.8, 8.4, 6, 9.4, 7, 15.1, 8, 8, 10.5, 9.5, 11.9, 8.4, 90];

    public function __construct(
        protected array $laporanOngkos,
        protected ?string $startDate = null,
        protected ?string $endDate = null,
    ) {
    }

    public function array(): array
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => $this->tulis($event->sheet->getDelegate())];
    }

    private function tulis(Worksheet $sheet): void
    {
        $data = collect($this->laporanOngkos);
        $sheet->setTitle('260');
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Times New Roman')->setSize(10);

        // Semua tanggal dalam bulan ditampilkan, termasuk yang tidak ada produksi
        $awal = Carbon::parse($this->startDate ?? $data->min('tgl'))->startOfMonth();
        $akhir = Carbon::parse($this->endDate ?? $data->max('tgl'))->endOfMonth();

        // Spindless di kiri, Meranti di kanan
        $blok = $data->groupBy('kategori_mesin')
            ->sortBy(fn ($rows, $kategori) => str_contains($kategori, 'SPINDLESS') ? 0 : 1);

        $offset = 0;
        foreach ($blok as $kategori => $rows) {
            $this->blok($sheet, $offset, (string) $kategori, $rows->groupBy('tgl'), $awal, $akhir);
            $offset += count(self::HEADINGS) + 1;
        }

        $sheet->freezePane('A4');
    }

    private function blok(Worksheet $sheet, int $offset, string $kategori, $perTanggal, Carbon $awal, Carbon $akhir): void
    {
        // $c['A'] = kolom A milik blok ini setelah digeser
        $c = [];
        foreach (range('A', 'W') as $i => $huruf) {
            $c[$huruf] = Coordinate::stringFromColumnIndex($offset + $i + 1);
            $sheet->getColumnDimension($c[$huruf])->setWidth(self::WIDTHS[$i]);
            $sheet->setCellValue($c[$huruf] . '2', self::HEADINGS[$i]);
        }

        $mesin = ucwords(strtolower(str_replace('KUPASAN 260 - ', '', $kategori)));
        $judul = 'KUPASAN 260 ' . $mesin . (str_contains($kategori, 'SPINDLESS') ? ' Pagi' : '');
        $sheet->setCellValue("{$c['A']}1", $judul);
        $sheet->mergeCells("{$c['A']}1:{$c['W']}1");

        $r = 4;
        for ($tgl = $awal->copy(); $tgl->lte($akhir); $tgl->addDay()) {
            $items = $perTanggal->get($tgl->format('Y-m-d'), collect())->values();
            $z = $r + max(3, $items->count()) - 1;

            $sheet->setCellValue("{$c['A']}{$r}", Date::PHPToExcel($tgl));

            for ($i = $r; $i <= $z; $i++) {
                if ($row = $items->get($i - $r)) {
                    foreach (['B' => 'p', 'C' => 'l', 'D' => 't', 'E' => 'jenis', 'F' => 'kw1', 'G' => 'kw2', 'H' => 'kw3', 'I' => 'kw4', 'J' => 'kw5'] as $k => $key) {
                        if ($row[$key] !== 0) {
                            $sheet->setCellValue($c[$k] . $i, $row[$key]);
                        }
                    }
                }
                $sheet->setCellValue("{$c['K']}{$i}", "=SUM({$c['F']}{$i}:{$c['J']}{$i})");
                $sheet->setCellValue("{$c['L']}{$i}", "={$c['B']}{$i}*{$c['C']}{$i}*{$c['D']}{$i}*{$c['K']}{$i}/10000000");
            }

            if ($row = $items->first()) {
                $upah = $row['ttl_pkj'] > 0 ? $row['harga'] / $row['ttl_pkj'] : 0;
                $byk = "SUM({$c['K']}{$r}:{$c['K']}{$z})";
                $m3 = "SUM({$c['L']}{$r}:{$c['L']}{$z})";
                $isi = [
                    'M' => $row['ttl_pkj'],
                    'N' => "={$c['M']}{$r}*{$upah}",
                    'O' => $row['total_solasi'],
                    'P' => $row['harga_solasi'],
                    'Q' => "=IFERROR({$c['P']}{$r}/{$m3},\"\")",
                    'R' => "=IFERROR({$c['P']}{$r}/{$byk},\"\")",
                    'S' => "=IFERROR({$c['N']}{$r}/{$m3},\"\")",
                    'T' => $row['ongkos_mesin'],
                    'U' => "=IFERROR(({$c['N']}{$r}+{$c['T']}{$r}+{$c['Q']}{$r})/{$m3},\"\")",
                    'V' => "=IFERROR(({$c['N']}{$r}+{$c['T']}{$r})/{$byk},\"\")",
                ];
                foreach ($isi as $k => $nilai) {
                    $sheet->setCellValue($c[$k] . $r, $nilai);
                }
                $sheet->setCellValueExplicit("{$c['W']}{$r}", trim((string) $row['ket']), DataType::TYPE_STRING);
            }

            foreach (['A', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W'] as $k) {
                $sheet->mergeCells("{$c[$k]}{$r}:{$c[$k]}{$z}");
            }
            foreach (['A', 'E', 'F', 'G', 'H', 'I', 'J', 'M'] as $k) {
                $sheet->getStyle("{$c[$k]}{$r}:{$c[$k]}{$z}")->getFill()->setFillType('solid')->getStartColor()->setRGB('FFCC99');
            }

            $r = $z + 1;
        }
        $last = $r - 1;

        // Baris 3: rata-rata per hari produksi
        $hari = "COUNT({$c['V']}4:{$c['V']}{$last})";
        foreach (['K', 'L'] as $k) {
            $sheet->setCellValue("{$c[$k]}3", "=IFERROR(SUM({$c[$k]}4:{$c[$k]}{$last})/{$hari},\"\")");
        }
        foreach (['M', 'S', 'U', 'V'] as $k) {
            $sheet->setCellValue("{$c[$k]}3", "=IFERROR(AVERAGE({$c[$k]}4:{$c[$k]}{$last}),\"\")");
        }
        $sheet->setCellValue("{$c['P']}3", 'Reeling Tape (Roll)');

        $semua = "{$c['A']}1:{$c['W']}{$last}";
        $sheet->getStyle($semua)->getAlignment()->setHorizontal('center')->setVertical('center');
        $sheet->getStyle($semua)->getBorders()->getAllBorders()->setBorderStyle('thin');
        $sheet->getStyle("{$c['W']}4:{$c['W']}{$last}")->getAlignment()->setHorizontal('left')->setWrapText(true);
        $sheet->getStyle("{$c['A']}1:{$c['W']}3")->getFont()->setBold(true);
        $sheet->getStyle("{$c['A']}4:{$c['A']}{$last}")->getFont()->setBold(true);
        $sheet->getStyle("{$c['A']}1")->getFont()->setSize(13);
        $sheet->getStyle("{$c['A']}2:{$c['W']}2")->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(2)->setRowHeight(36);
        foreach (['S', 'U', 'V'] as $k) {
            $sheet->getStyle("{$c[$k]}2")->getFill()->setFillType('solid')->getStartColor()->setRGB('FFFF00');
        }

        $sheet->getStyle("{$c['A']}4:{$c['A']}{$last}")->getNumberFormat()->setFormatCode('d-mmm');
        $sheet->getStyle("{$c['K']}3:{$c['V']}{$last}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("{$c['L']}3:{$c['L']}{$last}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("{$c['O']}4:{$c['O']}{$last}")->getNumberFormat()->setFormatCode('General');
    }
}
