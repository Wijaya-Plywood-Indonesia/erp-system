<?php

namespace App\Filament\Pages;

use App\Models\HargaKayu;
use App\Models\HargaKayuLog;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Renderless;
use UnitEnum;

class UpdateHargaKayu extends Page
{
    use HasPageShield;

    protected static string|UnitEnum|null $navigationGroup = 'Kayu';

    protected static ?string $navigationLabel = 'Update Harga Kayu';

    protected string $view = 'filament.pages.update-harga-kayu';

    public Collection $prices;

    public array $inputs = [];

    public array $originalPrices = [];

    public bool $hasPending = false;

    public bool $hasRejected = false;

    public function mount(): void
    {
        $this->loadPrices();
    }

    protected function loadPrices(): void
    {
        $this->hasPending = HargaKayu::where('status', 'pending')->exists();
        $this->hasRejected = HargaKayu::where('status', 'ditolak')->exists();
        $this->prices = HargaKayu::with('jenisKayu')
            ->whereHas('jenisKayu')
            ->orderBy('diameter_terkecil')
            ->get();

        $this->inputs = [];
        $this->originalPrices = [];

        foreach ($this->prices as $price) {
            $this->inputs[$price->id] = $price->harga_baru ?? $price->harga_beli;
            $this->originalPrices[$price->id] = $price->harga_beli;
        }
    }

    public function getMatrixHeaderProperty(): Collection
    {
        return $this->prices
            ->sortBy('id_jenis_kayu')
            ->groupBy('jenisKayu.nama_kayu')
            ->map(function ($itemsByWood) {
                return $itemsByWood
                    ->groupBy('panjang')
                    ->map(fn($items) => $items->pluck('grade')->unique()->sort())
                    ->sortKeys();
            });
    }

    public function getDiameterRangesProperty(): Collection
    {
        return $this->prices
            ->map(fn($item) => (object) [
                'min' => $item->diameter_terkecil,
                'max' => $item->diameter_terbesar,
            ])
            ->unique(fn($item) => $item->min . '-' . $item->max)
            ->sortBy('min')
            ->values();
    }

    public function getPriceRecord($woodName, $length, $grade, $minD, $maxD)
    {
        return $this->prices
            ->where('jenisKayu.nama_kayu', $woodName)
            ->where('panjang', (int) $length)
            ->where('grade', (int) $grade)
            ->where('diameter_terkecil', $minD)
            ->where('diameter_terbesar', $maxD)
            ->first();
    }

    public function getPendingPricesProperty(): Collection
    {
        return $this->prices->whereIn('status', ['pending', 'ditolak'])->values();
    }

    /**
     * Role yang boleh ACC / Tolak pengajuannya sendiri
     */
    protected function canSelfApprove(): bool
    {
        return (bool) Auth::user()?->hasRole('super_admin');
    }

    public function getCanOverrideProperty(): bool
    {
        return $this->canSelfApprove();
    }

    public function getIsSubmitterProperty(): bool
    {
        if ($this->canSelfApprove()) {
            return false;
        }

        // Dianggap pengaju hanya jika SEMUA baris pending miliknya
        return $this->pendingPrices->isNotEmpty()
            && $this->pendingPrices->every(fn($p) => $p->updated_by === Auth::user()->name);
    }

    /**
     * Format data matriks untuk dikirim ke AlpineJS setiap kali state berubah
     */
    public function getRecordsMapProperty(): array
    {
        return $this->prices->mapWithKeys(function ($p) {
            return [
                $p->id => [
                    'id' => $p->id,
                    'wood' => $p->jenisKayu->nama_kayu,
                    'len' => $p->panjang . 'm',
                    'grade' => 'Grade ' . ($p->grade == 1 ? 'A' : 'B'),
                    'min' => (float) $p->diameter_terkecil,
                    'max' => (float) $p->diameter_terbesar,
                    'diam' => $p->diameter_terkecil . ' – ' . $p->diameter_terbesar,
                    'oldPrice' => (int) $p->harga_beli,
                    'newPrice' => $p->harga_baru !== null ? (int) $p->harga_baru : (int) $p->harga_beli,
                    'status' => $p->status,
                    'note' => $p->catatan_penolakan,
                ],
            ];
        })->toArray();
    }

