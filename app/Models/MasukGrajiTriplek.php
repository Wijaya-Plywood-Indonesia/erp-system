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

    public function hasil()
    {
        return $this->hasMany(HasilGrajiTriplek::class, 'id_masuk_graji_triplek');
    }

    /** Modal dikunci kalau hasilnya sudah digunting atau diserahkan. */
    protected function pastikanBelumDipakai(): void
    {
        $terpakai = $this->hasil()->get()
            ->contains(fn ($h) => $h->children()->exists() || $h->sudahDiserahkan());

        if ($terpakai) {
            Notification::make()
                ->danger()
                ->title('Modal tidak bisa diubah atau dihapus')
                ->body('Hasilnya sudah digunting atau diserahkan. Batalkan itu dulu.')
                ->send();

            throw new \Filament\Support\Exceptions\Halt;
        }
    }

    protected static function booted(): void
    {
        $kolomHasil = ['isi', 'no_palet', 'id_barang_setengah_jadi_hp', 'id_stok_triplek_mth'];

        static::updating(function (MasukGrajiTriplek $model) use ($kolomHasil) {
            if ($model->isDirty($kolomHasil)) {
                $model->pastikanBelumDipakai();
            }
        });

        static::deleting(fn (MasukGrajiTriplek $model) => $model->pastikanBelumDipakai());

        static::created(function (MasukGrajiTriplek $model) {
            if ($model->id_stok_triplek_mth) {
                self::adjustStokTriplekMth($model->id_stok_triplek_mth, -(int) $model->isi);
            }

            self::autoCreateHasil($model);
        });

        static::updated(function (MasukGrajiTriplek $model) use ($kolomHasil) {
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

            if (! $model->wasChanged($kolomHasil)) {
                return;
            }

            $hasil = $model->hasil()->first();

            if (! $hasil) {
                self::autoCreateHasil($model);

                return;
            }

            $data = ['isi' => $model->isi, 'no_palet' => $model->no_palet ?? 0];

            if ($model->wasChanged(['id_barang_setengah_jadi_hp', 'id_stok_triplek_mth'])) {
                $barangId = $model->id_barang_setengah_jadi_hp
                    ?: ($model->stokTriplekMth()->first() ? self::cariBarangSetengahJadiDariStok($model->stokTriplekMth()->first()) : null);

                if ($barangId) {
                    $data['id_barang_setengah_jadi_hp'] = $barangId;
                }
            }

            $hasil->update($data);
        });

        static::deleted(function (MasukGrajiTriplek $model) {
            if ($model->id_stok_triplek_mth) {
                self::adjustStokTriplekMth($model->id_stok_triplek_mth, (int) $model->isi);
            }

            // Data lama yang belum tersambung dicocokkan seperti sebelumnya
            $hasil = HasilGrajiTriplek::where('id_masuk_graji_triplek', $model->id)->first()
                ?? HasilGrajiTriplek::query()
                    ->where('id_produksi_graji_triplek', $model->id_produksi_graji_triplek)
                    ->whereNull('id_masuk_graji_triplek')
                    ->whereNull('parent_id')
                    ->where('no_palet', $model->no_palet ?? 0)
                    ->where('isi', $model->isi)
                    ->whereDoesntHave('serahTerimaHp')
                    ->whereDoesntHave('serahTerimaTriplekJadi')
                    ->first();

            $hasil?->delete();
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
            'id_masuk_graji_triplek' => $model->id,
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