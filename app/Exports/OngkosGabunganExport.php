<?php

namespace App\Exports;

use App\Filament\Pages\OngkosDryer;
use App\Filament\Pages\OngkosGrajiSanding;
use App\Filament\Pages\OngkosHotpress;
use App\Filament\Pages\OngkosHotpress\Transformers\OngkosHotpressDataMap;
use App\Filament\Pages\OngkosPekerja130\Queries\LoadOngkosPekerja130;
use App\Filament\Pages\OngkosPekerja130\Transformers\OngkosPekerja130DataMap;
use App\Filament\Pages\OngkosPekerja260\Queries\LoadOngkosPekerja260;
use App\Filament\Pages\OngkosPekerja260\Transformers\OngkosPekerja260DataMap;
use App\Filament\Pages\OngkosPilihNyusup;
use App\Filament\Pages\OngkosPotAfalan;
use App\Filament\Pages\OngkosStikBongkar;
use App\Filament\Pages\OngkosTembelTriplek;
use App\Filament\Pages\OngkosTurunKayu;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menggabungkan Excel dari tiap menu ongkos menjadi satu workbook.
 * Hitungannya tetap milik masing-masing menu, di sini hanya disatukan + dibuatkan Rekap.
 */
class OngkosGabunganExport
{
    private Spreadsheet $book;
    private Carbon $bulan;

    /** [DIV, MESIN, byk, m3, PEKERJA, ONGKOS/M3, ONGKOS/M3+mesin, ONGKOS/LB] */
    private array $rekap = [];
    private array $catatan = [];
    /** Harga bahan penolong (label Excel => harga) yang dipakai halaman Hotpress; dipakai untuk menyamakan sheet Master. */
    private array $hargaBahan = [];

    public static function download(string $brand, int $bulan, int $tahun): StreamedResponse
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $x = new self();
        $x->bulan = Carbon::create($tahun, $bulan, 1);
        $x->book = new Spreadsheet();
        $x->book->getActiveSheet()->setTitle('Rekap');

        $brand === 'wijaya' ? $x->wijaya() : $x->wahana();
        if ($brand !== 'wijaya') {
            OngkosFinishingWahana::terapkan($x->book, $x->rekap);
        }
        $x->selarasHargaMaster();
        $x->tulisRekap(ucfirst($brand));
        $x->tulisMinMax();

        $book = $x->book;
        $book->setActiveSheetIndex(0);
        $nama = ucfirst($brand) . '_ongkos_produksi_' . strtolower($x->bulan->copy()->locale('id')->translatedFormat('F_Y')) . '.xlsx';

