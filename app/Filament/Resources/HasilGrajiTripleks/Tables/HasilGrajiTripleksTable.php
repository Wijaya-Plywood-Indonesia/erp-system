<?php

namespace App\Filament\Resources\HasilGrajiTripleks\Tables;

use App\Models\BarangSetengahJadiHp;
use App\Models\HasilGrajiTriplek;
use App\Models\SerahTerimaHp;
use App\Models\SerahTerimaTriplekJadi;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class HasilGrajiTripleksTable
{
    /**
     * Ambil record serah-terima yang aktif untuk satu HasilGrajiTriplek,
     * apapun sumbernya (SerahTerimaHp untuk Sanding / Gudang Triplek Mentah,
     * SerahTerimaTriplekJadi untuk Gudang Triplek Jadi).
     *
     * Jika record pernah ditolak, dianggap TIDAK AKTIF (null) agar tombol serah muncul kembali.
     *
     * @return array{record: SerahTerimaHp|SerahTerimaTriplekJadi, tujuan: string}|null
     */
    protected static function resolveSerahTerima(HasilGrajiTriplek $record): ?array
    {
        $info = static::resolveSerahTerimaRaw($record);

        if (! $info) {
            return null;
        }

        // Jika ditolak, anggap belum serah (tombol Serah akan muncul lagi)
        if ($info['record'] instanceof SerahTerimaHp && $info['record']->isDitolak()) {
            return null;
        }

        return $info;
    }

    /**
     * Ambil record serah terima terbaru termasuk yang berstatus ditolak (untuk keperluan tampilan status/history).
     *
     * @return array{record: SerahTerimaHp|SerahTerimaTriplekJadi, tujuan: string}|null
     */
    protected static function resolveSerahTerimaRaw(HasilGrajiTriplek $record): ?array
    {
        if ($record->serahTerimaHp) {
            $tujuan = match ($record->serahTerimaHp->tujuan) {
                'gudang' => 'Gudang',
                'gudang_triplek_mth' => 'Gudang Triplek Mentah',
                'sanding' => 'Sanding',
                default => '-',
            };

            return [
                'record' => $record->serahTerimaHp,
                'tujuan' => $tujuan,
            ];
        }

        if ($record->serahTerimaTriplekJadi) {
            return [
                'record' => $record->serahTerimaTriplekJadi,
                'tujuan' => 'Gudang Triplek Jadi',
            ];
        }

        return null;
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query
                ->where('isi', '>', 0)
                ->with([
                    'barangSetengahJadiHp.jenisBarang',
                    'barangSetengahJadiHp.grade.kategoriBarang',
                    'barangSetengahJadiHp.ukuran',
                    'serahTerimaHp',
                    'serahTerimaTriplekJadi',
                ]))
            ->columns([

                TextColumn::make('no_palet')
                    ->label('No. Palet')
                    ->searchable()
                    ->badge()
                    ->color(function (HasilGrajiTriplek $record) {
                        $info = static::resolveSerahTerimaRaw($record);

                        if (! $info) {
                            return 'gray';
                        }

                        if ($info['record'] instanceof SerahTerimaHp && $info['record']->isDitolak()) {
                            return 'danger';
                        }

                        return $info['record']->diterima_oleh === '-' ? 'warning' : 'success';
                    })
                    ->description(function (HasilGrajiTriplek $record) {
                        $info = static::resolveSerahTerimaRaw($record);

                        if (! $info) {
                            return 'Belum Serah';
                        }

                        $tujuan = $info['tujuan'];

                        if ($info['record'] instanceof SerahTerimaHp && $info['record']->isDitolak()) {
                            $alasan = $info['record']->alasan_tolak ? ": {$info['record']->alasan_tolak}" : '';
                            return "Ditolak {$tujuan}{$alasan}";
                        }

                        return $info['record']->diterima_oleh === '-'
                            ? "Diserahkan ke {$tujuan} — Menunggu Diterima"
                            : "Diserahkan ke {$tujuan} — Sudah Diterima";
                    }),

                TextColumn::make('barangSetengahJadiHp.jenisBarang.nama_jenis_barang')
                    ->label('Jenis Barang')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('grade_display')
                    ->label('Grade')
                    ->getStateUsing(fn ($record) => ($record->barangSetengahJadiHp?->grade?->kategoriBarang?->nama_kategori ?? 'Tanpa Kategori')
                        .' | '.
                        ($record->barangSetengahJadiHp?->grade?->nama_grade ?? '-')
                    )
                    ->sortable(),

                TextColumn::make('barangSetengahJadiHp.ukuran.nama_ukuran')
                    ->label('Ukuran')
                    ->sortable(),

                TextColumn::make('isi')
                    ->label('Jumlah')
                    ->alignCenter(),

                /*
                 * STATUS SERAH — toggleable, default hidden
                 * Mencerminkan status gabungan dari serahTerimaHp (Sanding / Gudang Mth)
                 * ATAU serahTerimaTriplekJadi (Gudang Jadi), mana yang terisi.
                 */
                TextColumn::make('status_serah')
                    ->label('Status')
                    ->badge()
                    ->getStateUsing(function (HasilGrajiTriplek $record) {
                        $info = static::resolveSerahTerimaRaw($record);

                        if (! $info) {
                            return 'Belum Diserahkan';
                        }

                        $tujuan = $info['tujuan'];

                        if ($info['record'] instanceof SerahTerimaHp && $info['record']->isDitolak()) {
                            return "Ditolak {$tujuan}";
                        }

                        return $info['record']->diterima_oleh === '-'
                            ? "Menunggu Diterima {$tujuan}"
                            : "Sudah Diterima {$tujuan}";
                    })
                    ->color(fn ($state) => match (true) {
                        str_contains($state, 'Ditolak') => 'danger',
                        str_contains($state, 'Sudah Diterima') => 'success',
                        str_contains($state, 'Menunggu Diterima') => 'warning',
                        default => 'gray',
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                /*
                 * TUJUAN — toggleable, default hidden
                 */
                TextColumn::make('tujuan_serah')
                    ->label('Diserahkan Ke')
                    ->getStateUsing(fn (HasilGrajiTriplek $record) => static::resolveSerahTerimaRaw($record)['tujuan'] ?? '-')
                    ->toggleable(isToggledHiddenByDefault: true),

                /*
                 * DISERAHKAN OLEH — toggleable, default hidden
                 */
                TextColumn::make('diserahkan_oleh_display')
                    ->label('Diserahkan Oleh')
                    ->getStateUsing(fn (HasilGrajiTriplek $record) => static::resolveSerahTerimaRaw($record)['record']->diserahkan_oleh ?? '-')
                    ->toggleable(isToggledHiddenByDefault: true),

                /*
                 * DITERIMA OLEH — toggleable, default hidden
                 */
                TextColumn::make('diterima_oleh_display')
                    ->label('Diterima Oleh')
                    ->getStateUsing(function (HasilGrajiTriplek $record) {
                        $info = static::resolveSerahTerimaRaw($record);
                        if (! $info) {
                            return '-';
                        }
                        if ($info['record'] instanceof SerahTerimaHp && $info['record']->isDitolak()) {
                            return 'Ditolak: ' . ($info['record']->ditolak_oleh ?? '-');
                        }
                        return $info['record']->diterima_oleh ?? '-';
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                /*
                 * CREATED AT — toggleable, default hidden
                 */
                TextColumn::make('created_at')
                    ->label('Dibuat Pada')
                    ->dateTime('d M Y H:i')
                    ->toggleable(isToggledHiddenByDefault: true),

                /*
                 * UPDATED AT — toggleable, default hidden
                 */
                TextColumn::make('updated_at')
                    ->label('Diperbarui Pada')
                    ->dateTime('d M Y H:i')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])

            ->headerActions([
                //
            ])

            ->recordActions([
                Action::make('potong')
                    ->label('Potong')
                    ->icon('heroicon-o-scissors')
                    ->color('warning')
                    ->visible(fn (HasilGrajiTriplek $record, $livewire) => static::resolveSerahTerima($record) === null
                        && $record->parent_id === null
                        && $record->isi > 0
                        && $livewire->ownerRecord?->validasiTerakhir?->status !== 'divalidasi'
                    )
                    ->modalHeading('Potong Plywood')
                    ->modalDescription(fn (HasilGrajiTriplek $record) => sprintf(
                        'Modal: Palet %s | %s (%s) | Jumlah saat ini: %s',
                        $record->no_palet ?? '-',
                        $record->barangSetengahJadiHp?->ukuran?->nama_ukuran ?? '-',
                        $record->barangSetengahJadiHp?->grade?->nama_grade ?? '-',
                        $record->isi ?? 0
                    ))
                    ->form(fn (HasilGrajiTriplek $record) => [
                        TextInput::make('jumlah_dipotong')
                            ->label('Jumlah Asal yang Dipotong')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->maxValue($record->isi)
                            ->default($record->isi)
                            ->live()
                            ->afterStateUpdated(fn ($state, callable $set) => $set('isi', $state ? (int) $state * 2 : null))
                            ->helperText("Akan mengurangi jumlah pada record asal (saat ini: {$record->isi})."),

                        Select::make('id_barang_setengah_jadi_hp')
                            ->label('Jenis / Grade / Ukuran Hasil')
                            ->required()
                            ->searchable()
                            ->options(fn () => BarangSetengahJadiHp::with(['jenisBarang', 'grade', 'ukuran'])
                                ->get()
                                ->mapWithKeys(fn ($item) => [
                                    $item->id => sprintf(
                                        '%s | %s | %s',
                                        $item->jenisBarang?->nama_jenis_barang ?? '-',
                                        $item->grade?->nama_grade ?? '-',
                                        $item->ukuran?->nama_ukuran ?? '-'
                                    ),
                                ]))
                            ->default($record->id_barang_setengah_jadi_hp),

                        TextInput::make('no_palet')
                            ->label('No. Palet Hasil')
                            ->maxLength(255)
                            ->default($record->no_palet),

                        TextInput::make('isi')
                            ->label('Jumlah Hasil')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->default(((int) $record->isi) * 2),
                    ])
                    ->action(function (HasilGrajiTriplek $record, array $data): void {
                        DB::transaction(function () use ($record, $data): void {
                            $jumlahDipotong = (int) ($data['jumlah_dipotong'] ?? 0);
                            $sisaAsal = max(0, (int) $record->isi - $jumlahDipotong);

                            $record->update(['isi' => $sisaAsal]);

                            HasilGrajiTriplek::create([
                                'id_produksi_graji_triplek' => $record->id_produksi_graji_triplek,
                                'parent_id' => $record->id,
                                'jumlah_dipotong' => $jumlahDipotong,
                                'id_barang_setengah_jadi_hp' => $data['id_barang_setengah_jadi_hp'],
                                'no_palet' => $data['no_palet'] ?? null,
                                'isi' => (int) $data['isi'],
                            ]);
                        });

                        Notification::make()
                            ->title('Plywood berhasil dipotong')
                            ->success()
                            ->send();
                    }),

                Action::make('serah')
                    ->label('Serah')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->visible(fn (HasilGrajiTriplek $record) => static::resolveSerahTerima($record) === null)
                    ->requiresConfirmation()
                    ->modalHeading('Serahkan Hasil Graji Triplek')
                    ->modalDescription('Pastikan data berikut sudah sesuai sebelum diserahkan.')
                    ->modalContent(function (HasilGrajiTriplek $record) {
                        $jenis = $record->barangSetengahJadiHp?->jenisBarang?->nama_jenis_barang ?? '-';
                        $kategori = $record->barangSetengahJadiHp?->grade?->kategoriBarang?->nama_kategori ?? 'Tanpa Kategori';
                        $grade = $record->barangSetengahJadiHp?->grade?->nama_grade ?? '-';
                        $ukuran = $record->barangSetengahJadiHp?->ukuran?->nama_ukuran ?? '-';

                        return new HtmlString(<<<HTML
            <div class="space-y-2 text-sm">
                <div class="grid grid-cols-3 gap-1">
                    <span class="font-medium text-gray-500">No. Palet</span>
                    <span class="col-span-2">: {$record->no_palet}</span>

                    <span class="font-medium text-gray-500">Jenis Barang</span>
                    <span class="col-span-2">: {$jenis}</span>

                    <span class="font-medium text-gray-500">Grade</span>
                    <span class="col-span-2">: {$kategori} | {$grade}</span>

                    <span class="font-medium text-gray-500">Ukuran</span>
                    <span class="col-span-2">: {$ukuran}</span>

                    <span class="font-medium text-gray-500">Jumlah Lembar</span>
                    <span class="col-span-2">: {$record->isi}</span>
                </div>
            </div>
        HTML);
                    })
                    ->schema([
                        Radio::make('tujuan')
                            ->label('Diterima Di Mana')
                            ->options([
                                'sanding' => 'Sanding',
                                'gudang_triplek_mth' => 'Gudang Triplek Mentah',
                                'gudang_triplek_jadi' => 'Gudang Triplek Jadi',
                            ])
                            ->default('sanding')
                            ->required()
                            ->inline(false)
                            ->extraFieldWrapperAttributes(['class' => 'flex flex-col gap-2']),
                    ])
                    ->action(function (HasilGrajiTriplek $record, array $data) {
                        try {
                            DB::transaction(function () use ($record, $data) {
                                if ($data['tujuan'] === 'gudang_triplek_jadi') {
                                    // Jika sebelumnya ada SerahTerimaHp (misal bekas ditolak), hapus agar bersih
                                    if ($record->serahTerimaHp) {
                                        $record->serahTerimaHp->delete();
                                    }

                                    // Gudang Triplek Jadi: catat SerahTerimaTriplekJadi,
                                    // stok ditambah saat operator gudang menerima.
                                    SerahTerimaTriplekJadi::create([
                                        'id_hasil_graji_triplek' => $record->id,
                                        'diserahkan_oleh' => Auth::user()->name,
                                        'diterima_oleh' => '-',
                                        'status' => 'Serah Graji Triplek ke Gudang',
                                    ]);

                                    return;
                                }

                                // Jika sebelumnya ada SerahTerimaTriplekJadi, hapus agar bersih
                                if ($record->serahTerimaTriplekJadi) {
                                    $record->serahTerimaTriplekJadi->delete();
                                }

                                $isSanding = $data['tujuan'] === 'sanding';
                                $statusLabel = $isSanding ? 'Serah ke Sanding' : 'Serah Graji ke Gudang Triplek Mentah';

                                if ($record->serahTerimaHp) {
                                    // Update record yang ada (misal sebelumnya ditolak, reset status penolakan)
                                    $record->serahTerimaHp->update([
                                        'id_produksi_sanding' => null,
                                        'tujuan' => $data['tujuan'],
                                        'diserahkan_oleh' => Auth::user()->name,
                                        'diterima_oleh' => '-',
                                        'status' => $statusLabel,
                                        'ditolak_oleh' => null,
                                        'alasan_tolak' => null,
                                        'ditolak_at' => null,
                                        'diterima_gudang_at' => null,
                                        'diterima_gudang_oleh' => null,
                                        'created_at' => now(),
                                    ]);
                                } else {
                                    SerahTerimaHp::create([
                                        'id_hasil_graji_triplek' => $record->id,
                                        'id_produksi_sanding' => null,
                                        'tujuan' => $data['tujuan'],
                                        'diserahkan_oleh' => Auth::user()->name,
                                        'diterima_oleh' => '-',
                                        'status' => $statusLabel,
                                    ]);
                                }
                            });

                            $record->unsetRelation('serahTerimaHp');
                            $record->unsetRelation('serahTerimaTriplekJadi');
                            $record->refresh();

                            $tujuanLabel = match ($data['tujuan']) {
                                'sanding' => 'Sanding',
                                'gudang_triplek_jadi' => 'Gudang Triplek Jadi',
                                default => 'Gudang Triplek Mentah',
                            };

                            Notification::make()
                                ->title('Penyerahan Berhasil')
                                ->body("Palet telah diserahkan ke {$tujuanLabel}.")
                                ->success()
                                ->send();

                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Gagal')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Action::make('batalServah')
                    ->label('Batal Serahkan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(function (HasilGrajiTriplek $record) {
                        $info = static::resolveSerahTerima($record);

                        // Hanya bisa dibatalkan selagi belum diterima.
                        return $info !== null && $info['record']->diterima_oleh === '-';
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Batalkan Penyerahan?')
                    ->modalDescription('Palet akan kembali berstatus belum diserahkan.')
                    ->action(function (HasilGrajiTriplek $record) {
                        try {
                            $info = static::resolveSerahTerima($record);

                            if (! $info) {
                                return;
                            }

                            DB::transaction(function () use ($info) {
                                $info['record']->delete();
                            });

                            $record->unsetRelation('serahTerimaHp');
                            $record->unsetRelation('serahTerimaTriplekJadi');
                            $record->refresh();

                            Notification::make()
                                ->title('Penyerahan Dibatalkan')
                                ->body('Palet kembali berstatus belum diserahkan.')
                                ->success()
                                ->send();

                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Gagal')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                EditAction::make()
                    ->hidden(function ($livewire, HasilGrajiTriplek $record) {
                        $info = static::resolveSerahTerima($record);
                        $sudahDiterima = $info !== null && $info['record']->diterima_oleh !== '-';

                        return $sudahDiterima
                            || $livewire->ownerRecord?->validasiTerakhir?->status === 'divalidasi';
                    }),

                DeleteAction::make()
                    ->hidden(function ($livewire, HasilGrajiTriplek $record) {
                        return static::resolveSerahTerima($record) !== null
                            || $livewire->ownerRecord?->validasiTerakhir?->status === 'divalidasi';
                    }),
            ])

            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->hidden(fn ($livewire) => $livewire->ownerRecord?->validasiTerakhir?->status === 'divalidasi'
                        ),
                ]),
            ]);
    }
}