    protected function notifyMatrixUpdated(): void
    {
        $this->dispatch(
            'matrix-updated',
            records: $this->recordsMap,
            hasPending: $this->hasPending,
            isSubmitter: $this->isSubmitter,
            pendingCount: $this->pendingPrices->count(),
        );
    }

    /**
     * Baris yang boleh di-ACC / ditolak: masih diajukan, bukan milik sendiri (kecuali super admin),
     * dan dikunci sampai transaksi selesai. Panggil di dalam DB::transaction.
     */
    protected function reviewableRows(array $ids): Collection
    {
        return HargaKayu::whereIn('id', $ids)
            ->whereIn('status', ['pending', 'ditolak'])
            ->when(
                ! $this->canSelfApprove(),
                fn($query) => $query->where('updated_by', '!=', Auth::user()->name)
            )
            ->lockForUpdate()
            ->get();
    }

    /**
     * Mengajukan perubahan harga (wajib lewat fase Ajukan Review)
     */
    public function submit(array $drafts = []): void
    {
        if (! $this->canSelfApprove() && HargaKayu::where('status', 'pending')->exists()) {
            Notification::make()->title('Masih ada pengajuan aktif yang menunggu review')->warning()->send();

            return;
        }

        $count = 0;

        DB::transaction(function () use ($drafts, &$count) {
            foreach ($drafts as $id => $hargaBaru) {
                // Tolak input kosong, bukan angka, nol, atau negatif
                if (! is_numeric($hargaBaru) || (int) $hargaBaru <= 0) {
                    continue;
                }

                $hargaKayu = HargaKayu::lockForUpdate()->find($id);

                if (! $hargaKayu) {
                    continue;
                }

                if ((int) $hargaBaru === (int) $hargaKayu->harga_beli && $hargaKayu->status !== 'ditolak') {
                    continue;
                }

                // Nilai sama dengan yang sedang pending: jangan ganti pemiliknya
                if ($hargaKayu->status === 'pending' && (int) $hargaKayu->harga_baru === (int) $hargaBaru) {
                    continue;
                }

                $hargaKayu->update([
                    'harga_baru' => (int) $hargaBaru,
                    'status' => 'pending',
                    'updated_by' => Auth::user()->name,
                    'catatan_penolakan' => null,
                ]);

                $count++;
            }
        });

        if ($count === 0) {
            Notification::make()->title('Belum ada perubahan harga yang valid')->warning()->send();

            return;
        }

        Notification::make()
            ->title("{$count} perubahan harga berhasil diajukan")
            ->body('Menunggu proses ACC / Tolak dari approver.')
            ->success()
            ->send();

        $this->loadPrices();
        $this->notifyMatrixUpdated();
    }

    /**
     * Menyetujui (ACC) harga yang dipilih
     */
    public function approve(array $ids = []): void
    {
        if (empty($ids)) {
            Notification::make()->title('Pilih sel pengajuan terlebih dahulu')->warning()->send();

            return;
        }

        $count = 0;

        DB::transaction(function () use ($ids, &$count) {
            foreach ($this->reviewableRows($ids) as $row) {
                if ($row->harga_baru === null) {
                    continue;
                }

                HargaKayuLog::create([
                    'id_harga_kayu' => $row->id,
                    'harga_lama' => $row->harga_beli,
                    'harga_baru' => $row->harga_baru,
                    'petugas' => Auth::user()->name,
                    'aksi' => 'Persetujuan Harga',
                ]);

                $row->update([
                    'harga_terakhir' => $row->harga_beli,
                    'harga_beli' => $row->harga_baru,
                    'harga_baru' => null,
                    'status' => null,
                    'catatan_penolakan' => null,
                    'approved_by' => Auth::user()->name,
                ]);

                $count++;
            }
        });

        if ($count === 0) {
            Notification::make()->title('Tidak ada pengajuan yang bisa Anda ACC')->warning()->send();
        } else {
            Notification::make()->title("{$count} harga berhasil di-ACC")->success()->send();
        }

        $this->loadPrices();
        $this->notifyMatrixUpdated();
    }

