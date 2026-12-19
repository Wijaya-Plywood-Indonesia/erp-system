<?php

namespace App\Models;

use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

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
            $stok = StokTriplekMth::with('jenisKayu')->find($model->id_stok_triplek_mth);

            if ($stok) {
                $barangId = self::cariBarangSetengahJadiDariStok($stok);

                if (! $barangId) {
                    Log::warning('autoCreateHasil: barang setengah jadi tidak ditemukan untuk stok MTH', [
                        'id_stok_triplek_mth' => $stok->id,
                        'jenis_kayu' => $stok->jenisKayu?->nama_kayu,
                        'ukuran' => $stok->panjang.'x'.$stok->lebar.'x'.$stok->tebal,
                        'kw_grade' => $stok->kw_grade,
                    ]);

                    Notification::make()
                        ->danger()
                        ->title('Hasil tidak dibuat otomatis')
                        ->body(sprintf(
                            'Barang setengah jadi untuk %s | %s | %sx%sx%s tidak ditemukan. Tambahkan dulu di master barang.',
                            $stok->jenisKayu?->nama_kayu ?? '-',
                            $stok->kw_grade ?? '-',
                            $stok->panjang + 0,
                            $stok->lebar + 0,
                            $stok->tebal + 0,
                        ))
                        ->persistent()
                        ->send();
                }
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

    /**
     * Cari barang setengah jadi (PLYWOOD) yang cocok dengan stok MTH:
     * ukuran + grade + JENIS KAYU. Jenis kayu wajib dicocokkan, kalau tidak
     * Meranti bisa terbaca sebagai Sengon (baris pertama dengan ukuran/grade sama).
     */
    protected static function cariBarangSetengahJadiDariStok(StokTriplekMth $stok): ?int
    {
        $namaKayu = strtolower(trim((string) $stok->jenisKayu?->nama_kayu));

        if ($namaKayu === '') {
            return null;
        }

        return BarangSetengahJadiHp::query()
            ->whereHas('grade.kategoriBarang', fn ($q) => $q->where('nama_kategori', 'PLYWOOD'))
            ->whereHas('ukuran', fn ($q) => $q
                ->where('panjang', $stok->panjang)
                ->where('lebar', $stok->lebar)
                ->where('tebal', $stok->tebal))
            ->whereHas('grade', fn ($q) => $q->where('nama_grade', $stok->kw_grade))
            ->whereHas('jenisBarang', fn ($q) => $q
                ->whereRaw('LOWER(TRIM(nama_jenis_barang)) = ?', [$namaKayu]))
            ->orderBy('id')
            ->value('id');
    }
}