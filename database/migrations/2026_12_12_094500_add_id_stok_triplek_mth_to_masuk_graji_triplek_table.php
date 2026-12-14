<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('masuk_graji_triplek', function (Blueprint $table) {
            $table->foreignId('id_stok_triplek_mth')
                ->nullable()
                ->after('id_serah_terima_hp')
                ->constrained('stok_triplek_mth')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('masuk_graji_triplek', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_stok_triplek_mth');
        });
    }
};
