<?php

namespace App\Filament\Pages;

use App\Exports\OngkosPotAfalanExport;
use App\Filament\Pages\OngkosPotAfalan\Queries\LoadOngkosPotAfalan;
use App\Filament\Pages\OngkosPotAfalan\Transformers\OngkosPotAfalanDataMap as Map;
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

class OngkosPotAfalan extends Page
{
    use InteractsWithForms;
    use HasPageShield;

    protected static string|null|BackedEnum $navigationIcon = 'heroicon-o-scissors';
    protected string $view = 'filament.pages.ongkos-pot-afalan';
    protected static string|null|UnitEnum $navigationGroup = 'Ongkos';
    protected static ?string $navigationLabel = 'Ongkos Pot Afalan';
    protected static ?string $title = 'Ongkos Pot Afalan';
    protected static ?int $navigationSort = 4;

    public ?array $filterData = [];
    public array $laporan = [];
    public string $tabel = 'siku'; // siku | jelek | guillotine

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

            $sumber = LoadOngkosPotAfalan::fetch($start->toDateString(), $end->toDateString());
            $this->laporan = Map::make($sumber, $start, $end, $this->tarifPekerja());

            if (collect($sumber)->every(fn ($c) => $c->isEmpty())) {
                Notification::make()->title('Belum ada produksi pot afalan / guillotine di bulan ini')->warning()->send();
            }
        } catch (\Throwable $e) {
            Log::error('OngkosPotAfalan: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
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

            return OngkosPotAfalanExport::download($this->laporan, $bulan, 'Ongkos_Pot_Afalan_Wijaya_' . $bulan->format('Y-m') . '.xlsx');
        } catch (\Throwable $e) {
            Log::error('OngkosPotAfalan export: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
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
