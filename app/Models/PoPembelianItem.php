<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PoPembelianItem extends Model
{
    protected $table = 'po_pembelian_items';

    protected $fillable = [
        'po_pembelian_id',
        'no_item',
        'kode_item',
        'nama_barang',
        'qty',
        'satuan',
        'harga',
        'total',
        'ket_item',
    ];

    protected $casts = [
        'no_item' => 'integer',
        'qty' => 'decimal:2',
        'harga' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (PoPembelianItem $item) {
            $item->total = (float) $item->qty * (float) $item->harga;
        });

        static::saved(function (PoPembelianItem $item) {
            $item->poPembelian?->recalculateTotal();
        });

        static::deleted(function (PoPembelianItem $item) {
            $item->poPembelian?->recalculateTotal();
        });
    }

    public function poPembelian(): BelongsTo
    {
        return $this->belongsTo(PoPembelian::class, 'po_pembelian_id');
    }
}
