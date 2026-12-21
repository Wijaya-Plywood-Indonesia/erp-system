<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("
            ALTER TABLE detail_pegawai_hp
            MODIFY id_mesin BIGINT UNSIGNED NULL
        ");
    }

    public function down(): void
    {
        $hasNull = DB::table('detail_pegawai_hp')
            ->whereNull('id_mesin')
            ->exists();

        if ($hasNull) {
            throw new RuntimeException(
                'Rollback gagal: masih terdapat id_mesin NULL di detail_pegawai_hp. Isi data terlebih dahulu.'
            );
        }

        DB::statement("
            ALTER TABLE detail_pegawai_hp
            MODIFY id_mesin BIGINT UNSIGNED NOT NULL
        ");
    }
};
