<?php

namespace App\Filament\Pages;

use App\Exports\OngkosHotpressExport;
use App\Filament\Pages\OngkosHotpress\Queries\LoadOngkosHotpress;
use App\Filament\Pages\OngkosHotpress\Transformers\OngkosHotpressDataMap as Map;
use App\Models\HargaPegawai;
use App\Support\Brand;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use UnitEnum;

class OngkosHotpress extends Page
{
    use InteractsWithForms;
    use HasPageShield;

    protected static string|null|BackedEnum $navigationIcon = 'heroicon-o-fire';
    protected string $view = 'filament.pages.ongkos-hotpress';
    protected static string|null|UnitEnum $navigationGroup = 'Ongkos';
    protected static ?string $navigationLabel = 'Ongkos Hotpress';
    protected static ?string $title = 'Ongkos Hotpress';
    protected static ?int $navigationSort = 11;

    public ?array $filterData = [];
    public array $laporan = [];
    public string $shift = 'pagi'; // pagi | malam

    public static function shouldRegisterNavigation(): bool
    {
        return Brand::key() === 'wijaya' && static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(Brand::key() === 'wijaya', 404);

        $acuan = now()->day <= 10 ? now()->subMonth() : now();
        $this->form->fill([
            'bulan' => (int) $acuan->month, 'tahun' => (int) $acuan->year,
            'mesin' => [], 'label' => '',
        ]);
        $this->muatData();
    }

    protected function getFormSchema(): array
    {
        $bulan = [];
        foreach (range(1, 12) as $m) {
            $bulan[$m] = Carbon::create(null, $m, 1)->locale('id')->translatedFormat('F');
        }
        $tahun = collect(range(now()->year - 3, now()->year))->mapWithKeys(fn ($y) => [$y => $y])->all();
        $reload = fn () => $this->muatData();

        return [
            Section::make('Periode')->schema([
                Select::make('bulan')->label('Bulan')->options($bulan)->native(false)->live()->afterStateUpdated($reload),
                Select::make('tahun')->label('Tahun')->options($tahun)->native(false)->live()->afterStateUpdated($reload),
            ])->columns(2),

            // Opsional. Kosongkan saja bila tidak perlu memisahkan mesin (mis. Kecil / Besar).
            Section::make('Pengaturan lanjutan (opsional)')->collapsed()->schema([
                Select::make('mesin')->label('Hanya mesin tertentu')->multiple()->native(false)->live()
                    ->placeholder('Semua mesin')
                    ->options(fn () => LoadOngkosHotpress::mesinHotpress()->pluck('nama_mesin', 'id')->all())
                    ->afterStateUpdated($reload),
                TextInput::make('label')->label('Tambahan judul di Excel (mis. Kecil / Besar)')->live(onBlur: true)
                    ->afterStateUpdated($reload),
            ])->columns(2),
        ];
    }

    public function gantiShift(string $shift): void
    {
        $this->shift = $shift === 'malam' ? 'malam' : 'pagi';
        $this->muatData();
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
            $shift = $this->shift;
            $mesinIds = array_filter((array) ($this->filterData['mesin'] ?? []));

            $produksi = LoadOngkosHotpress::produksi($start->toDateString(), $end->toDateString(), $shift);

            $mesin = LoadOngkosHotpress::mesinHotpress()
                ->when($mesinIds, fn ($c) => $c->whereIn('id', $mesinIds));
            $rata = fn ($kolom, $default) => ($v = $mesin->pluck($kolom)->map(fn ($x) => (float) $x)->filter(fn ($x) => $x > 0)->avg())
                ? round($v) : (float) $default;

            $bahanDb = LoadOngkosHotpress::bahanPenolong()
                ->map(fn ($b) => ['nama' => $b->nama_bahan_penolong, 'harga' => (float) $b->harga])->values()->all();

            $this->laporan = Map::make($produksi, $start, $end, [
                'mesin_ids' => $mesinIds,
                'tarif_pekerja' => (float) (HargaPegawai::first()->harga ?? Map::TARIF_PEKERJA_DEFAULT),
                'penyusutan' => $rata('penyusutan', Map::PENYUSUTAN_DEFAULT),
                'bulanan' => (float) Map::BULANAN_DEFAULT, // bukan dari mesin.ongkos_mesin
                'bahan_db' => $bahanDb,
            ]);

            if ($produksi->isEmpty()) {
                Notification::make()->title('Belum ada produksi hotpress ' . $shift . ' di bulan ini')->warning()->send();
            }
        } catch (\Throwable $e) {
            Log::error('OngkosHotpress: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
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
            $shift = $this->shift === 'malam' ? 'Malam' : 'Pagi';
            $judul = trim('Hotpress ' . $shift . ' ' . ($this->filterData['label'] ?? ''));

            return OngkosHotpressExport::download(
                $this->laporan, $bulan, $judul,
                'Ongkos_Hotpress_' . $shift . '_Wijaya_' . $bulan->format('Y-m') . '.xlsx'
            );
        } catch (\Throwable $e) {
            Log::error('OngkosHotpress export: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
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
}
