<?php

namespace App\Models;

use App\Events\ProductionUpdated;
use Illuminate\Database\Eloquent\Model;

class HasilGrajiTriplek extends Model
{
    protected $table = 'hasil_graji_triplek';

    protected $fillable = [
        'id_produksi_graji_triplek',
        'parent_id',
        'jumlah_dipotong',
        'id_barang_setengah_jadi_hp',
        'no_palet',
        'isi',
    ];

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function produksiGrajiTriplek()
    {
        return $this->belongsTo(ProduksiGrajitriplek::class, 'id_produksi_graji_triplek');
    }

    public function barangSetengahJadiHp()
    {
        return $this->belongsTo(BarangSetengahJadiHp::class, 'id_barang_setengah_jadi_hp');
    }

    protected static function booted()
    {
        // Menggunakan static::saved mencakup Created dan Updated
        static::saved(function ($model) {
            if ($model->id_produksi_graji_triplek) {
                ProductionUpdated::dispatch($model->id_produksi_graji_triplek, 'graji_triplek');
            }
        });

        static::deleted(function ($model) {
            if ($model->parent_id && $model->jumlah_dipotong > 0) {
                static::whereKey($model->parent_id)->increment('isi', (int) $model->jumlah_dipotong);
            }

            if ($model->id_produksi_graji_triplek) {
                ProductionUpdated::dispatch($model->id_produksi_graji_triplek, 'graji_triplek');
            }
        });
    }

    public function serahTerimaHp()
    {
        return $this->hasOne(SerahTerimaHp::class, 'id_hasil_graji_triplek');
    }

    public function serahTerimaTriplekJadi()
    {
        return $this->hasOne(SerahTerimaTriplekJadi::class, 'id_hasil_graji_triplek');
    }
}
