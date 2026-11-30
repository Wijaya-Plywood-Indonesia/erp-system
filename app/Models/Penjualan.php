<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Penjualan extends Model
{
    protected $table = 'penjualans';

    protected $fillable = [
        'tanggal',
        'no_nota',
        'custom_no_sj',
        'tujuan_nota',
        'alamat',
        'metode_pembayaran',
        'id_rekening_perusahaan',
        'sub_total',
        'pakai_ppn',
        'ppn_persen',
        'ppn_nominal',
        'no_invoice_resmi',
        'pkp_nama',
        'pkp_alamat',
        'pkp_npwp',
        'pembeli_bkp_nama',
        'pembeli_bkp_alamat',
        'pembeli_bkp_npwp',
        'ongkir',
        'total',
        'kendaraan',
        'plat_kendaraan',
        'nama_sopir',
        'status_sync_akuntansi',
        'sync_response',
        'dibuat_oleh',
        'divalidasi_oleh',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'pakai_ppn' => 'boolean',
        'id_rekening_perusahaan' => 'integer',
        'sub_total' => 'decimal:2',
        'ppn_persen' => 'decimal:2',
        'ppn_nominal' => 'decimal:2',
        'ongkir' => 'decimal:2',
        'total' => 'decimal:2',
        'dibuat_oleh' => 'integer',
        'divalidasi_oleh' => 'integer',
    ];

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'divalidasi_oleh');
    }

    public function detail(): HasMany
    {
        return $this->hasMany(DetailPenjualan::class, 'penjualan_id');
    }

    public function rekeningPerusahaan(): BelongsTo
    {
        return $this->belongsTo(RekeningPerusahaan::class, 'id_rekening_perusahaan');
    }

    public function returPenjualans(): HasMany
    {
        return $this->hasMany(ReturPenjualan::class, 'penjualan_id');
    }
}
