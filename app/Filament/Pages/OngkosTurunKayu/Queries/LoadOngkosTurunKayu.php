<?php

namespace App\Filament\Pages\OngkosTurunKayu\Queries;

use App\Models\TurunKayu;
use Illuminate\Database\Eloquent\Collection;

class LoadOngkosTurunKayu
{
    public static function fetch(string $start, string $end): Collection
    {
        return TurunKayu::query()
            ->with(['detailTurunKayu.kayuMasuk.penggunaanKendaraanSupplier', 'pegawaiTurunKayu'])
            ->whereDate('tanggal', '>=', $start)
            ->whereDate('tanggal', '<=', $end)
            ->get();
    }
}