    /**
     * Menolak pengajuan harga yang dipilih beserta alasannya
     */
    public function reject(array $ids = [], ?string $note = null): void
    {
        if (empty($ids)) {
            Notification::make()->title('Pilih sel pengajuan terlebih dahulu')->warning()->send();

            return;
        }

        $reason = filled($note) ? trim($note) : 'Ditolak oleh approver';
        $count = 0;

        DB::transaction(function () use ($ids, $reason, &$count) {
            foreach ($this->reviewableRows($ids) as $row) {
                HargaKayuLog::create([
                    'id_harga_kayu' => $row->id,
                    'harga_lama' => $row->harga_beli,
                    'harga_baru' => $row->harga_baru,
                    'petugas' => Auth::user()->name,
                    'aksi' => 'Penolakan Harga: ' . $reason,
                ]);

                $row->update([
                    'harga_baru' => null,
                    'status' => null,
                    'catatan_penolakan' => null,
                    'approved_by' => Auth::user()->name,
                ]);

                $count++;
            }
        });

        if ($count === 0) {
            Notification::make()->title('Tidak ada pengajuan yang bisa Anda tolak')->warning()->send();
        } else {
            Notification::make()
                ->title("{$count} pengajuan ditolak")
                ->body("Alasan: {$reason}")
                ->warning()
                ->send();
        }

        $this->loadPrices();
        $this->notifyMatrixUpdated();
    }

    /**
     * Data riwayat ACC / Tolak untuk panel samping
     */
    #[Renderless]
    public function getPriceHistory(int $limit = 50): array
    {
        $limit = max(1, min($limit, 500));
        $logs = HargaKayuLog::orderByDesc('id')->limit($limit + 1)->get();

        // Ambil spesifikasi kayu sekali saja (hindari query berulang)
        $prices = HargaKayu::with('jenisKayu')
            ->whereIn('id', $logs->pluck('id_harga_kayu'))
            ->get()
            ->keyBy('id');

        $rows = $logs->take($limit)->map(function ($log) use ($prices) {
            $p = $prices->get($log->id_harga_kayu);
            $rejected = str_starts_with($log->aksi, 'Penolakan');

            return [
                'id' => $log->id,
                'spec' => $p
                    ? ($p->jenisKayu?->nama_kayu ?? '-') . " • {$p->panjang}m • Grade " . ($p->grade == 1 ? 'A' : 'B')
                    : 'Data kayu tidak ditemukan',
                'diam' => $p ? "{$p->diameter_terkecil} – {$p->diameter_terbesar}" : '-',
                'type' => $rejected ? 'tolak' : 'acc',
                'note' => $rejected ? trim(str($log->aksi)->after(':')) : null,
                'old' => $log->harga_lama === null ? null : (int) $log->harga_lama,
                'new' => $log->harga_baru === null ? null : (int) $log->harga_baru,
                'petugas' => $log->petugas,
                'date' => $log->created_at?->format('d-m-Y') ?? 'Tanpa tanggal',
                'time' => $log->created_at?->format('H:i') ?? '-',
            ];
        })->values()->all();

        return ['rows' => $rows, 'hasMore' => $logs->count() > $limit && $limit < 500];
    }

    /**
     * Membatalkan pengajuan milik user yang sedang login
     */
    public function cancelSubmission(): void
    {
        $count = HargaKayu::whereIn('status', ['pending', 'ditolak'])
            ->where('updated_by', Auth::user()->name)
            ->update([
                'harga_baru' => null,
                'status' => null,
                'approved_by' => null,
                'catatan_penolakan' => null,
            ]);

        if ($count === 0) {
            Notification::make()->title('Tidak ada pengajuan milik Anda')->warning()->send();
        } else {
            Notification::make()->title('Pengajuan berhasil dibatalkan')->success()->send();
        }

        $this->loadPrices();
        $this->notifyMatrixUpdated();
    }
}
