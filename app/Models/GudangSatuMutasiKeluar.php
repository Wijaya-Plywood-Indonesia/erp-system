<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GudangSatuMutasiKeluar extends Model
{
    protected $table = 'gudang_satu_mutasi_keluars';

    protected $fillable = [
        'id_jenis_kayu', 'panjang', 'lebar', 'tebal', 'kw_grade',
        'jumlah_palet', 'stok_lembar', 'stok_kubikasi',
        'tujuan', 'id_produksi_hp', 'dikeluarkan_by', 'keterangan',
    ];

    protected $casts = [
        'panjang'       => 'float',
        'lebar'         => 'float',
        'tebal'         => 'float',
        'jumlah_palet'  => 'integer',
        'stok_lembar'   => 'integer',
        'stok_kubikasi' => 'float',
    ];

    public function jenisKayu(): BelongsTo
    {
        return $this->belongsTo(JenisKayu::class, 'id_jenis_kayu');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikeluarkan_by');
    }

    public function palets(): HasMany
    {
        return $this->hasMany(GudangSatuMutasiKeluarPalet::class, 'id_mutasi_keluar');
    }

    /** Sembunyikan mutasi yang SEMUA paletnya sudah ditolak Hotpress. */
    public function scopeTidakDitolak($query)
    {
        return $query->where(function ($q) {
            $q->whereDoesntHave('palets')
                ->orWhereHas('palets', fn ($p) => $p->whereNull('ditolak_by'));
        });
    }
}