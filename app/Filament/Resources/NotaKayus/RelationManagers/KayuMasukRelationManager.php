<?php

namespace App\Filament\Resources\NotaKayus\RelationManagers;

use App\Models\ComparisonRow;
use App\Models\JenisKayu;
use App\Models\Lahan;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class KayuMasukRelationManager extends RelationManager
{
    protected static string $relationship = 'kayuMasuk';

    /** Cache lookup per request, supaya tidak ada query per baris (N+1). */
    protected ?array $jenisKayuMap = null;
    protected ?array $lahanMap = null;

    public static function getTitle($ownerRecord, string $pageClass): string
    {
        return 'Perbandingan Detail & Turusan';
    }

    protected function jenisKayuMap(): array
    {
        return $this->jenisKayuMap ??= JenisKayu::pluck('nama_kayu', (new JenisKayu)->getKeyName())->all();
    }

    protected function lahanMap(): array
    {
        return $this->lahanMap ??= Lahan::pluck('kode_lahan', (new Lahan)->getKeyName())->all();
    }

    /**
     * Pengganti view kayu_compare_temp.
     * Filter id_kayu_masuk diterapkan langsung di tabel dasar, jadi agregat
     * hanya dihitung untuk satu kayu masuk (bukan seluruh data).
     */
    protected function perbandinganQuery(): Builder
    {
        $id = $this->ownerRecord->id_kayu_masuk;

        $detail = DB::table('detail_kayu_masuks')
            ->where('id_kayu_masuk', $id)
            ->selectRaw('id_kayu_masuk, id_jenis_kayu, id_lahan, diameter, panjang, grade,
                         SUM(jumlah_batang) AS detail_jumlah, 0 AS turusan_jumlah')
            ->groupBy('id_kayu_masuk', 'id_jenis_kayu', 'id_lahan', 'diameter', 'panjang', 'grade');

        $turusan = DB::table('detail_turusan_kayus')
            ->where('id_kayu_masuk', $id)
            ->selectRaw('id_kayu_masuk, jenis_kayu_id AS id_jenis_kayu, lahan_id AS id_lahan,
                         diameter, panjang, grade,
                         0 AS detail_jumlah, SUM(kuantitas) AS turusan_jumlah')
            ->groupBy('id_kayu_masuk', 'jenis_kayu_id', 'lahan_id', 'diameter', 'panjang', 'grade');

        $merged = DB::query()
            ->fromSub($detail->unionAll($turusan), 'x')
            ->selectRaw('ROW_NUMBER() OVER (ORDER BY id_jenis_kayu, id_lahan, diameter, panjang, grade) AS id,
                         id_kayu_masuk, id_jenis_kayu, id_lahan, diameter, panjang, grade,
                         SUM(detail_jumlah) AS detail_jumlah,
                         SUM(turusan_jumlah) AS turusan_jumlah,
                         SUM(detail_jumlah - turusan_jumlah) AS selisih')
            ->groupBy('id_kayu_masuk', 'id_jenis_kayu', 'id_lahan', 'diameter', 'panjang', 'grade');

        return ComparisonRow::query()->fromSub($merged, 'kayu_compare_temp');
    }

    // Dipertahankan agar jalan di versi Filament mana pun yang memakai hook ini.
    public function getTableQuery(): Builder
    {
        return $this->perbandinganQuery();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn() => $this->perbandinganQuery())
            ->paginated(false) // baris per kayu masuk hanya puluhan
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),

                TextColumn::make('jenis_kayu_label')
                    ->label('Jenis Kayu')
                    ->getStateUsing(fn($record) => $this->jenisKayuMap()[$record->id_jenis_kayu] ?? '-')
                    ->sortable(query: fn(Builder $query, string $direction) => $query->orderBy('id_jenis_kayu', $direction)),

                TextColumn::make('lahan_label')
                    ->label('Lahan')
                    ->getStateUsing(fn($record) => $this->lahanMap()[$record->id_lahan] ?? '-')
                    ->sortable(query: fn(Builder $query, string $direction) => $query->orderBy('id_lahan', $direction)),

                TextColumn::make('panjang'),

                TextColumn::make('grade')
                    ->label('Grade')
                    ->getStateUsing(fn($record) => match ((int) $record->grade) {
                        1 => 'A',
                        2 => 'B',
                        default => '-',
                    })
                    ->color(fn($state) => match ($state) {
                        'A' => 'success',
                        'B' => 'primary',
                        default => 'gray',
                    }),

                TextColumn::make('diameter')
                    ->suffix(' cm'),

                TextColumn::make('detail_jumlah')
                    ->label('Turusan 1')
                    ->suffix(' Btg'),

                TextColumn::make('turusan_jumlah')
                    ->label('Turusan 2')
                    ->suffix(' Btg'),

                TextColumn::make('selisih')
                    ->label('Selisih')
                    ->getStateUsing(fn($record) => (float) $record->selisih)
                    ->formatStateUsing(fn($state) => number_format((float) $state))
                    ->color(fn($state) => (float) $state < 0 ? 'danger' : ((float) $state > 0 ? 'success' : 'gray')),
            ])
            ->defaultSort('selisih');
    }
}