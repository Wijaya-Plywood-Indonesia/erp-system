<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hasil_graji_triplek', function (Blueprint $table) {
            $table->unsignedBigInteger('id_masuk_graji_triplek')->nullable()->index();
        });

        // Sambungkan data lama: produksi & palet sama, dan isi + yang dipotong = isi modal
        foreach (DB::table('masuk_graji_triplek')->orderBy('id')->get() as $modal) {
            $kandidat = DB::table('hasil_graji_triplek')
                ->where('id_produksi_graji_triplek', $modal->id_produksi_graji_triplek)
                ->where('no_palet', $modal->no_palet ?? 0)
                ->whereNull('parent_id')
                ->whereNull('id_masuk_graji_triplek')
                ->orderBy('id')
                ->get()
                ->filter(fn ($h) => (int) $h->isi + (int) DB::table('hasil_graji_triplek')
                    ->where('parent_id', $h->id)->sum('jumlah_dipotong') === (int) $modal->isi);

            $hasil = $kandidat->firstWhere('id_barang_setengah_jadi_hp', $modal->id_barang_setengah_jadi_hp)
                ?? $kandidat->first();

            if ($hasil) {
                DB::table('hasil_graji_triplek')->where('id', $hasil->id)
                    ->update(['id_masuk_graji_triplek' => $modal->id]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('hasil_graji_triplek', function (Blueprint $table) {
            $table->dropColumn('id_masuk_graji_triplek');
        });
    }
};
