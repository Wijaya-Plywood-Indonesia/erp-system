<?php

namespace App\Filament\Pages;

use App\Exports\OngkosStikBongkarExport;
use App\Filament\Pages\OngkosStikBongkar\Queries\LoadOngkosStikBongkar;
use App\Filament\Pages\OngkosStikBongkar\Transformers\OngkosStikBongkarDataMap as Map;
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
use UnitEnum;

class OngkosStikBongkar extends Page
{
    use InteractsWithForms;
    use HasPageShield;

    protected static string|null|BackedEnum $navigationIcon = 'heroicon-o-archive-box-arrow-down';
    protected string $view = 'filament.pages.ongkos-stik-bongkar';
    protected static string|null|UnitEnum $navigationGroup = 'Ongkos';
    protected static ?string $navigationLabel = 'Ongkos Stik + Bongkar';
    protected static ?string $title = 'Ongkos Stik + Bongkar';
    protected static ?int $navigationSort = 8;

    public ?array $filterData = [];
    public array $laporan = [];
    public string $sisi = 'stik'; // 'stik' | 'bongkar'

    /** Baru untuk Wijaya. */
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
                Select::make('bulan')->label('Bulan')->options($bulan)->native(false)->live()
                    ->afterStateUpdated(fn () => $this->muatData()),
                Select::make('tahun')->label('Tahun')->options($tahun)->native(false)->live()
                    ->afterStateUpdated(fn () => $this->muatData()),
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

            $stik = LoadOngkosStikBongkar::stik($start->toDateString(), $end->toDateString());
            $bongkar = LoadOngkosStikBongkar::bongkar($start->toDateString(), $end->toDateString());

            $this->laporan = Map::make($stik, $bongkar, $start, $end, $this->tarifPekerja(), $this->tarifKedi($bongkar));

            if ($stik->isEmpty() && $bongkar->isEmpty()) {
                Notification::make()->title('Belum ada produksi stik / bongkar kedi di bulan ini')->warning()->send();
            }
        } catch (\Throwable $e) {
            Log::error('OngkosStikBongkar: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            $this->laporan = [];
            Notification::make()->title('Gagal memuat data')->body('Cek log aplikasi.')->danger()->send();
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

            return OngkosStikBongkarExport::download(
                $this->laporan, $bulan, 'Ongkos_Stik_Bongkar_Wijaya_' . $bulan->format('Y-m') . '.xlsx'
            );
        } catch (\Throwable $e) {
            Log::error('OngkosStikBongkar export: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            Notification::make()->title('Export gagal')->body(\Illuminate\Support\Str::limit($e->getMessage(), 300))->danger()->persistent()->send();
            return null;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Download Excel')->icon('heroicon-o-arrow-down-tray')
                ->color('success')->action('exportToExcel'),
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

    /** Tarif kedi = rata-rata ongkos_mesin (> 0) mesin kedi yang dipakai bulan ini. */
    private function tarifKedi($bongkar): float
    {
        $rata = $bongkar
            ->map(fn ($p) => (float) ($p->mesin->ongkos_mesin ?? 0))
            ->filter(fn ($v) => $v > 0)
            ->avg();

        return $rata ? round($rata) : (float) Map::TARIF_KEDI_DEFAULT;
    }
}
