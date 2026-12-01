<?php

namespace App\Console\Commands;

use App\Models\DetailPenjualan;
use Illuminate\Console\Command;

class BackfillDetailPenjualanNamaBarang extends Command
{
    protected $signature = 'penjualan:backfill-nama-barang {--dry-run : Hanya tampilkan tanpa update}';

    protected $description = 'Isi nama_barang yang kosong di detail_penjualans berdasarkan relasi ukuran, jenis_kayu, dan kw_grade';

    public function handle(): int
    {
        $query = DetailPenjualan::with(['ukuran', 'jenisKayu', 'barangUmum'])
            ->whereNull('nama_barang')
            ->orWhere('nama_barang', '');

        $total = $query->count();
        $this->info("Ditemukan {$total} detail penjualan dengan nama_barang kosong.");

        if ($total === 0) {
            $this->info('Tidak ada yang perlu diupdate.');
            return self::SUCCESS;
        }

        $updated = 0;
        $skipped = 0;

        $query->chunkById(200, function ($details) use (&$updated, &$skipped) {
            foreach ($details as $detail) {
                $nama = $this->resolveNama($detail);

                if ($nama === null) {
                    $skipped++;
                    continue;
                }

                $this->line("  ID {$detail->id}: '{$nama}'");

                if (! $this->option('dry-run')) {
                    $detail->updateQuietly(['nama_barang' => $nama]);
                }

                $updated++;
            }
        });

        $mode = $this->option('dry-run') ? '[DRY RUN] ' : '';
        $this->info("{$mode}Selesai: {$updated} diupdate, {$skipped} dilewati (tidak ada relasi).");

        return self::SUCCESS;
    }

    private function resolveNama(DetailPenjualan $detail): ?string
    {
        // Barang Umum
        if ($detail->id_barang_umum && $detail->barangUmum) {
            return $detail->barangUmum->nama_barang;
        }

        // Plywood / Triplek berdasarkan ukuran + jenis kayu
        if ($detail->id_ukuran && $detail->ukuran && $detail->id_jenis_kayu && $detail->jenisKayu) {
            $parts = array_filter([
                'Plywood',
                $detail->ukuran->nama_ukuran,
                $detail->jenisKayu->nama_kayu,
                $detail->kw_grade ? 'KW ' . $detail->kw_grade : null,
            ]);
            return implode(' - ', $parts);
        }

        // Hanya ukuran
        if ($detail->id_ukuran && $detail->ukuran) {
            return 'Plywood - ' . $detail->ukuran->nama_ukuran;
        }

        // Hanya jenis kayu
        if ($detail->id_jenis_kayu && $detail->jenisKayu) {
            return $detail->jenisKayu->nama_kayu;
        }

        return null;
    }
}
