<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index untuk mempercepat perbandingan Kayu Masuk (Detail vs Turusan vs Turun Kayu).
 *
 * Dipakai oleh:
 * - NotaKayuInfolist (hitungTotalByKayuMasuk, sum jumlah_kayu)
 * - KayuMasukRelationManager (query perbandingan per id_kayu_masuk)
 *
 * Aman dijalankan ulang: index yang sudah ada dilewati.
 */
return new class extends Migration {
    /**
     * [tabel => [nama_index => kolom[]]]
     */
    private function indexes(): array
    {
        return [
            'detail_kayu_masuks' => [
                'idx_dkm_compare' => [
                    'id_kayu_masuk',
                    'id_jenis_kayu',
                    'id_lahan',
                    'diameter',
                    'panjang',
                    'grade',
                ],
            ],
            'detail_turusan_kayus' => [
                'idx_dtk_compare' => [
                    'id_kayu_masuk',
                    'jenis_kayu_id',
                    'lahan_id',
                    'diameter',
                    'panjang',
                    'grade',
                ],
            ],
            'detail_turun_kayus' => [
                'idx_dturun_kayu_masuk' => ['id_kayu_masuk'],
            ],
        ];
    }

    public function up(): void
    {
        foreach ($this->indexes() as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $name => $columns) {
                if (Schema::hasIndex($table, $name)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $t) use ($columns, $name) {
                    $t->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes() as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach (array_keys($indexes) as $name) {
                if (!Schema::hasIndex($table, $name)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $t) use ($name) {
                    $t->dropIndex($name);
                });
            }
        }
    }
};