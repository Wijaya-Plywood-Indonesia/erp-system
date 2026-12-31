<?php

namespace App\Filament\Pages;

use App\Exports\OngkosTembelRepairExport;
use App\Filament\Pages\OngkosTembelRepair\OngkosTembelRepairData;
use App\Support\Brand;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

class OngkosTembelRepair extends Page
{
    use HasPageShield;

    protected static string|null|BackedEnum $navigationIcon = 'heroicon-o-banknotes';
    protected string $view = 'filament.pages.ongkos-tembel-repair';
    protected static string|null|UnitEnum $navigationGroup = 'Ongkos';
    protected static ?string $navigationLabel = 'Ongkos Tembel (Repair)';
    protected static ?string $title = 'Ongkos Tembel (Repair)';
    protected static ?int $navigationSort = 12;

    public int $bulan;
    public int $tahun;
    public array $blok = [];

    public function mount(): void
    {
        $acuan = now()->day <= 10 ? now()->subMonthNoOverflow() : now();
        $this->bulan = (int) $acuan->month;
        $this->tahun = (int) $acuan->year;
        $this->muatData();
    }

    public function updatedBulan(): void
    {
        $this->muatData();
    }

    public function updatedTahun(): void
    {
        $this->muatData();
    }

    public function muatData(): void
    {
        $this->blok = OngkosTembelRepairData::bulan($this->periode());
    }

    private function periode(): Carbon
    {
        return Carbon::create($this->tahun, $this->bulan, 1);
    }

    public function exportToExcel()
    {
        $this->muatData();
        if (! $this->blok) {
            Notification::make()->title('Tidak ada data tembel pada bulan ini')->warning()->send();

            return null;
        }

        $nama = strtolower($this->periode()->locale('id')->translatedFormat('F_Y'));

        return OngkosTembelRepairExport::download(
            $this->blok, $this->periode(), Brand::key(), ucfirst(Brand::key()) . "_tembel_{$nama}.xlsx"
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Download Excel')->icon('heroicon-o-arrow-down-tray')
                ->color('success')->action('exportToExcel'),
        ];
    }
}
