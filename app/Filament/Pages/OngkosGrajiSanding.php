<?php

namespace App\Filament\Pages;

use App\Exports\OngkosGrajiSandingExport;
use App\Filament\Pages\OngkosGrajiSanding\Queries\LoadOngkosGrajiSanding as Load;
use App\Filament\Pages\OngkosGrajiSanding\Transformers\OngkosGrajiSandingDataMap as Map;
use App\Models\HargaPegawai;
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

class OngkosGrajiSanding extends Page
{
    use InteractsWithForms;
    use HasPageShield;

    public const BAGIAN = [
        'graji_pagi' => 'Graji Pagi',
        'graji_malam' => 'Graji Malam',
        'sanding_pagi' => 'Sanding Pagi',
        'sanding_malam' => 'Sanding Malam',
    ];

    protected static string|null|BackedEnum $navigationIcon = 'heroicon-o-scissors';
    protected string $view = 'filament.pages.ongkos-graji-sanding';
    protected static string|null|UnitEnum $navigationGroup = 'Ongkos';
    protected static ?string $navigationLabel = 'Ongkos Graji + Sanding';
    protected static ?string $title = 'Ongkos Graji Triplek + Sanding';
    protected static ?int $navigationSort = 9;

    public ?array $filterData = [];
    public array $laporan = [];
    public string $tab = 'graji_pagi';

    public function mount(): void
    {
        $acuan = now()->day <= 10 ? now()->subMonthNoOverflow() : now();
        $this->form->fill(['bulan' => (int) $acuan->month, 'tahun' => (int) $acuan->year]);
        $this->muatData();
    }

    protected function getFormSchema(): array
    {
        $bulan = [];
        foreach (range(1, 12) as $m) {
            $bulan[$m] = Carbon::create(2000, $m, 1)->locale('id')->translatedFormat('F');
        }
        $tahun = collect(range(now()->year - 3, now()->year))->mapWithKeys(fn ($y) => [$y => $y])->all();
        $reload = fn () => $this->muatData();

        return [
            Section::make('Periode')->schema([
                Select::make('bulan')->options($bulan)->native(false)->live()->afterStateUpdated($reload),
                Select::make('tahun')->options($tahun)->native(false)->live()->afterStateUpdated($reload),
            ])->columns(2),
        ];
    }

    protected function getFormStatePath(): string
    {
        return 'filterData';
    }

    public function gantiTab(string $tab): void
    {
        if (isset(self::BAGIAN[$tab])) {
            $this->tab = $tab;
        }
    }

    public function muatData(): void
    {
        try {
            $bulan = $this->bulanTerpilih();
            $start = $bulan->copy()->startOfMonth()->toDateString();
            $end = $bulan->copy()->endOfMonth()->toDateString();
            $tarif = (float) (HargaPegawai::first()->harga ?? Map::TARIF_PEKERJA_DEFAULT);

            $this->laporan = [];
            foreach (array_keys(self::BAGIAN) as $key) {
                [$jenis, $shift] = explode('_', $key);
                $this->laporan[$key] = Map::$jenis(Load::$jenis($start, $end, $shift), $tarif);
            }
        } catch (\Throwable $e) {
            Log::error('OngkosGrajiSanding: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            $this->laporan = [];
            Notification::make()->title('Gagal memuat data')->body(Str::limit($e->getMessage(), 300))->danger()->send();
        }
    }

    public function exportToExcel()
    {
        if (collect($this->laporan)->every(fn ($l) => empty($l['blok']))) {
            Notification::make()->title('Tidak ada data untuk di-export')->warning()->send();

            return null;
        }

        return OngkosGrajiSandingExport::download(
            $this->laporan, self::BAGIAN,
            'Ongkos_Graji_Sanding_' . strtolower($this->bulanTerpilih()->copy()->locale('id')->translatedFormat('F_Y')) . '.xlsx'
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Download Excel')->icon('heroicon-o-arrow-down-tray')->color('success')->action('exportToExcel'),
        ];
    }

    private function bulanTerpilih(): Carbon
    {
        return Carbon::create((int) ($this->filterData['tahun'] ?? now()->year), (int) ($this->filterData['bulan'] ?? now()->month), 1);
    }
}