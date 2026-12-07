<?php

namespace App\Filament\Pages;

use App\Models\GudangSatuLog;
use App\Models\StokGudangSatu as StokGudangSatuModel;
use App\Models\JenisKayu;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Pages\Page;
use UnitEnum;

class StokGudangSatu extends Page
{
    use HasPageShield;

    protected string $view = 'filament.pages.stok-gudang-satu';
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Stok Gudang Satu';
    protected static string|UnitEnum|null $navigationGroup = 'Stok';
    protected static ?string $title          = 'Stok Gudang Satu';
    protected static ?int    $navigationSort = 9;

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
            $latestIds = GudangSatuLog::query()
                ->whereDate('tanggal', '<=', $this->filterTanggal)
                ->selectRaw('MAX(id) as id')
                ->groupBy('id_jenis_kayu', 'panjang', 'lebar', 'tebal', 'kw_grade');

            return GudangSatuLog::with(['jenisKayu'])
                ->whereIn('id', $latestIds)
                ->when($this->filterJenisKayu, fn($q) => $q->where('id_jenis_kayu', $this->filterJenisKayu))
                ->when($this->filterTebal,     fn($q) => $q->where('tebal',     $this->filterTebal))
                ->when($this->filterKw,        fn($q) => $q->where('kw_grade', $this->filterKw))
                ->where('stok_lembar_after', '!=', 0)
                ->selectRaw('*, stok_lembar_after as stok_lembar, stok_kubikasi_after as stok_kubikasi, nilai_stok_after as nilai_stok')
                ->get();
        }

        return StokGudangSatuModel::with(['jenisKayu', 'lastLog'])
            ->when($this->filterJenisKayu, fn($q) => $q->where('id_jenis_kayu', $this->filterJenisKayu))
            ->when($this->filterTebal,     fn($q) => $q->where('tebal',     $this->filterTebal))
            ->when($this->filterKw,        fn($q) => $q->where('kw_grade', $this->filterKw))
            ->where('stok_lembar', '!=', 0)
            ->get();
    }

    public function getGroupedSummariesProperty()
    {
        return $this->summaries->groupBy('tebal')->sortKeys();
    }

    public function getKwListProperty()
    {
        return StokGudangSatuModel::where('stok_lembar', '!=', 0)->distinct()->pluck('kw_grade');
    }

    public function getTebalListProperty()
    {
        return StokGudangSatuModel::where('stok_lembar', '!=', 0)->distinct()->pluck('tebal');
    }

    public function getTotalNilaiStokProperty(): float
    {
        return (float) StokGudangSatuModel::where('stok_lembar', '!=', 0)
            ->when($this->filterJenisKayu, fn($q) => $q->where('id_jenis_kayu', $this->filterJenisKayu))
            ->sum('nilai_stok');
    }

    public function getTotalLembarProperty(): int
    {
        return (int) StokGudangSatuModel::where('stok_lembar', '!=', 0)
            ->when($this->filterJenisKayu, fn($q) => $q->where('id_jenis_kayu', $this->filterJenisKayu))
            ->sum('stok_lembar');
    }
}
