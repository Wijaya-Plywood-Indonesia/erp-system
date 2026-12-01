<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('detail_penjualans', function (Blueprint $table) {
            // Harga DPP = harga sebelum PPN (nilai asli/patokan)
            // Harga di kolom "harga" boleh di-override user, harga_dpp adalah nilai bersih dari master
            $table->decimal('harga_dpp', 15, 4)->nullable()->after('harga');
        });
    }

    public function down(): void
    {
        Schema::table('detail_penjualans', function (Blueprint $table) {
            $table->dropColumn('harga_dpp');
        });
    }
};
