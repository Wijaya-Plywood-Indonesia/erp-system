<?php

namespace App\Filament\Pages;

use App\Models\GudangSatuMutasiKeluar;
use App\Models\GudangSatuMutasiKeluarPalet;
use App\Models\StokGudangSatu;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class GudangSatu extends Page
{
    use HasPageShield;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';
    protected static ?string $navigationLabel = 'Gudang Satu';
    protected static ?string $title = 'Gudang Satu';
    protected static string|UnitEnum|null $navigationGroup = 'Gudang';
    protected static ?int $navigationSort = 25;

    protected string $view = 'filament.pages.gudang-satu';

    // Nilai tersimpan HARUS 'hotpress' (huruf kecil) karena VIEW
    // serah_terima_masuk_hp memfilter LOWER(mk.tujuan) = 'hotpress'.
    public const TUJUAN_HOTPRESS = 'hotpress';

    // Tujuan lain nanti tinggal ditambah di dua konstanta ini.
    public const TUJUAN_OPTIONS = [self::TUJUAN_HOTPRESS];

    public const TUJUAN_LABELS = [self::TUJUAN_HOTPRESS => 'Produksi Hotpress'];

    public string $search = '';

    public string $keluarSearchQuery = '';

    public bool $showFormKeluarModal = false;

    public ?int $selectedStokId = null;

    public $jumlahPalet = 1;

    public array $paletQuantities = [0 => ''];

    public string $tujuanKeluar = self::TUJUAN_HOTPRESS;

    public string $keteranganKeluar = '';

    public function hitungKubikasi(float $p, float $l, float $t, ?int $lembar): float
    {
        return ($p * $l * $t * ($lembar ?? 0)) / 10000000;
    }

    /** Lembar yang sudah dicatat keluar tetapi belum diterima/ditolak Hotpress. */
    protected function pendingLembar(StokGudangSatu $stok): int
    {
        return (int) GudangSatuMutasiKeluarPalet::query()
            ->whereNull('diterima_by')
            ->whereNull('ditolak_by')
            ->whereHas('mutasiKeluar', fn ($q) => $q
                ->where('id_jenis_kayu', $stok->id_jenis_kayu)
                ->where('panjang', $stok->panjang)
                ->where('lebar', $stok->lebar)
                ->where('tebal', $stok->tebal)
                ->where('kw_grade', $stok->kw_grade))
            ->sum('jumlah_lembar');
    }

    public function getStokProperty(): Collection
    {
        return StokGudangSatu::with('jenisKayu')
            ->where('stok_lembar', '!=', 0)
            ->get()
            ->filter(fn ($s) => $s->jenisKayu !== null)
            ->filter(function ($s) {
                $q = strtolower(trim($this->search));
                if ($q === '') {
                    return true;
                }

                return str_contains(strtolower($s->jenisKayu->nama_kayu), $q)
                    || str_contains(strtolower((string) $s->kw_grade), $q)
                    || str_contains(strtolower(($s->panjang + 0).'x'.($s->lebar + 0).'x'.($s->tebal + 0)), $q);
            })
            ->sortBy([['tebal', 'asc'], ['panjang', 'asc'], ['lebar', 'asc']])
            ->values();
    }

    /** Opsi untuk pop up Catat Barang Keluar (komponen x-pilih-stok). */
    public function getStokOpsiKeluarProperty(): array
    {
        return StokGudangSatu::with('jenisKayu')
            ->where('stok_lembar', '>', 0)
            ->get()
            ->filter(fn ($s) => $s->jenisKayu !== null)
            ->sortBy([['tebal', 'asc'], ['panjang', 'asc'], ['lebar', 'asc']])
            ->map(fn ($s) => [
                'id'   => (string) $s->id,
                'kayu' => (string) $s->jenisKayu->nama_kayu,
                'kw'   => (string) $s->kw_grade,
                'p'    => (float) $s->panjang,
                'l'    => (float) $s->lebar,
                't'    => (float) $s->tebal,
                'sisa' => max(0, (int) $s->stok_lembar - $this->pendingLembar($s)),
            ])
            ->values()
            ->all();
    }

    public function updatedJumlahPalet($value): void
    {
        if ($value === '' || $value === null || $value === 0 || $value === '0') {
            return;
        }

        $count = max(1, intval($value));
        $this->paletQuantities = array_slice($this->paletQuantities, 0, $count);

        while (count($this->paletQuantities) < $count) {
            $this->paletQuantities[] = '';
        }
    }

    public function hapusPalet(int $index): void
    {
        if (isset($this->paletQuantities[$index])) {
            unset($this->paletQuantities[$index]);
            $this->paletQuantities = array_values($this->paletQuantities);
            $this->jumlahPalet = count($this->paletQuantities);
        }
    }

    public function prosesKeluar(): void
    {
        logger('GUDANG SATU prosesKeluar dipanggil', [
            'stok'   => $this->selectedStokId,
            'palet'  => $this->paletQuantities,
            'tujuan' => $this->tujuanKeluar,
        ]);

        $totalLembar = array_sum(array_map('intval', $this->paletQuantities));

        if (! $this->selectedStokId || $totalLembar <= 0) {
            Notification::make()->danger()
                ->title('Input Gagal')
                ->body('Pilih barang dan isi kuantitas palet.')
                ->send();

            return;
        }

        if (! in_array($this->tujuanKeluar, self::TUJUAN_OPTIONS, true)) {
            Notification::make()->danger()
                ->title('Input Gagal')
                ->body('Tujuan keluar tidak valid.')
                ->send();

            return;
        }

        try {
            DB::transaction(function () use ($totalLembar) {
                $stok = StokGudangSatu::lockForUpdate()->findOrFail($this->selectedStokId);

                $tersedia = (int) $stok->stok_lembar - $this->pendingLembar($stok);

                if ($totalLembar > $tersedia) {
                    throw new \Exception("Sisa stok tidak mencukupi. Tersedia (setelah dikurangi kiriman yang menunggu diterima): {$tersedia} lembar.");
                }

                $mutasi = GudangSatuMutasiKeluar::create([
                    'id_jenis_kayu'  => $stok->id_jenis_kayu,
                    'panjang'        => $stok->panjang,
                    'lebar'          => $stok->lebar,
                    'tebal'          => $stok->tebal,
                    'kw_grade'       => $stok->kw_grade,
                    'jumlah_palet'   => count($this->paletQuantities),
                    'stok_lembar'    => $totalLembar,
                    'stok_kubikasi'  => $this->hitungKubikasi((float) $stok->panjang, (float) $stok->lebar, (float) $stok->tebal, $totalLembar),
                    'tujuan'         => $this->tujuanKeluar,
                    'dikeluarkan_by' => Auth::id(),
                    'keterangan'     => trim($this->keteranganKeluar) !== '' ? trim($this->keteranganKeluar) : null,
                ]);

                foreach ($this->paletQuantities as $index => $qtyRaw) {
                    $qty = intval($qtyRaw);
                    if ($qty <= 0) {
                        continue;
                    }

                    GudangSatuMutasiKeluarPalet::create([
                        'id_mutasi_keluar' => $mutasi->id,
                        'nomor_palet'      => $index + 1,
                        'jumlah_lembar'    => $qty,
                    ]);
                }
                // Hotpress tidak butuh baris antrean terpisah: ditarik oleh
                // VIEW serah_terima_masuk_hp.
            });

            $this->selectedStokId = null;
            $this->jumlahPalet = 1;
            $this->paletQuantities = [0 => ''];
            $this->tujuanKeluar = self::TUJUAN_HOTPRESS;
            $this->keteranganKeluar = '';
            $this->showFormKeluarModal = false;

            Notification::make()->success()
                ->title('Mutasi Keluar Dicatat')
                ->body("{$totalLembar} lembar tercatat dikirim ke Hotpress. Menunggu diterima di sana.")
                ->send();
        } catch (\Exception $e) {
            Notification::make()->danger()
                ->title('Gagal Mengeluarkan Barang')
                ->body($e->getMessage())
                ->send();
        }
    }

    public function getRiwayatKeluarProperty(): Collection
    {
        $query = GudangSatuMutasiKeluar::with([
            'jenisKayu',
            'operator',
            'palets' => fn ($q) => $q->whereNull('ditolak_by'),
        ])->tidakDitolak()->orderByDesc('created_at');

        if (trim($this->keluarSearchQuery) !== '') {
            $q = strtolower(trim($this->keluarSearchQuery));
            $query->where(function ($query) use ($q) {
                $query->whereHas('jenisKayu', fn ($qr) => $qr->whereRaw('LOWER(nama_kayu) LIKE ?', ["%{$q}%"]))
                    ->orWhereRaw('LOWER(kw_grade) LIKE ?', ["%{$q}%"])
                    ->orWhereRaw('LOWER(tujuan) LIKE ?', ["%{$q}%"])
                    ->orWhereRaw('LOWER(keterangan) LIKE ?', ["%{$q}%"]);
            });
        }

        return $query->limit(50)->get();
    }
}