<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bk', function (Blueprint $table) {
            if (!Schema::hasColumn('bk', 'metode_pembayaran')) {
                $table->string('metode_pembayaran', 50)->nullable();
            }

            if (!Schema::hasColumn('bk', 'id_rekening_perusahaan')) {
                $table->foreignId('id_rekening_perusahaan')
                    ->nullable()
                    ->constrained('rekening_perusahaan')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('bk', function (Blueprint $table) {
            if (Schema::hasColumn('bk', 'id_rekening_perusahaan')) {
                $table->dropForeign(['id_rekening_perusahaan']);
                $table->dropColumn('id_rekening_perusahaan');
            }

            if (Schema::hasColumn('bk', 'metode_pembayaran')) {
                $table->dropColumn('metode_pembayaran');
            }
        });
    }
};
