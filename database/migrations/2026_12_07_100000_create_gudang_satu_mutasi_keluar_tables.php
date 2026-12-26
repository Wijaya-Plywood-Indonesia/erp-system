<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gudang_satu_mutasi_keluars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_jenis_kayu')->constrained('jenis_kayus');
            $table->decimal('panjang', 10, 2);
            $table->decimal('lebar', 10, 2);
            $table->decimal('tebal', 10, 2);
            $table->string('kw_grade', 50)->nullable();
            $table->integer('jumlah_palet');
            $table->integer('stok_lembar');
            $table->decimal('stok_kubikasi', 15, 6)->default(0);
            $table->string('tujuan', 100);
            $table->foreignId('id_produksi_hp')->nullable()->constrained('produksi_hp')->nullOnDelete();
            $table->foreignId('dikeluarkan_by')->nullable()->constrained('users');
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });

        Schema::create('gudang_satu_mutasi_keluar_palets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_mutasi_keluar')
                ->constrained('gudang_satu_mutasi_keluars')
                ->cascadeOnDelete();
            $table->integer('nomor_palet');
            $table->integer('jumlah_lembar');
            $table->decimal('jumlah_dikembalikan', 10, 2)->default(0);
            $table->foreignId('diterima_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diterima_at')->nullable();
            $table->unsignedBigInteger('ditolak_by')->nullable();
            $table->text('alasan_tolak')->nullable();
            $table->timestamp('ditolak_at')->nullable();
            $table->timestamps();
        });

        Schema::table('bahan_hotpress', function (Blueprint $table) {
            $table->foreignId('id_mutasi_keluar_gudang_satu')
                ->nullable()
                ->after('id_mutasi_keluar_triplek')
                ->constrained('gudang_satu_mutasi_keluar_palets')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bahan_hotpress', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_mutasi_keluar_gudang_satu');
        });

        Schema::dropIfExists('gudang_satu_mutasi_keluar_palets');
        Schema::dropIfExists('gudang_satu_mutasi_keluars');
    }
};