<?php

namespace App\Exports\Sheets;

use App\Models\BahanPenolongProduksi;
use App\Models\HargaPegawai;
use App\Models\ProduksiHp;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Tampilan dan rumus mengikuti sheet "HP" pada file ongkos produksi.
class LaporanProduksiHotPressRekapSheet implements WithEvents, WithTitle
{
    public function __construct(protected $tanggal) {}

    public function title(): string
    {
        return 'Rekap Hot Press';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                self::build($event->sheet->getDelegate(), $this->tanggal, $this->groups());
            },
        ];
    }

    // Satu blok per shift: ['nama', 'bahan', 'dempul', 'pekerja', 'harga_pekerja', 'hasil']
    protected function groups(): array
    {
        $produksis = ProduksiHp::with([
            'bahanPenolongHp',
            'detailPegawaiHp',
            'triplekHasilHp.barangSetengahJadi.ukuran',
            'triplekHasilHp.barangSetengahJadi.jenisBarang',
            'triplekHasilHp.barangSetengahJadi.grade',
            'platformHasilHp.barangSetengahJadi.ukuran',
            'platformHasilHp.barangSetengahJadi.jenisBarang',
            'platformHasilHp.barangSetengahJadi.grade',
        ])->whereDate('tanggal_produksi', $this->tanggal)->get();

        $daftarBahan = BahanPenolongProduksi::where('kategori_produksi', 'hot_press')->get();
        $hargaPegawai = HargaPegawai::first()->harga ?? 115000;
        $namaDempul = ['Kalsium', 'Semen', 'Tepung', 'Lem PVAC', 'lem Dempul'];
        $groups = [];

        foreach ($produksis->groupBy(fn ($p) => 'Hotpress '.ucfirst(strtolower($p->shift)).' Besar') as $nama => $records) {
            $group = ['nama' => $nama, 'bahan' => [], 'dempul' => [], 'hasil' => [],
                'pekerja' => $records->sum(fn ($p) => $p->detailPegawaiHp->count()),
                'harga_pekerja' => $hargaPegawai];

            foreach ($daftarBahan as $bp) {
                $jenis = 'bahan';
                foreach ($namaDempul as $dn) {
                    if (stripos($bp->nama_bahan_penolong, $dn) !== false) {
                        $jenis = 'dempul';
                        break;
                    }
                }
                $group[$jenis][] = [
                    'nama' => $bp->nama_bahan_penolong,
                    'banyak' => $records->sum(fn ($p) => $p->bahanPenolongHp->where('nama_bahan', $bp->nama_bahan_penolong)->sum('jumlah')),
                    'harga' => $bp->harga ?: 0,
                ];
            }

            foreach ($records as $prod) {
                foreach (['TRIPLEK' => $prod->triplekHasilHp, 'PLATFORM' => $prod->platformHasilHp] as $tipe => $items) {
                    foreach ($items as $item) {
                        $bsj = $item->barangSetengahJadi;
                        $u = $bsj->ukuran ?? null;
                        $sisi = [$u->panjang ?? 0, $u->lebar ?? 0];
                        $group['hasil'][] = [
                            'p' => max($sisi),
                            'l' => min($sisi),
                            't' => $u->tebal ?? 0,
                            'byk' => $item->isi,
                            'jenis' => ($bsj->jenisBarang->nama_jenis_barang ?? '-').' - '.$tipe.' '.strtoupper($bsj->grade->nama_grade ?? '-'),
                        ];
                    }
                }
            }
            $groups[] = $group;
        }

        return $groups;
    }

    public static function build(Worksheet $s, $tanggal, array $groups): void
    {
        $s->setCellValue('A1', implode(' & ', array_column($groups, 'nama')) ?: 'Hotpress');
        $s->mergeCells('A1:O1');
        $s->fromArray(['Tgl', 'BAHAN', 'BANYAK', 'HARGA', 'TOTAL', 'p', 'l', 't', 'byk', 'jenis', 'kubikasi',
            'ongkos tnp bhn', 'ongkos dg bhn', 'HARGA/M3 DENGAN PKJ', 'HARGA/LB DENGAN PKJ'], null, 'A2');

        $tgl = Date::PHPToExcel(Carbon::parse($tanggal)->startOfDay());
        $start = 4;
        $totalRows = [];
        $pekerjaCells = [];
        $orange = [];

        foreach ($groups as $g) {
            // Baris kiri: [label, banyak, harga]; null = baris rumus / judul
            $kiri = [];
            foreach ($g['bahan'] as $b) {
                $kiri[] = ['item', $b['nama'], $b['banyak'], $b['harga']];
            }
            $kiri[] = ['judul', 'Bahan Dempul :'];
            foreach ($g['dempul'] as $b) {
                $kiri[] = ['item', $b['nama'], $b['banyak'], $b['harga']];
            }
            $jmlBahan = count($kiri);
            // Jika hasil produksi lebih panjang dari daftar bahan, tambah baris kosong
            $kosong = max(0, count($g['hasil']) - ($jmlBahan + 5));
            for ($i = 0; $i < $kosong; $i++) {
                $kiri[] = ['kosong', ''];
            }
            $rBahan = $start + count($kiri);          // Total Bahan
            $rPekerja = $rBahan + 3;
            $rBiaya = $rBahan + 4;                    // Total biaya lain
            $rTotal = $rBahan + 5;                    // TOTAL
            $kiri[] = ['totalBahan', 'Total Bahan'];
            $kiri[] = ['item', 'Penyusutan (mesin)', 3, 635000];
            $kiri[] = ['item', 'Bulanan', 1, 220000];
            $kiri[] = ['item', 'Pekerja', $g['pekerja'], $g['harga_pekerja']];
            $kiri[] = ['totalBiaya', 'Total biaya lain'];

            foreach ($kiri as $i => $row) {
                $r = $start + $i;
                $s->setCellValue("B$r", $row[1]);
                if ($row[0] === 'item') {
                    $s->setCellValue("C$r", $row[2]);
                    $s->setCellValue("D$r", $row[3]);
                    $s->setCellValue("E$r", "=C$r*D$r");
                } elseif ($row[0] === 'totalBahan') {
                    $s->setCellValue("E$r", '=SUM(E'.$start.':E'.($r - 1).')');
                    $orange[] = $r;
                } elseif ($row[0] === 'totalBiaya') {
                    $s->setCellValue("E$r", '=SUM(E'.($rBahan + 1).':E'.$rPekerja.')');
                    $orange[] = $r;
                } elseif ($row[0] === 'judul') {
                    $s->getStyle("B$r")->getFont()->setBold(true);
                }
            }

            for ($r = $start; $r < $rTotal; $r++) {
                $h = $g['hasil'][$r - $start] ?? null;
                if ($h) {
                    $s->fromArray([$h['p'], $h['l'], $h['t'], $h['byk'], $h['jenis']], null, "F$r", true);
                } elseif ($r !== $rBahan && $r !== $rBiaya) {
                    $s->fromArray([244, 122], null, "F$r");
                }
                $s->setCellValue("K$r", "=F$r*G$r*H$r*I$r/10000000");
            }

            $last = $rTotal - 1;
            $s->setCellValue("B$rTotal", 'TOTAL :');
            $s->setCellValue("E$rTotal", "=E$rBahan+E$rBiaya");
            $s->setCellValue("I$rTotal", "=SUM(I$start:I$last)");
            $s->setCellValue("K$rTotal", "=IF(SUM(K$start:K$last)<>0,SUM(K$start:K$last),\"\")");

            $s->setCellValue("A$start", $tgl);
            $s->setCellValue("L$start", "=IFERROR(E$rPekerja/K$rTotal,\"\")");
            $s->setCellValue("M$start", '=IFERROR(SUM(E'.$start.':E'.($rBahan - 1).")/K$rTotal,\"\")");
            $s->setCellValue("N$start", "=IFERROR(E$rTotal/K$rTotal,\"\")");
            $s->setCellValue("O$start", "=IFERROR(E$rTotal/I$rTotal,\"\")");
            foreach (['A', 'L', 'M', 'N', 'O'] as $c) {
                $s->mergeCells("$c$start:$c$rTotal");
            }

            foreach (["A$start:A$last", "C$start:C$last", "J$start:J$last"] as $range) {
                self::fill($s, $range, '99CCFF');
            }
            self::fill($s, "E$rTotal:O$rTotal", 'FFFF00');

            $totalRows[] = $rTotal;
            $pekerjaCells[] = "C$rPekerja";
            $start = $rTotal + 1;
        }

        $end = max(3, $start - 1);

        if ($totalRows) {
            $sum = fn ($c) => implode(',', array_map(fn ($r) => "$c$r", $totalRows));
            $s->setCellValue('C3', '=IFERROR(AVERAGE('.implode(',', $pekerjaCells).'),0)');
            $s->setCellValue('I3', '=IFERROR(SUM('.$sum('I').")/COUNT(\$O\$4:\$O\$$end),\"\")");
            $s->setCellValue('K3', '=IFERROR(SUM('.$sum('K').")/COUNT(\$O\$4:\$O\$$end),\"\")");
            foreach (['L', 'M', 'N', 'O'] as $c) {
                $s->setCellValue("{$c}3", "=IFERROR(AVERAGE({$c}4:{$c}$end),\"\")");
            }
        }

        foreach ($orange as $r) {
            self::fill($s, "A$r:E$r", 'F8CBAD');
            self::fill($s, "A$r", '99CCFF');
            $s->getStyle("B$r")->getFont()->setBold(true);
        }

        $all = $s->getStyle("A1:O$end");
        $all->getFont()->setName('Times New Roman')->setSize(10);
        $all->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => 'thin']],
            'alignment' => ['vertical' => 'center']]);
        $s->getStyle('A1')->getFont()->setSize(14)->setBold(true);
        $s->getStyle('A1:O3')->getFont()->setBold(true);
        $s->getStyle('A1:O2')->getAlignment()->setHorizontal('center')->setWrapText(true);
        self::fill($s, 'L2:O3', 'FFFF00');
        $s->getStyle("A4:A$end")->getAlignment()->setHorizontal('center');
        $s->getStyle("L4:O$end")->getAlignment()->setHorizontal('center');
        $s->getStyle("L4:O$end")->getFont()->setBold(true);
        $s->getStyle("A4:A$end")->getNumberFormat()->setFormatCode('m/d/yyyy');
        $s->getStyle("C3:E$end")->getNumberFormat()->setFormatCode('#,##0');
        $s->getStyle("I3:I$end")->getNumberFormat()->setFormatCode('#,##0');
        $s->getStyle("L3:O$end")->getNumberFormat()->setFormatCode('#,##0');
        $s->getStyle("K3:K$end")->getNumberFormat()->setFormatCode('#,##0.0000;-#,##0.0000;"-"');
        $s->getStyle("D4:D$end")->getFont()->getColor()->setARGB('FFFF0000');

        foreach (['A' => 13.6, 'B' => 18.4, 'C' => 8.4, 'D' => 10.1, 'E' => 13.6, 'F' => 4.5, 'G' => 4.5, 'H' => 5.1,
            'I' => 10.1, 'J' => 34, 'K' => 9, 'L' => 13.1, 'M' => 14.6, 'N' => 12.6, 'O' => 17.1] as $c => $w) {
            $s->getColumnDimension($c)->setWidth($w);
        }
        $s->setAutoFilter("A2:O$end");
        $s->freezePane('A4');
    }

    private static function fill(Worksheet $s, string $range, string $rgb): void
    {
        $s->getStyle($range)->getFill()->setFillType('solid')->getStartColor()->setRGB($rgb);
    }
}
