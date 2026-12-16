<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hasil_graji_triplek', function (Blueprint $table) {
            $table->foreignId('parent_id')
                ->nullable()
                ->after('id_produksi_graji_triplek')
                ->constrained('hasil_graji_triplek')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('hasil_graji_triplek', function (Blueprint $table) {
            $table->dropForeign(['parent_id']);
            $table->dropColumn('parent_id');
        });
    }
};
