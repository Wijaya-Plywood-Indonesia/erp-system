<?php

namespace App\Filament\Resources\MasukGrajiTripleks\Schemas;

use App\Models\MasukGrajiTriplek;
use App\Models\SerahTerimaHp;
use App\Models\StokTriplekMth;
use App\Support\PaletSearch;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class MasukGrajiTriplekForm
{
    /**
     * Eager load sumber barang menuju Graji Triplek yang DIDUKUNG di form ini:
     * hasil Hotpress (triplekHasilHp) ATAU mutasi keluar dari Gudang Triplek
     * Mentah. Sengaja TIDAK termasuk `hasilSanding` (serah manual Sanding ->
     * Graji) — kalau nanti sumber itu mau diaktifkan di sini, tambahkan
     * relasinya ke sini DAN ke whereSumberValid() di bawah secara eksplisit.
     */
    protected const HASIL_RELATIONS = [
        'triplekHasilHp.barangSetengahJadi.ukuran',
        'triplekHasilHp.barangSetengahJadi.grade',
        'triplekHasilHp.barangSetengahJadi.jenisBarang',
        'triplekMthMutasiKeluar.jenisKayu',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Hidden::make('id_produksi_graji_triplek')
                    ->default(fn ($livewire) => $livewire->getOwnerRecord()?->id),

                Hidden::make('id_serah_terima_hp'),

                Hidden::make('id_stok_triplek_mth'),

                Hidden::make('id_barang_setengah_jadi_hp'),

                Select::make('sumber_palet')
                    ->label('Pilih Stok Gudang Triplek Mentah')
                    ->dehydrated(false)
                    ->searchable()
                    ->options(fn (?MasukGrajiTriplek $record) => collect(self::getPaletEntries($record))
                        ->mapWithKeys(fn ($item) => [$item['id'] => $item['label']])
                        ->all())
                    ->live()
                    ->required()
                    ->afterStateHydrated(function ($set, ?MasukGrajiTriplek $record) {
                        if ($record?->id_stok_triplek_mth) {
                            $set('sumber_palet', 'mth:'.$record->id_stok_triplek_mth);
                        } elseif ($record?->id_serah_terima_hp) {
                            $set('sumber_palet', 'st:'.$record->id_serah_terima_hp);
                        }
                    })
                    ->afterStateUpdated(function ($state, $set, ?MasukGrajiTriplek $record) {
                        if (! $state) {
                            $set('id_serah_terima_hp', null);
                            $set('id_stok_triplek_mth', null);
                            $set('id_barang_setengah_jadi_hp', null);
                            $set('no_palet', null);
                            $set('jenis_barang_label', null);
                            $set('ukuran_label', null);
                            $set('sisa_tersedia', null);
                            $set('isi', null);

                            return;
                        }

                        if (str_starts_with((string) $state, 'mth:')) {
                            $stokId = (int) substr((string) $state, 4);
                            $stok = StokTriplekMth::with('jenisKayu')->find($stokId);
                            $sisa = (float) ($stok?->stok_lembar ?? 0);
                            if ($record && $record->id_stok_triplek_mth === $stokId) {
                                $sisa += (float) $record->isi;
                            }

                            $set('id_serah_terima_hp', null);
                            $set('id_stok_triplek_mth', $stokId);
                            $set('id_barang_setengah_jadi_hp', null);
                            $set('no_palet', $stokId);
                            $set('jenis_barang_label', $stok?->jenisKayu?->nama_kayu ?? '-');
                            $set('ukuran_label', $stok
                                ? ($stok->panjang + 0).'x'.($stok->lebar + 0).'x'.($stok->tebal + 0)
                                : '-');
                            $set('sisa_tersedia', $sisa);
                            $set('isi', $sisa);

                            return;
                        }

                        $serahId = (int) (str_starts_with((string) $state, 'st:') ? substr((string) $state, 3) : $state);
                        $serahTerima = SerahTerimaHp::with(self::HASIL_RELATIONS)->find($serahId);

                        $set('id_serah_terima_hp', $serahId);
                        $set('id_stok_triplek_mth', null);

                        $sisa = $serahTerima?->sisa ?? 0;
                        if ($record && $record->id_serah_terima_hp === $serahId) {
                            $sisa += (float) $record->isi;
                        }

                        // Barang dari Gudang Triplek Mentah tidak punya barangSetengahJadi
                        // ataupun no_palet asli — label diambil dari mutasi keluar, dan
                        // no_palet di-generate ("TM-{id mutasi}") karena kolomnya NOT NULL.
                        if ($serahTerima?->id_triplek_mth_mutasi_keluar !== null) {
                            $m = $serahTerima?->triplekMthMutasiKeluar;

                            $set('id_barang_setengah_jadi_hp', null);
                            $set('no_palet', 'TM-'.$serahTerima->id_triplek_mth_mutasi_keluar);
                            $set('jenis_barang_label', $m?->jenisKayu?->nama_kayu ?? '-');
                            $set('ukuran_label', $m
                                ? ($m->panjang + 0).'x'.($m->lebar + 0).'x'.($m->tebal + 0)
                                : '-');
                            $set('sisa_tersedia', $sisa);
                            $set('isi', $sisa);

                            return;
                        }

                        // Sumber Hotpress (triplekHasilHp) — punya barangSetengahJadi & no_palet.
                        $hasil = $serahTerima?->triplekHasilHp;
                        $barang = $hasil?->barangSetengahJadi;

                        $set('id_barang_setengah_jadi_hp', $barang?->id);
                        $set('no_palet', $hasil?->no_palet);
                        $set('jenis_barang_label', $barang?->jenisBarang?->nama_jenis_barang ?? '-');
                        $set('ukuran_label', $barang?->ukuran?->nama_ukuran ?? '-');
                        $set('sisa_tersedia', $sisa);
                        $set('isi', $sisa);
                    }),

                TextInput::make('sisa_tersedia')
                    ->label('Sisa Tersedia')
                    ->disabled()
                    ->dehydrated(false)
                    ->afterStateHydrated(function ($set, ?MasukGrajiTriplek $record) {
                        if ($record?->stokTriplekMth) {
                            $set('sisa_tersedia', (float) $record->stokTriplekMth->stok_lembar + (float) $record->isi);

                            return;
                        }

                        if (! $record?->serahTerimaHp) {
                            return;
                        }

                        $set('sisa_tersedia', $record->serahTerimaHp->sisa + (float) $record->isi);
                    }),

                TextInput::make('isi')
                    ->label('Jumlah Masuk')
                    ->numeric()
                    ->required()
                    ->rules([
                        fn (Get $get, ?MasukGrajiTriplek $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                            $idStokMth = $get('id_stok_triplek_mth');
                            if ($idStokMth) {
                                $stok = StokTriplekMth::find($idStokMth);
                                if (! $stok) {
                                    return;
                                }
                                $sisa = (float) $stok->stok_lembar;
                                if ($record && $record->id_stok_triplek_mth === (int) $idStokMth) {
                                    $sisa += (float) $record->isi;
                                }
                                if ($value > $sisa) {
                                    $fail("Jumlah melebihi sisa stok gudang triplek mentah ({$sisa}).");
                                }

                                return;
                            }

                            $idSerahTerima = $get('id_serah_terima_hp');

                            if (! $idSerahTerima) {
                                return;
                            }

                            $serahTerima = SerahTerimaHp::find($idSerahTerima);

                            if (! $serahTerima) {
                                return;
                            }

                            $sisa = $serahTerima->sisa;

                            if ($record && $record->id_serah_terima_hp === (int) $idSerahTerima) {
                                $sisa += (float) $record->isi;
                            }

                            if ($value > $sisa) {
                                $fail("Jumlah melebihi sisa yang tersedia ({$sisa}).");
                            }
                        },
                    ]),

                TextInput::make('jenis_barang_label')
                    ->label('Jenis Barang')
                    ->disabled()
                    ->dehydrated(false)
                    ->afterStateHydrated(function ($set, ?MasukGrajiTriplek $record) {
                        if ($record?->stokTriplekMth) {
                            $set('jenis_barang_label', $record->stokTriplekMth->jenisKayu?->nama_kayu);

                            return;
                        }

                        $serah = $record?->serahTerimaHp;

                        if (! $serah) {
                            return;
                        }

                        if ($serah->id_triplek_mth_mutasi_keluar !== null) {
                            $set('jenis_barang_label', $serah->triplekMthMutasiKeluar?->jenisKayu?->nama_kayu);

                            return;
                        }

                        if (! $record?->barangSetengahJadiHp) {
                            return;
                        }

                        $set('jenis_barang_label', $record->barangSetengahJadiHp->jenisBarang?->nama_jenis_barang);
                    }),

                TextInput::make('ukuran_label')
                    ->label('Ukuran')
                    ->disabled()
                    ->dehydrated(false)
                    ->afterStateHydrated(function ($set, ?MasukGrajiTriplek $record) {
                        if ($record?->stokTriplekMth) {
                            $set('jenis_barang_label', $record->stokTriplekMth->jenisKayu?->nama_kayu);

                            return;
                        }

                        $serah = $record?->serahTerimaHp;

                        if (! $serah) {
                            return;
                        }

                        if ($serah->id_triplek_mth_mutasi_keluar !== null) {
                            $m = $serah->triplekMthMutasiKeluar;
                            $set('ukuran_label', $m
                                ? ($m->panjang + 0).'x'.($m->lebar + 0).'x'.($m->tebal + 0)
                                : null);

                            return;
                        }

                        if (! $record?->barangSetengahJadiHp) {
                            return;
                        }

                        $set('ukuran_label', $record->barangSetengahJadiHp->ukuran?->nama_ukuran);
                    }),

                TextInput::make('no_palet')
                    ->label('Nomor Palet (Sumber)')
                    ->disabled()
                    ->dehydrated(),
            ]);
    }

    /**
     * @param  ?MasukGrajiTriplek  $record  Record yang sedang diedit (null = create baru).
     * @param  int|null  $ownerRecordId  ID produksi Graji Triplek yang sedang dibuka.
     */
    protected static function getPaletEntries(?MasukGrajiTriplek $record, ?int $ownerRecordId = null): array
    {
        $currentStokId = $record?->id_stok_triplek_mth;
        $currentIsi = (float) ($record?->isi ?? 0);

        // Stok langsung dari Gudang Triplek Mentah tanpa serah terima (urutan & format seperti GudangTriplekMth)
        return StokTriplekMth::query()
            ->with('jenisKayu')
            ->where(fn ($q) => $q
                ->where('stok_lembar', '>', 0)
                ->when($currentStokId, fn ($qr) => $qr->orWhere('id', $currentStokId)))
            ->get()
            ->sortBy([
                ['id_jenis_kayu', 'asc'],
                ['tebal', 'asc'],
                ['panjang', 'asc'],
                ['lebar', 'asc'],
                ['kw_grade', 'asc'],
            ])
            ->map(function (StokTriplekMth $stok) use ($currentStokId, $currentIsi) {
                $sisa = (float) $stok->stok_lembar + ($stok->id === $currentStokId ? $currentIsi : 0);

                return [$stok, $sisa];
            })
            ->filter(fn ($pair) => $pair[1] > 0)
            ->map(function ($pair) {
                [$stok, $sisa] = $pair;
                $sisaLabel = rtrim(rtrim(number_format($sisa, 2, '.', ''), '0'), '.');
                $ukuranLabel = ($stok->panjang + 0).' x '.($stok->lebar + 0).' x '.($stok->tebal + 0);
                $jenis = strtoupper($stok->jenisKayu?->nama_kayu ?? '-');
                $gradeLabel = $stok->kw_grade ?? '-';

                $label = "{$jenis} | {$gradeLabel} | {$ukuranLabel} — Stok: {$sisaLabel} lbr";

                return [
                    'id' => 'mth:'.$stok->id,
                    'label' => $label,
                    'no' => (string) $stok->id,
                    'kategori' => 'plywood',
                    'jenis' => $jenis,
                    'grade' => $gradeLabel,
                    'ukuran' => $ukuranLabel,
                    'asal' => 'gudang triplek mentah',
                ];
            })
            ->values()
            ->all();
    }
}