        return response()->streamDownload(function () use ($book) {
            $writer = new Xlsx($book);
            $writer->setPreCalculateFormulas(false); // dihitung Excel saat dibuka
            $writer->save('php://output');
        }, $nama);
    }

    /** Sheet "Min Max": MIN & MAX setiap kolom Ongkos per M3 di semua sheet (rumus, nilai 0 tidak dihitung). */
    private function tulisMinMax(): void
    {
        $daftar = [];
        foreach ($this->book->getAllSheets() as $sheet) {
            if (in_array($sheet->getTitle(), ['Rekap', 'Master'], true)) {
                continue;
            }
            $kolomAkhir = Coordinate::columnIndexFromString($sheet->getHighestColumn());
            for ($baris = 1; $baris <= 3; $baris++) {
                $judul = '';
                for ($i = 1; $i <= $kolomAkhir; $i++) {
                    $k = Coordinate::stringFromColumnIndex($i);
                    // Judul blok (baris 1), mis. "DRYER PAGI" atau nama mesin
                    $atas = $sheet->getCell("{$k}1")->getValue();
                    if ($baris > 1 && is_string($atas) && $atas !== '' && $atas[0] !== '=') {
                        $judul = trim($atas);
                    }
                    $teks = preg_replace('/\s+/', ' ', trim((string) $sheet->getCell($k . $baris)->getValue()));
                    if (! preg_match('~^(ongkos per m3|harga/m3 dengan pkj)$~i', $teks)) {
                        continue;
                    }
                    // Pakai rentang rumus rata-rata di baris 3 bila ada, supaya sama persis dengan datanya
                    $rata = (string) $sheet->getCell($k . ($baris + 1))->getValue();
                    [$dari, $sampai] = preg_match("/AVERAGE\(\\$?{$k}\\$?(\d+):\\$?{$k}\\$?(\d+)\)/i", $rata, $m)
                        ? [(int) $m[1], (int) $m[2]]
                        : [$baris + 1, max($baris + 1, $sheet->getHighestRow())];

                    $daftar[] = [$sheet->getTitle(), $judul, "'{$sheet->getTitle()}'!{$k}{$dari}:{$k}{$sampai}"];
                }
            }
        }

        $s = $this->book->createSheet(1)->setTitle('Min Max');
        $s->fromArray(['SHEET', 'MESIN / BAGIAN', 'MIN ONGKOS PER M3', 'MAX ONGKOS PER M3'], null, 'A1');
        $r = 2;
        foreach ($daftar as [$nama, $judul, $rentang]) {
            $s->fromArray([
                $nama,
                $judul,
                "=IFERROR(SMALL({$rentang},COUNTIF({$rentang},0)+1),\"-\")",
                "=IFERROR(SMALL({$rentang},COUNT({$rentang})),\"-\")",
            ], null, 'A' . $r++);
        }
        $akhir = max($r - 1, 1);
        $s->getStyle("A1:D{$akhir}")->getBorders()->getAllBorders()->setBorderStyle('thin');
        $s->getStyle('A1:D1')->getFont()->setBold(true);
        $s->getStyle('A1:D1')->getFill()->setFillType('solid')->getStartColor()->setRGB('FFFF00');
        $s->getStyle("C2:D{$akhir}")->getNumberFormat()->setFormatCode('#,##0');
        foreach (['A' => 20, 'B' => 32, 'C' => 22, 'D' => 22] as $k => $lebar) {
            $s->getColumnDimension($k)->setWidth($lebar);
        }
    }

    private function wijaya(): void
    {
        $this->pekerja('130', LoadOngkosPekerja130::class, OngkosPekerja130DataMap::class, OngkosPekerja130Export::class);
        $this->pekerja('260', LoadOngkosPekerja260::class, OngkosPekerja260DataMap::class, OngkosPekerja260Export::class);

        $this->halaman(OngkosPotAfalan::class, ['Pot Afalan' => 'Pot Afalan']);
        $this->halaman(OngkosTurunKayu::class, ['Turun Kayu' => 'Turun Kayu']);

        if ($this->halaman(OngkosDryer::class, ['Dryer' => 'Dryer'])) {
            $this->baris('Pengeringan', 'Dryer pagi', 'Dryer', ['K3', 'L3', 'M3', 'O3', 'R3', 'S3']);
            $this->baris('', 'Dryer malam', 'Dryer', ['AE3', 'AF3', 'AG3', 'AI3', 'AL3', 'AM3']);
        }
        if ($this->halaman(OngkosStikBongkar::class, ['Stik + Bongkar' => 'Stik + Bongkar'])) {
            $this->baris('', 'Stik', 'Stik + Bongkar', ['M3', 'N3', 'O3', 'Q3', null, 'R3']);
            $this->baris('', 'Bongkar', 'Stik + Bongkar', ['AF3', 'AG3', 'AH3', 'AK3', 'AM3', 'AN3']);
        }

        $this->hotpress('HP', 'HP Malam');
    }

    private function wahana(): void
    {
        $this->pekerja('130', LoadOngkosPekerja130::class, OngkosPekerja130DataMap::class, OngkosPekerja130Export::class);
        $this->hotpress('hp', 'hp malam');

        // Sheet buatan menu ini: baris 2 = ringkasan
        $kolom = fn (bool $mesin) => [null, 'H2', 'I2', 'K2', $mesin ? 'N2' : null, 'L2'];

        $graji = ['Graji Pagi', 'Graji Malam', 'Sanding Pagi', 'Sanding Malam'];
        if ($this->halaman(OngkosGrajiSanding::class, array_combine($graji, $graji))) {
            foreach ($graji as $s) {
                $this->baris('Finishing', $s, $s, $kolom(true));
            }
        }
        $pilih = ['Pilih Plywood', 'Nyusup'];
        if ($this->halaman(OngkosPilihNyusup::class, array_combine($pilih, $pilih))) {
            foreach ($pilih as $s) {
                $this->baris('', $s, $s, $kolom(false));
            }
        }
        if ($this->halaman(OngkosTembelTriplek::class, ['tembel triplek' => 'tembel triplek'])) {
            $s = $this->book->getSheetByName('tembel triplek');
            $akhir = $s->getHighestRow();
            $r = [];
            foreach (['L', 'M', 'N', 'O'] as $c) {
                $r[$c] = "=IFERROR(AVERAGE('tembel triplek'!{$c}2:{$c}{$akhir}),\"\")";
            }
            $total = fn ($c) => "=SUMIF('tembel triplek'!B2:B{$akhir},\"TOTAL :\",'tembel triplek'!{$c}2:{$c}{$akhir})";
            $this->rekap[] = ['', 'Tembel Triplek', $total('I'), $total('K'), '', $r['N'], '', $r['O']];
        }
    }

    /**
     * Sheet Master hanya satu di workbook gabungan. Harga bahan di dalamnya disamakan dengan harga yang
     * dipakai halaman Hotpress (Bahan Penolong Produksi), supaya hasil sheet HP sama dengan di web.
     */
    private function selarasHargaMaster(): void
    {
        $master = $this->book->getSheetByName('Master');
        if (! $master || empty($this->hargaBahan)) {
            return;
        }

        $harga = [];
        foreach ($this->hargaBahan as $label => $nilai) {
            $harga[OngkosHotpressDataMap::norm($label)] = $nilai;
        }
        for ($r = 2; $r <= 53; $r++) {
            $nama = $master->getCell("A{$r}")->getValue();
            $key = OngkosHotpressDataMap::norm(is_string($nama) ? $nama : '');
            if ($key !== '' && isset($harga[$key])) {
                $master->setCellValue("B{$r}", $harga[$key]);
            }
        }
    }

    private function hotpress(string $pagi, string $malam): void
    {
        foreach (['pagi' => $pagi, 'malam' => $malam] as $shift => $nama) {
            if ($this->halaman(OngkosHotpress::class, ['HP' => $nama], ['shift' => $shift])) {
                $this->baris('Hotpress', 'Hotpress ' . $shift, $nama, ['I3', 'K3', 'C3', 'N3', null, 'O3']);
            }
        }
    }

    /** Jalankan menu ongkos, ambil Excel-nya, lalu salin sheet-nya. $sheets = [nama asal => nama baru]. */
    private function halaman(string $class, array $sheets, array $properti = []): bool
    {
        $label = implode(', ', $sheets);

        try {
            $page = new $class();
            $page->filterData = [
                'bulan' => $this->bulan->month, 'tahun' => $this->bulan->year,
                'mesin' => [], 'label' => '',
            ];
            foreach ($properti as $k => $v) {
                $page->{$k} = $v;
            }
            $page->muatData();
            if ($page instanceof OngkosHotpress && ! empty($page->laporan['harga_bahan'])) {
                $this->hargaBahan = $page->laporan['harga_bahan'];
            }
            $response = $page->exportToExcel();
            // Ambil alasan dari notifikasi menu (mis. "Template Excel tidak ditemukan") sebelum dibuang
            $alasan = collect(session()->get('filament.notifications', []))
                ->map(fn ($n) => trim(($n['title'] ?? '') . (filled($n['body'] ?? null) ? ': ' . $n['body'] : '')))
                ->filter()->unique()->implode(' | ');
            session()->forget('filament.notifications');

            if (! $response) {
                $this->catatan[] = "$label: " . ($alasan ?: 'tidak ada data atau gagal dibuat');

                return false;
            }

            ob_start();
            $response->sendContent();
            $this->salin(ob_get_clean(), $sheets);

            return true;
        } catch (\Throwable $e) {
            Log::error("OngkosGabungan $label: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            $this->catatan[] = "$label: " . $e->getMessage();

            return false;
        }
    }

    /** Menu 130 / 260: datanya diambil langsung, rekap dihitung dari hasil DataMap. */
    private function pekerja(string $nama, string $loader, string $map, string $export): void
    {
        try {
            $data = $map::make($loader::fetch(
                $this->bulan->copy()->startOfMonth()->format('Y-m-d'),
                $this->bulan->copy()->endOfMonth()->format('Y-m-d'),
            ));
            if (empty($data)) {
                $this->catatan[] = "$nama: tidak ada data";

                return;
            }
            $this->salin(Excel::raw(new $export($data), ExcelType::XLSX), [null => $nama]);

            foreach (collect($data)->groupBy('kategori_mesin') as $kategori => $items) {
                $perHari = $items->groupBy('tanggal');
                $rata = fn (string $k) => $perHari
                    ->map(fn ($g) => $g->pluck($k)->first(fn ($v) => $v > 0))
                    ->filter()->avg();

                $this->rekap[] = [
                    "Kupas $nama", (string) $kategori,
                    $perHari->map(fn ($g) => $g->sum('byk'))->avg(),
                    $perHari->map(fn ($g) => $g->sum('m3'))->avg(),
                    $rata('ttl_pkj'), $rata('ongkos_per_m3'), $rata('ongkos_m3_mesin'), $rata('ongkos_per_lb'),
                ];
            }
        } catch (\Throwable $e) {
            Log::error("OngkosGabungan $nama: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            $this->catatan[] = "$nama: " . $e->getMessage();
        }
    }

    private function salin(string $isi, array $sheets): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ongkos');
        file_put_contents($file, $isi);
        $sumber = IOFactory::load($file);
        unlink($file);

        // Master cukup satu; harga dari menu berikutnya menimpa yang lama
        if ($master = $sumber->getSheetByName('Master')) {
            if ($tujuan = $this->book->getSheetByName('Master')) {
                foreach ($master->getCoordinates() as $sel) {
                    $v = $master->getCell($sel)->getValue();
                    if ($v !== null && $v !== '') {
                        $tujuan->setCellValue($sel, $v);
                    }
                }
            } else {
                // Jangan di-clone: sheet hasil clone tidak terdaftar di workbook asal, sehingga addExternalSheet()
                // gagal dengan "Sheet does not exist." (rebindParent memanggil getIndex() di workbook asal).
                $this->book->addExternalSheet($master);
            }
        }

        foreach ($sheets as $asal => $baru) {
            $sheet = $asal ? $sumber->getSheetByName($asal) : $sumber->getSheet(0);
            if (! $sheet) {
                $this->catatan[] = "$baru: sheet tidak ditemukan";
                continue;
            }
            $sheet->setTitle($baru, false);
            $this->book->addExternalSheet($sheet);
        }
    }

    /** Baris rekap berupa rumus ke sel ringkasan sheet: [byk, m3, pekerja, /m3, /m3+mesin, /lb]. */
    private function baris(string $div, string $mesin, string $sheet, array $sel): void
    {
        $this->rekap[] = array_merge(
            [$div, $mesin],
            array_map(fn ($s) => $s ? "='$sheet'!$s" : '', $sel),
        );
    }

    private function tulisRekap(string $brand): void
    {
        $s = $this->book->getSheetByName('Rekap');
        $periode = $this->bulan->copy()->locale('id')->translatedFormat('F Y');

        $s->setCellValue('A1', "RATA RATA ONGKOS $brand PER M3 $periode");
        $s->fromArray(['DIV.', 'MESIN', 'byk', 'm3', 'PEKERJA', 'ONGKOS PER M3', 'ONGKOS PER M3+mesin', 'ONGKOS PER LB'], null, 'A3');
        $r = 4;
        foreach ($this->rekap as $baris) {
            $s->fromArray($baris, null, 'A' . $r++, true);
        }

        $akhir = max($r - 1, 3);
        $s->getStyle("A3:H$akhir")->getBorders()->getAllBorders()->setBorderStyle('thin');
        $s->getStyle('A1:H3')->getFont()->setBold(true);
        $s->getStyle("C4:H$akhir")->getNumberFormat()->setFormatCode('#,##0');
        $s->getStyle("D4:E$akhir")->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (range('B', 'H') as $c) {
            $s->getColumnDimension($c)->setAutoSize(true);
        }
        $s->getColumnDimension('A')->setWidth(16);

        if ($this->catatan) {
            $r += 2;
            $s->setCellValue('A' . $r++, 'Catatan:');
            foreach ($this->catatan as $c) {
                $s->setCellValueExplicit('A' . $r++, $c, 's');
            }
        }
    }
}
