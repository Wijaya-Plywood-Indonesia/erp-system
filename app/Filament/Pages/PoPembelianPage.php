<?php

namespace App\Filament\Pages;

use App\Models\PoPembelian;
use App\Services\AkuntansiSupplierService;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\WithFileUploads;
use UnitEnum;

class PoPembelianPage extends Page
{
    use HasPageShield;
    use WithFileUploads;

    protected string $view = 'filament.pages.po-pembelian-page';

    protected static string|UnitEnum|null $navigationGroup = 'Pengajuan';

    protected static ?string $navigationLabel = 'PO Pembelian';

    protected static ?string $title = 'Purchase Order';

    protected static ?string $slug = 'po-pembelian';

    /** @var array<int, array<string, mixed>> */
    public array $suppliers = [];

    /** @var array<int, array<string, mixed>> */
    public array $pos = [];

    public $ttdFile = null;
    public $statusBuktiFile = null;
    public bool $hasTtd = false;

    public function mount(): void
    {
        $this->hasTtd = !empty(Auth::user()?->tanda_tangan);
        $this->loadPos();
    }

    public function simpanTtd(): void
    {
        $this->validate([
            'ttdFile' => 'required|image|max:2048',
        ]);

        $user = Auth::user();
        if (!$user) {
            return;
        }

        $path = $this->ttdFile->storeAs(
            'tanda-tangan',
            'ttd_' . $user->id . '_' . time() . '.' . $this->ttdFile->getClientOriginalExtension(),
            'public'
        );

        $user->forceFill(['tanda_tangan' => $path])->save();
        $this->hasTtd = true;
        $this->ttdFile = null;

        Notification::make()->title('Tanda tangan berhasil disimpan')->success()->send();
    }

    public function simpanTtdCanvas(string $dataUrl): void
    {
        $user = Auth::user();
        if (!$user || !str_starts_with($dataUrl, 'data:image/png;base64,')) {
            return;
        }

        $binary = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')));
        if ($binary === false) {
            return;
        }

        $path = 'tanda-tangan/ttd_' . $user->id . '_' . time() . '.png';
        \Illuminate\Support\Facades\Storage::disk('public')->put($path, $binary);

        $user->forceFill(['tanda_tangan' => $path])->save();
        $this->hasTtd = true;

        Notification::make()->title('Tanda tangan berhasil disimpan')->success()->send();
    }

    public function hapusTtd(): void
    {
        $user = Auth::user();
        if (!$user) {
            return;
        }

        if ($user->tanda_tangan) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($user->tanda_tangan);
        }

        $user->forceFill(['tanda_tangan' => null])->save();
        $this->hasTtd = false;

