<?php

namespace App\Filament\Resources\NotaKayus\RelationManagers;

use App\Models\ComparisonRow;
use App\Models\JenisKayu;
use App\Models\Lahan;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class KayuMasukRelationManager extends RelationManager
{
    protected static string $relationship = 'kayuMasuk';

    /** false = hanya baris selisih. true = semua baris (cocok di bawah). */
    public bool $tampilkanCocok = false;

    /** Cache lookup per request, supaya tidak ada query per baris (N+1). */
    protected ?array $jenisKayuMap = null;
    protected ?array $lahanMap = null;
    protected ?int $jumlahCocok = null;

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

    protected function gradeLabel($grade): string
    {
        return match ((int) $grade) {
            1 => 'A',
            2 => 'B',
            default => '-',
        };
    }

    protected function sudahCocok($record): bool
    {
        return (float) $record->selisih === 0.0;
    }

    protected function jumlahCocok(): int
    {
        return $this->jumlahCocok ??= $this->perbandinganQuery()->where('selisih', '=', 0)->count();
    }

    /**
     * Semua baris perbandingan (pengganti view kayu_compare_temp).
     * Filter id_kayu_masuk diterapkan di tabel dasar, jadi agregat hanya
     * dihitung untuk satu kayu masuk.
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

    protected function tabelQuery(): Builder
    {
        $query = $this->perbandinganQuery();

        return $this->tampilkanCocok
            ? $query
            : $query->where('selisih', '!=', 0);
    }

    // Dipertahankan agar jalan di versi Filament mana pun yang memakai hook ini.
    public function getTableQuery(): Builder
    {
        return $this->tabelQuery();
    }

    public function table(Table $table): Table
    {
        // Baris cocok dibuat abu-abu supaya baris selisih yang menonjol.
        $abuJikaCocok = fn($record) => $this->sudahCocok($record) ? 'gray' : null;

        return $table
            ->query(fn() => $this->tabelQuery())
            ->heading('Perbandingan Detail & Turusan')
            ->paginated(false)

            // Baris selisih di atas (terbesar dulu), baris cocok di bawah.
            ->defaultSort(fn(Builder $query): Builder => $query
                ->orderByRaw('selisih = 0')
                ->orderByRaw('ABS(selisih) DESC')
                ->orderBy('id'))

            // Tombol kecil di baris judul tabel, tanpa panel filter yang makan tempat.
            ->headerActions([
                Action::make('toggleCocok')
                    ->label(fn() => $this->tampilkanCocok
                        ? 'Sembunyikan baris cocok'
                        : 'Tampilkan ' . $this->jumlahCocok() . ' baris cocok')
                    ->icon(fn() => $this->tampilkanCocok ? 'heroicon-m-eye-slash' : 'heroicon-m-eye')
                    ->color('gray')
                    ->size('sm')
                    ->visible(fn() => $this->jumlahCocok() > 0)
                    ->action(fn() => $this->tampilkanCocok = !$this->tampilkanCocok),
            ])

            ->emptyStateHeading('Semua baris cocok')
            ->emptyStateDescription('Turusan 1 sama dengan Turusan 2. Klik tombol "Tampilkan ... baris cocok" di atas untuk melihat rinciannya.')
            ->emptyStateIcon('heroicon-o-check-circle')

            // Tint merah hanya untuk baris yang berselisih
            ->recordClasses(fn($record) => $this->sudahCocok($record)
                ? null
                : 'bg-danger-50 dark:bg-danger-400/10')

            ->columns([
                TextColumn::make('jenis_kayu_label')
                    ->label('Jenis kayu')
                    ->weight('medium')
                    ->color($abuJikaCocok)
                    ->getStateUsing(fn($record) => $this->jenisKayuMap()[$record->id_jenis_kayu] ?? '-'),

                TextColumn::make('lahan_label')
                    ->label('Lahan')
                    ->color($abuJikaCocok)
                    ->getStateUsing(fn($record) => $this->lahanMap()[$record->id_lahan] ?? '-'),

                TextColumn::make('panjang')
                    ->label('Panjang')
                    ->color($abuJikaCocok),

                TextColumn::make('grade')
                    ->label('Grade')
                    ->badge()
                    ->getStateUsing(fn($record) => $this->gradeLabel($record->grade))
                    ->color('gray'),

                TextColumn::make('diameter')
                    ->label('Diameter')
                    ->suffix(' cm')
                    ->color($abuJikaCocok),

                TextColumn::make('detail_jumlah')
                    ->label('Turusan 1 (btg)')
                    ->alignEnd()
                    ->color($abuJikaCocok)
                    ->formatStateUsing(fn($state) => number_format((float) $state, 0, ',', '.')),

                TextColumn::make('turusan_jumlah')
                    ->label('Turusan 2 (btg)')
                    ->alignEnd()
                    ->color($abuJikaCocok)
                    ->formatStateUsing(fn($state) => number_format((float) $state, 0, ',', '.')),

                TextColumn::make('selisih')
                    ->label('Selisih (T1 − T2)')
                    ->alignEnd()
                    ->getStateUsing(fn($record) => (float) $record->selisih)
                    ->weight(fn($state) => (float) $state === 0.0 ? 'normal' : 'bold')
                    ->formatStateUsing(function ($state) {
                        $n = (float) $state;

                        if ($n === 0.0) {
                            return '–';
                        }

                        $abs = number_format(abs($n), 0, ',', '.');

                        return $n > 0 ? "+{$abs}" : "−{$abs}";
                    })
                    ->color(fn($state) => match (true) {
                        (float) $state > 0 => 'danger',
                        (float) $state < 0 => 'primary',
                        default => 'gray',
                    }),
            ]);
    }
}