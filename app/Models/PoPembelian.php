<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class PoPembelian extends Model
{
    protected $table = 'po_pembelians';

    protected $fillable = [
        'kode_unit',
        'no_urut',
        'no_po',
        'tanggal',
        'akuntansi_supplier_id',
        'nama_supplier',
        'alamat',
        'jenis_po',
        'termin_pembayaran',
        'keterangan',
        'total',
        'status',
        'status_keterangan',
        'status_bukti',
        'status_updated_at',
        'status_updated_by',
        'created_by',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'total' => 'decimal:2',
        'no_urut' => 'integer',
        'status_updated_at' => 'datetime',
    ];

    public const KODE_UNITS = [
        'WJY' => 'WJY (Wijaya)',
        'WHN' => 'WHN (Wahana)',
        'WPINDUS' => 'WPINDUS',
        'P.EDY' => 'P.EDY',
    ];

    public const JENIS_PO_OPTIONS = [
        'PPN' => 'PPN',
        'INC PPN' => 'INC PPN',
        'Non PPN' => 'Non PPN',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PoPembelianItem::class, 'po_pembelian_id')->orderBy('no_item');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Generate nomor urut berikutnya untuk kode_unit tertentu.
     */
    public static function nextNoUrut(string $kodeUnit): int
    {
        $max = static::where('kode_unit', $kodeUnit)->max('no_urut');

        return ($max ?? 0) + 1;
    }

    /**
     * Format nomor PO sesuai pola Excel: {KODE_UNIT}-PO{NO_URUT}/{DD}/{MM}/{YYYY}
     */
    public static function formatNoPo(string $kodeUnit, int $noUrut, Carbon|string $tanggal): string
    {
        $date = $tanggal instanceof Carbon ? $tanggal : Carbon::parse($tanggal);

        if ($kodeUnit === 'P.EDY') {
            return sprintf('ED PO-%d/%s', $noUrut, $date->format('d/m/Y'));
        }

        return sprintf('%s-PO%d/%s', $kodeUnit, $noUrut, $date->format('d/m/Y'));
    }

    public function recalculateTotal(): void
    {
        $this->total = $this->items()->sum('total');
        $this->saveQuietly();
    }
}
