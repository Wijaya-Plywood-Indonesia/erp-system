<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GudangSatuMutasiKeluarPalet extends Model
{
    protected $table = 'gudang_satu_mutasi_keluar_palets';

    protected $fillable = [
        'id_mutasi_keluar', 'nomor_palet', 'jumlah_lembar', 'jumlah_dikembalikan',
        'diterima_by', 'diterima_at', 'ditolak_by', 'alasan_tolak', 'ditolak_at',
    ];

    protected $casts = [
        'nomor_palet'   => 'integer',
        'jumlah_lembar' => 'integer',
        'diterima_at'   => 'datetime',
        'ditolak_at'    => 'datetime',
    ];

    public function mutasiKeluar()
    {
        return $this->belongsTo(GudangSatuMutasiKeluar::class, 'id_mutasi_keluar');
    }

    public function pemakaianHotpress()
    {
        return $this->hasMany(BahanHotpress::class, 'id_mutasi_keluar_gudang_satu');
    }

    public function getSisaAttribute(): float
    {
        $terpakai = $this->pemakaianHotpress()->sum('isi');

        return (float) $this->jumlah_lembar - (float) $terpakai - (float) ($this->jumlah_dikembalikan ?? 0);
    }
}