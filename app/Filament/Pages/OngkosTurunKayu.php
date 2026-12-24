<?php

namespace App\Filament\Pages;

use App\Exports\OngkosTurunKayuExport;
use App\Filament\Pages\OngkosTurunKayu\Queries\LoadOngkosTurunKayu;
use App\Filament\Pages\OngkosTurunKayu\Transformers\OngkosTurunKayuDataMap as Map;
use App\Models\HargaPegawai;
use App\Support\Brand;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use UnitEnum;

class OngkosTurunKayu extends Page
{
    use InteractsWithForms;
    use HasPageShield;

    protected static string|null|BackedEnum $navigationIcon = 'heroicon-o-truck';
    protected string $view = 'filament.pages.ongkos-turun-kayu';
    protected static string|null|UnitEnum $navigationGroup = 'Ongkos';
    protected static ?string $navigationLabel = 'Ongkos Turun Kayu';
    protected static ?string $title = 'Ongkos Turun Kayu';
    protected static ?int $navigationSort = 10;

    public ?array $filterData = [];
    public array $laporan = [];

    public static function shouldRegisterNavigation(): bool
    {
        return Brand::key() === 'wijaya' && static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(Brand::key() === 'wijaya', 404);

        $acuan = now()->day <= 10 ? now()->subMonth() : now();
        $this->form->fill(['bulan' => (int) $acuan->month, 'tahun' => (int) $acuan->year]);
        $this->muatData();
    }

    protected function getFormSchema(): array
    {
        $bulan = [];
        foreach (range(1, 12) as $m) {
            $bulan[$m] = Carbon::create(null, $m, 1)->locale('id')->translatedFormat('F');
        }
        $tahun = collect(range(now()->year - 3, now()->year))->mapWithKeys(fn ($y) => [$y => $y])->all();

        return [
            Section::make('Periode')->schema([
                Select::make('bulan')->label('Bulan')->options($bulan)->native(false)->live()->afterStateUpdated(fn () => $this->muatData()),
                Select::make('tahun')->label('Tahun')->options($tahun)->native(false)->live()->afterStateUpdated(fn () => $this->muatData()),
            ])->columns(2),
        ];
    }

    protected function getFormStatePath(): string
    {
        return 'filterData';
    }

    public function muatData(): void
    {
        try {
            $bulan = $this->bulanTerpilih();
            $start = $bulan->copy()->startOfMonth();
            $end = $bulan->copy()->endOfMonth();

            $turun = LoadOngkosTurunKayu::fetch($start->toDateString(), $end->toDateString());
            $this->laporan = Map::make($turun, $start, $end, $this->tarifPekerja());

            if ($turun->isEmpty()) {
                Notification::make()->title('Belum ada data turun kayu di bulan ini')->warning()->send();
            }
        } catch (\Throwable $e) {
            Log::error('OngkosTurunKayu: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            $this->laporan = [];
            Notification::make()->title('Gagal memuat data')->body(Str::limit($e->getMessage(), 300))->danger()->send();
        }
    }

    public function exportToExcel()
    {
        if (empty($this->laporan['days'])) {
            Notification::make()->title('Tidak ada data untuk di-export')->warning()->send();
            return null;
        }

        try {
            $bulan = $this->bulanTerpilih();

            return OngkosTurunKayuExport::download($this->laporan, $bulan, 'Ongkos_Turun_Kayu_Wijaya_' . $bulan->format('Y-m') . '.xlsx');
        } catch (\Throwable $e) {
            Log::error('OngkosTurunKayu export: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            Notification::make()->title('Export gagal')->body(Str::limit($e->getMessage(), 300))->danger()->persistent()->send();
            return null;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Download Excel')->icon('heroicon-o-arrow-down-tray')->color('success')->action('exportToExcel'),
        ];
    }

    private function bulanTerpilih(): Carbon
    {
        $s = $this->filterData;

        return Carbon::create((int) ($s['tahun'] ?? now()->year), (int) ($s['bulan'] ?? now()->month), 1);
    }

    private function tarifPekerja(): float
    {
        return (float) (HargaPegawai::first()->harga ?? Map::TARIF_PEKERJA_DEFAULT);
    }
}
