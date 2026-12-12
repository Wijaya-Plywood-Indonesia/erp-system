<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MasukGrajiTriplek extends Model
{
    protected $table = 'masuk_graji_triplek';

    protected $fillable = [
        'id_produksi_graji_triplek',
        'id_serah_terima_hp',
        'id_stok_triplek_mth',
        'id_barang_setengah_jadi_hp',
        'no_palet',
        'isi',
    ];

    public function produksiGrajiTriplek()
    {
        return $this->belongsTo(ProduksiGrajitriplek::class, 'id_produksi_graji_triplek');
    }

    public function serahTerimaHp()
    {
        return $this->belongsTo(SerahTerimaHp::class, 'id_serah_terima_hp');
    }

    public function stokTriplekMth()
    {
        return $this->belongsTo(StokTriplekMth::class, 'id_stok_triplek_mth');
    }

    public function barangSetengahJadiHp()
    {
        return $this->belongsTo(BarangSetengahJadiHp::class, 'id_barang_setengah_jadi_hp');
    }

    protected static function booted(): void
    {
        static::created(function (MasukGrajiTriplek $model) {
            if ($model->id_stok_triplek_mth) {
                self::adjustStokTriplekMth($model->id_stok_triplek_mth, -(int) $model->isi);
            }

            self::autoCreateHasil($model);
        });

        static::updated(function (MasukGrajiTriplek $model) {
            $oldStokId = $model->getOriginal('id_stok_triplek_mth');
            $newStokId = $model->id_stok_triplek_mth;
            $oldIsi = (int) $model->getOriginal('isi');
            $newIsi = (int) $model->isi;

            if ($oldStokId && ($oldStokId !== $newStokId || $oldIsi !== $newIsi)) {
                self::adjustStokTriplekMth($oldStokId, $oldIsi);
            }
            if ($newStokId && ($oldStokId !== $newStokId || $oldIsi !== $newIsi)) {
                self::adjustStokTriplekMth($newStokId, -$newIsi);
            }
        });

        static::deleted(function (MasukGrajiTriplek $model) {
            if ($model->id_stok_triplek_mth) {
                self::adjustStokTriplekMth($model->id_stok_triplek_mth, (int) $model->isi);
            }

            HasilGrajiTriplek::query()
                ->where('id_produksi_graji_triplek', $model->id_produksi_graji_triplek)
                ->where('no_palet', $model->no_palet ?? 0)
                ->where('isi', $model->isi)
                ->whereDoesntHave('serahTerimaHp')
                ->whereDoesntHave('serahTerimaTriplekJadi')
                ->first()
                ?->delete();
        });
    }

    protected static function adjustStokTriplekMth(int $stokId, int $deltaLembar): void
    {
        $stok = StokTriplekMth::find($stokId);
        if (! $stok) {
            return;
        }

        $newLembar = max(0, (int) $stok->stok_lembar + $deltaLembar);
        $kubikasiPerLembar = ($stok->panjang * $stok->lebar * $stok->tebal) / 10000000;
        $stok->update([
            'stok_lembar' => $newLembar,
            'stok_kubikasi' => round($newLembar * $kubikasiPerLembar, 6),
        ]);
    }

    protected static function autoCreateHasil(MasukGrajiTriplek $model): void
    {
        $barangId = $model->id_barang_setengah_jadi_hp;

        if (! $barangId && $model->id_stok_triplek_mth) {
            $stok = StokTriplekMth::find($model->id_stok_triplek_mth);
            if ($stok) {
                $barangId = BarangSetengahJadiHp::query()
                    ->whereHas('grade.kategoriBarang', fn ($q) => $q->where('nama_kategori', 'PLYWOOD'))
                    ->whereHas('ukuran', fn ($q) => $q
                        ->where('panjang', $stok->panjang)
                        ->where('lebar', $stok->lebar)
                        ->where('tebal', $stok->tebal))
                    ->whereHas('grade', fn ($q) => $q->where('nama_grade', $stok->kw_grade))
                    ->value('id');
            }
        }

        if (! $barangId) {
            return;
        }

        HasilGrajiTriplek::create([
            'id_produksi_graji_triplek' => $model->id_produksi_graji_triplek,
            'id_barang_setengah_jadi_hp' => $barangId,
            'no_palet' => $model->no_palet ?? 0,
            'isi' => $model->isi,
        ]);
    }
}
