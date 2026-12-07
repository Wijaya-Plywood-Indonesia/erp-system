<?php

namespace App\Filament\Pages;

use App\Models\HppPlatformMthLog;
use App\Models\StokPlatformMth as StokPlatformMthModel;
use App\Models\JenisKayu;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Pages\Page;
use UnitEnum;

class StokPlatformMth extends Page
{
    use HasPageShield;

    protected string $view = 'filament.pages.stok-platform-mth';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationLabel = 'Stok Platform MTH';
    protected static string|UnitEnum|null $navigationGroup = 'Stok';
    protected static ?string $title          = 'Stok Platform MTH';
    protected static ?int    $navigationSort = 5;

    // State untuk filtering di UI Blade
    public string $filterTanggal   = '';
    public string $filterJenisKayu = '';
    public string $filterTebal     = '';
    public string $filterKw        = '';

    public bool $showKubikasi   = false;
    public bool $showHppAverage = false;
    public bool $showNilaiStok  = false;

    public function getSummariesProperty()
    {
        if ($this->filterTanggal) {
            $latestIds = HppPlatformMthLog::query()
                ->whereDate('tanggal', '<=', $this->filterTanggal)
                ->selectRaw('MAX(id) as id')
                ->groupBy('id_jenis_kayu', 'panjang', 'lebar', 'tebal', 'kw_grade');

            return HppPlatformMthLog::with(['jenisKayu'])
                ->whereIn('id', $latestIds)
                ->when($this->filterJenisKayu, fn($q) => $q->where('id_jenis_kayu', $this->filterJenisKayu))
                ->when($this->filterTebal,     fn($q) => $q->where('tebal',     $this->filterTebal))
                ->when($this->filterKw,        fn($q) => $q->where('kw_grade', $this->filterKw))
                ->where('stok_lembar_after', '<>', 0)
                ->selectRaw('*, stok_lembar_after as stok_lembar, stok_kubikasi_after as stok_kubikasi, nilai_stok_after as nilai_stok')
                ->get();
        }

        return StokPlatformMthModel::with(['jenisKayu', 'lastLog'])
            ->when($this->filterJenisKayu, fn($q) => $q->where('id_jenis_kayu', $this->filterJenisKayu))
            ->when($this->filterTebal,     fn($q) => $q->where('tebal',     $this->filterTebal))
            ->when($this->filterKw,        fn($q) => $q->where('kw_grade', $this->filterKw))
            ->where('stok_lembar', '<>', 0)
            ->get();
    }

    public function getGroupedSummariesProperty()
    {
        return $this->summaries->groupBy('tebal')->sortKeys();
    }

    public function getKwListProperty()
    {
        return StokPlatformMthModel::where('stok_lembar', '<>', 0)->distinct()->pluck('kw_grade');
    }

    public function getTebalListProperty()
    {
        return StokPlatformMthModel::where('stok_lembar', '<>', 0)->distinct()->pluck('tebal');
    }

    public function getTotalNilaiStokProperty(): float
    {
        return (float) StokPlatformMthModel::where('stok_lembar', '<>', 0)
            ->when($this->filterJenisKayu, fn($q) => $q->where('id_jenis_kayu', $this->filterJenisKayu))
            ->sum('nilai_stok');
    }

    public function getTotalLembarProperty(): int
    {
        return (int) StokPlatformMthModel::where('stok_lembar', '<>', 0)
            ->when($this->filterJenisKayu, fn($q) => $q->where('id_jenis_kayu', $this->filterJenisKayu))
            ->sum('stok_lembar');
    }
}