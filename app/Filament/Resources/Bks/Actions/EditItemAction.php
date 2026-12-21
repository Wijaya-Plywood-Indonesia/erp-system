<?php

namespace App\Filament\Resources\Bks\Actions;

use App\Models\BkbmTriplekItem;
use App\Models\PlatformJadiMutasiDetail;
use App\Models\PlatformMthMutasiDetail;
use App\Models\PlywoodMutasiDetail;
use App\Models\Ukuran;
use App\Models\VeneerMutasiDetail;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Tombol edit per baris barang BK dan BM.
 * - Super admin: semua field terbuka, termasuk setelah validasi (stok TIDAK dikoreksi otomatis).
 * - Lainnya: keterangan selama tidak terkunci, jumlah saat draft, nama & satuan untuk barang manual saat draft.
 */
class EditItemAction
{
    private const SUMBER = [
        'veneer' => VeneerMutasiDetail::class,
        'plywood' => PlywoodMutasiDetail::class,
        'platform_jadi' => PlatformJadiMutasiDetail::class,
        'platform_mth' => PlatformMthMutasiDetail::class,
        'triplek_jadi' => BkbmTriplekItem::class,
        'triplek_mth' => BkbmTriplekItem::class,
    ];

    private static function manual(Model $d): bool
    {
        return ! $d->ref_type
            && ! str_starts_with($d->nama_barang, config('bkbm.prefix_barang_umum'))
            && ! str_starts_with($d->nama_barang, TambahItemGroup::PREFIX_LOG_CORE);
    }

    private static function superAdmin(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    public static function make(): EditAction
    {
        return EditAction::make()
            ->iconButton()
            ->modalHeading('Edit Barang')
            ->visible(fn ($livewire) => ! $livewire->getOwnerRecord()->terkunci())
            ->schema(fn (Model $record, $livewire) => [
                TextInput::make('nama_barang')->label('Barang')->required()->maxLength(255)
                    ->disabled(! self::superAdmin() && (! self::manual($record) || $livewire->getOwnerRecord()->sudahDivalidasi())),
                TextInput::make('jumlah')->numeric()->required()
                    ->minValue($record->ref_type ? 1 : 0.0001)
                    ->integer((bool) $record->ref_type)
                    ->disabled(! self::superAdmin() && $livewire->getOwnerRecord()->sudahDivalidasi())
                    ->helperText($livewire->getOwnerRecord()->sudahDivalidasi()
                        ? 'Nota sudah divalidasi: mengubah jumlah tidak mengoreksi stok.' : null),
                TextInput::make('satuan')->maxLength(50)
                    ->disabled(! self::superAdmin() && (! self::manual($record) || $livewire->getOwnerRecord()->sudahDivalidasi())),
                Textarea::make('keterangan')->rows(3),
            ])
            // Field yang disabled tidak ikut di $data, jadi nilainya tidak berubah.
            ->using(fn (Model $record, array $data) => DB::transaction(function () use ($record, $data) {
                $record->update($data);

                // Stok veneer/plywood/platform/triplek dibaca dari baris sumber saat validasi, jadi harus ikut diubah.
                if (array_key_exists('jumlah', $data) && $record->ref_id && isset(self::SUMBER[$record->ref_type])) {
                    $sumber = self::SUMBER[$record->ref_type]::findOrFail($record->ref_id);
                    $u = Ukuran::findOrFail($sumber->id_ukuran);
                    $qty = (int) $data['jumlah'];
                    $sumber->update([
                        'qty' => $qty,
                        'm3' => ($u->panjang * $u->lebar * $u->tebal * $qty) / 10000000,
                    ]);
                }

                return $record;
            }));
    }
}
