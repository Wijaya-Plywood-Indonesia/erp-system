<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('po_pembelians', function (Blueprint $table) {
            $table->id();
            $table->string('kode_unit', 20)->default('WJY');
            $table->unsignedInteger('no_urut');
            $table->string('no_po')->unique();
            $table->date('tanggal');
            $table->unsignedBigInteger('akuntansi_supplier_id')->nullable()->index();
            $table->string('nama_supplier')->nullable();
            $table->string('jenis_po', 30)->nullable();
            $table->string('termin_pembayaran', 100)->nullable();
            $table->text('keterangan')->nullable();
            $table->decimal('total', 15, 2)->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['kode_unit', 'no_urut']);
        });

        Schema::create('po_pembelian_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('po_pembelian_id')->constrained('po_pembelians')->cascadeOnDelete();
            $table->unsignedInteger('no_item')->default(1);
            $table->string('kode_item', 50)->nullable();
            $table->string('nama_barang');
            $table->decimal('qty', 15, 2)->default(1);
            $table->string('satuan', 50)->default('PCS');
            $table->decimal('harga', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->string('ket_item')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('po_pembelian_items');
        Schema::dropIfExists('po_pembelians');
    }
};
