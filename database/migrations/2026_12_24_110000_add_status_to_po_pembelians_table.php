<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('po_pembelians', function (Blueprint $table) {
            if (!Schema::hasColumn('po_pembelians', 'status')) {
                $table->string('status', 20)->nullable()->after('total');
                $table->text('status_keterangan')->nullable()->after('status');
                $table->string('status_bukti')->nullable()->after('status_keterangan');
                $table->timestamp('status_updated_at')->nullable()->after('status_bukti');
                $table->unsignedBigInteger('status_updated_by')->nullable()->after('status_updated_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('po_pembelians', function (Blueprint $table) {
            $table->dropColumn([
                'status',
                'status_keterangan',
                'status_bukti',
                'status_updated_at',
                'status_updated_by',
            ]);
        });
    }
};
