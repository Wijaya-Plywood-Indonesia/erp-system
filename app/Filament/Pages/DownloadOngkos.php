<?php

namespace App\Filament\Pages;

use App\Exports\OngkosGabunganExport;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use UnitEnum;

class DownloadOngkos extends Page
{
    use HasPageShield;

    protected static string|null|BackedEnum $navigationIcon = 'heroicon-o-arrow-down-tray';
    protected string $view = 'filament.pages.download-ongkos';
    protected static string|null|UnitEnum $navigationGroup = 'Ongkos';
    protected static ?string $navigationLabel = 'Download Ongkos';
    protected static ?string $title = 'Download Excel Ongkos Produksi';
    protected static ?int $navigationSort = 1;

    public int $bulan;
    public int $tahun;

    public function mount(): void
    {
        $acuan = now()->day <= 10 ? now()->subMonthNoOverflow() : now();
        $this->bulan = (int) $acuan->month;
        $this->tahun = (int) $acuan->year;
    }

    public function getDaftarBulan(): array
    {
        return collect(range(1, 12))
            ->mapWithKeys(fn ($m) => [$m => Carbon::create(2000, $m, 1)->locale('id')->translatedFormat('F')])
            ->all();
    }

    /** File Tembel (Repair) sengaja terpisah dari Excel ongkos gabungan. */
    public function unduhTembel()
    {
        $page = new OngkosTembelRepair();
        $page->bulan = $this->bulan;
        $page->tahun = $this->tahun;

        try {
            return $page->exportToExcel();
        } catch (\Throwable $e) {
            Log::error('DownloadTembel: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            Notification::make()->title('Download gagal')->body(Str::limit($e->getMessage(), 300))->danger()->persistent()->send();

            return null;
        }
    }

    public function unduh(string $brand)
    {
        if (! in_array($brand, ['wijaya', 'wahana'], true)) {
            return null;
        }

        try {
            return OngkosGabunganExport::download($brand, $this->bulan, $this->tahun);
        } catch (\Throwable $e) {
            Log::error('DownloadOngkos: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            Notification::make()->title('Download gagal')->body(Str::limit($e->getMessage(), 300))->danger()->persistent()->send();

            return null;
        }
    }
}
