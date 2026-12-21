<?php

namespace App\Models;

use App\Events\ProductionUpdated;
use Illuminate\Database\Eloquent\Model;

class HasilGrajiTriplek extends Model
{
    protected $table = 'hasil_graji_triplek';

    protected $fillable = [
        'id_produksi_graji_triplek',
        'id_masuk_graji_triplek',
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

    public function sudahDiserahkan(): bool
    {
        $hp = $this->serahTerimaHp()->first();

        return ($hp && ! $hp->isDitolak()) || $this->serahTerimaTriplekJadi()->exists();
    }

    /**
     * Lembar modal yang sudah terpakai, per barang asal.
     * Hasil potongan dihitung dari jumlah_dipotong (bukan isi yang sudah 2x lipat)
     * dan dikelompokkan ke barang hasil asalnya.
     */
    public static function modalTerpakai(int $produksiId, ?int $kecualiId = null): \Illuminate\Support\Collection
    {
        return static::with('parent')
            ->where('id_produksi_graji_triplek', $produksiId)
            ->when($kecualiId, fn ($q) => $q->where('id', '!=', $kecualiId))
            ->get()
            ->groupBy(fn ($h) => $h->parent?->id_barang_setengah_jadi_hp ?? $h->id_barang_setengah_jadi_hp)
            ->map(fn ($rows) => $rows->sum(fn ($h) => (int) ($h->parent_id ? $h->jumlah_dipotong : $h->isi)));
    }

    protected static function tolak(string $pesan): never
    {
        \Filament\Notifications\Notification::make()->danger()->title($pesan)->send();

        throw new \Filament\Support\Exceptions\Halt;
    }

    protected static function booted()
    {
        // Jumlah dipotong diubah: sisa di hasil asal ikut disesuaikan
        static::updating(function ($model) {
            if (! $model->parent_id || ! $model->isDirty('jumlah_dipotong')) {
                return;
            }

            $selisih = (int) $model->jumlah_dipotong - (int) $model->getOriginal('jumlah_dipotong');
            $asal = static::find($model->parent_id);

            if (! $asal || $selisih === 0) {
                return;
            }
            if ($asal->sudahDiserahkan()) {
                static::tolak('Hasil asal sudah diserahkan, batalkan penyerahannya dulu.');
            }
            if ($selisih > (int) $asal->isi) {
                static::tolak("Jumlah dipotong melebihi sisa hasil asal ({$asal->isi}).");
            }

            $asal->update(['isi' => (int) $asal->isi - $selisih]);
        });

        static::deleting(function ($model) {
            if ($model->children()->exists()) {
                static::tolak('Hapus dulu hasil potongannya.');
            }
            if ($model->parent_id && static::find($model->parent_id)?->sudahDiserahkan()) {
                static::tolak('Hasil asal sudah diserahkan, batalkan penyerahannya dulu.');
            }
        });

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
