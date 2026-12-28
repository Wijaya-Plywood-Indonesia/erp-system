<?php

namespace App\Filament\Pages;

use App\Exports\OngkosPilihNyusupExport;
use App\Filament\Pages\OngkosPilihNyusup\Queries\LoadOngkosPilihNyusup as Load;
use App\Filament\Pages\OngkosPilihNyusup\Transformers\OngkosPilihNyusupDataMap as Map;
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

class OngkosPilihNyusup extends Page
{
    use InteractsWithForms;
    use HasPageShield;

    public const BAGIAN = [
        'pilih' => 'Pilih Plywood',
        'nyusup' => 'Nyusup',
    ];

    protected static string|null|BackedEnum $navigationIcon = 'heroicon-o-magnifying-glass';
    protected string $view = 'filament.pages.ongkos-pilih-nyusup';
    protected static string|null|UnitEnum $navigationGroup = 'Ongkos';
    protected static ?string $navigationLabel = 'Ongkos Pilih + Nyusup';
    protected static ?string $title = 'Ongkos Pilih Plywood + Nyusup';
    protected static ?int $navigationSort = 10;

    public ?array $filterData = [];
    public array $laporan = [];
    public string $tab = 'pilih';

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
                $this->laporan[$key] = Map::$key(Load::$key($start, $end), $tarif);
            }
        } catch (\Throwable $e) {
            Log::error('OngkosPilihNyusup: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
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

        return OngkosPilihNyusupExport::download(
            $this->laporan, self::BAGIAN,
            'Ongkos_Pilih_Nyusup_' . strtolower($this->bulanTerpilih()->copy()->locale('id')->translatedFormat('F_Y')) . '.xlsx'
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