        Notification::make()->title('Tanda tangan dihapus')->success()->send();
    }

    public function loadSuppliers(AkuntansiSupplierService $supplierService): void
    {
        $this->suppliers = $supplierService->fetchSuppliers();
    }

    public function loadPos(): void
    {
        $this->pos = PoPembelian::with(['items', 'creator'])
            ->orderByDesc('no_urut')
            ->get()
            ->map(fn (PoPembelian $po) => [
                'id' => $po->id,
                'kode_unit' => $po->kode_unit,
                'no_urut' => $po->no_urut,
                'no_po' => $po->no_po,
                'tanggal' => $po->tanggal?->format('Y-m-d') ?? '',
                'akuntansi_supplier_id' => $po->akuntansi_supplier_id,
                'nama_supplier' => $po->nama_supplier ?: '-',
                'alamat' => $po->alamat ?: '',
                'jenis_po' => $po->jenis_po,
                'ppn' => $po->jenis_po === 'PPN',
                'termin_pembayaran' => $po->termin_pembayaran ?: '-',
                'keterangan' => $po->keterangan ?: '',
                'total' => (float) $po->total,
                'status' => $po->status,
                'status_keterangan' => $po->status_keterangan ?: '',
                'status_bukti_url' => $po->status_bukti ? asset('storage/' . $po->status_bukti) : null,
                'creator' => $po->creator?->name ?? '-',
                'nota_url' => route('po-pembelian.nota', $po),
                'items' => $po->items->map(fn ($it) => [
                    'nama_barang' => $it->nama_barang,
                    'qty' => (float) $it->qty,
                    'satuan' => $it->satuan,
                    'harga' => (float) $it->harga,
                    'total' => (float) $it->total,
                    'ket_item' => $it->ket_item ?: '',
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    public function simpanPo(array $payload): ?array
    {
        $id = $payload['id'] ?? null;
        $kodeUnit = (string) ($payload['kode_unit'] ?? 'WJY');
        $tanggal = (string) ($payload['tanggal'] ?? now()->toDateString());
        $ppn = (bool) ($payload['ppn'] ?? false);
        $items = $payload['items'] ?? [];

        if (empty($items)) {
            Notification::make()->title('Minimal 1 item barang')->danger()->send();
            return null;
        }

        $po = DB::transaction(function () use ($id, $kodeUnit, $tanggal, $ppn, $payload, $items) {
            if ($id) {
                $po = PoPembelian::findOrFail($id);
                if ($po->status !== null) {
                    throw new \RuntimeException('PO yang sudah diproses tidak dapat diubah.');
                }
                $po->update([
                    'tanggal' => $tanggal,
                    'no_po' => PoPembelian::formatNoPo($po->kode_unit, $po->no_urut, $tanggal),
                    'akuntansi_supplier_id' => $payload['akuntansi_supplier_id'] ?: null,
                    'nama_supplier' => $payload['nama_supplier'] ?: '-',
                    'alamat' => $payload['alamat'] ?: null,
                    'jenis_po' => $ppn ? 'PPN' : 'Non PPN',
                    'termin_pembayaran' => $payload['termin_pembayaran'] ?: null,
                    'keterangan' => $payload['keterangan'] ?: null,
                ]);
                $po->items()->delete();
            } else {
                $noUrut = PoPembelian::nextNoUrut($kodeUnit);
                $noPo = PoPembelian::formatNoPo($kodeUnit, $noUrut, $tanggal);
                $po = PoPembelian::create([
                    'kode_unit' => $kodeUnit,
                    'no_urut' => $noUrut,
                    'no_po' => $noPo,
                    'tanggal' => $tanggal,
                    'akuntansi_supplier_id' => $payload['akuntansi_supplier_id'] ?: null,
                    'nama_supplier' => $payload['nama_supplier'] ?: '-',
                    'alamat' => $payload['alamat'] ?: null,
                    'jenis_po' => $ppn ? 'PPN' : 'Non PPN',
                    'termin_pembayaran' => $payload['termin_pembayaran'] ?: null,
                    'keterangan' => $payload['keterangan'] ?: null,
                    'total' => 0,
                    'created_by' => Auth::id(),
                ]);
            }

            foreach ($items as $index => $item) {
                $po->items()->create([
                    'no_item' => $index + 1,
                    'nama_barang' => $item['nama_barang'],
                    'qty' => (float) $item['qty'],
                    'satuan' => $item['satuan'] ?: 'Pcs',
                    'harga' => (float) $item['harga'],
                    'ket_item' => $item['ket_item'] ?: null,
                ]);
            }

            $po->recalculateTotal();
            return $po;
        });

        $this->loadPos();
        Notification::make()->title($id ? 'PO berhasil diperbarui' : 'PO berhasil disimpan')->success()->send();

        return collect($this->pos)->firstWhere('id', $po->id);
    }

    public function tambahSupplier(array $payload, AkuntansiSupplierService $supplierService): array
    {
        $res = $supplierService->resolveOrCreate([
            'nama' => trim((string) ($payload['nama'] ?? '')),
            'telepon' => trim((string) ($payload['telepon'] ?? '')) ?: null,
            'alamat' => trim((string) ($payload['alamat'] ?? '')) ?: null,
        ]);

        if ($res) {
            $this->suppliers = $supplierService->fetchSuppliers();
            Notification::make()->title('Supplier berhasil disimpan ke Akuntansi')->success()->send();
        } else {
            Notification::make()->title('Gagal terhubung ke API Akuntansi')->danger()->send();
        }

        return $this->suppliers;
    }

    public function updateSupplier(int $id, array $payload, AkuntansiSupplierService $supplierService): array
    {
        $baseUrl = rtrim((string) config('services.akuntansi.url', ''), '/');
        $apiKey = (string) config('services.akuntansi.key', '');
        $verifySsl = (bool) config('services.akuntansi.verify_ssl', true);

        if ($baseUrl !== '' && $apiKey !== '') {
            try {
                $response = \Illuminate\Support\Facades\Http::withHeaders([
                    'X-API-KEY' => $apiKey,
                    'Accept' => 'application/json',
                ])
                    ->withOptions(['verify' => $verifySsl])
                    ->timeout(5)
                    ->put($baseUrl . '/api/supplier/' . $id, [
                        'nama' => trim((string) ($payload['nama'] ?? '')),
                        'telepon' => trim((string) ($payload['telepon'] ?? '')) ?: null,
                        'alamat' => trim((string) ($payload['alamat'] ?? '')) ?: null,
                    ]);

                if ($response->successful()) {
                    \Illuminate\Support\Facades\Cache::forget('akuntansi_suppliers_' . md5(''));
                    $this->suppliers = $supplierService->fetchSuppliers();
                    Notification::make()->title('Supplier di Akuntansi berhasil diperbarui')->success()->send();
                    return $this->suppliers;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Error update supplier Akuntansi: ' . $e->getMessage());
            }
        }

        Notification::make()->title('Gagal memperbarui supplier di Akuntansi')->danger()->send();
        return $this->suppliers;
    }

    public function hapusPo(int $id): void
    {
        $po = PoPembelian::find($id);
        if ($po && $po->status !== null) {
            Notification::make()->title('PO yang sudah diproses tidak dapat dihapus')->danger()->send();
            return;
        }
        $po?->delete();
        $this->loadPos();
        Notification::make()->title('PO berhasil dihapus')->success()->send();
    }

    public function simpanStatus(int $id, string $status, ?string $keterangan = null): ?array
    {
        if (!in_array($status, ['acc', 'tolak'], true)) {
            Notification::make()->title('Status tidak valid')->danger()->send();
            return null;
        }

        $po = PoPembelian::find($id);
        if (!$po) {
            return null;
        }

        if ($po->status !== null) {
            Notification::make()->title('Status PO sudah ditetapkan dan tidak dapat diubah')->danger()->send();
            return null;
        }

        $buktiPath = null;
        if ($this->statusBuktiFile) {
            $this->validate([
                'statusBuktiFile' => 'file|max:5120',
            ]);
            $buktiPath = $this->statusBuktiFile->store('po-bukti', 'public');
            $this->statusBuktiFile = null;
        }

        $po->update([
            'status' => $status,
            'status_keterangan' => trim((string) $keterangan) ?: null,
            'status_bukti' => $buktiPath,
            'status_updated_at' => now(),
            'status_updated_by' => Auth::id(),
        ]);

        $this->loadPos();
        Notification::make()->title('Status PO berhasil disimpan (' . strtoupper($status) . ')')->success()->send();

        return collect($this->pos)->firstWhere('id', $po->id);
    }
}
