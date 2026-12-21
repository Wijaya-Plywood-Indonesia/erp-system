<?php

namespace App\Filament\Resources\NotaKayus\Schemas;

use App\Models\DetailKayuMasuk;
use App\Models\DetailTurunKayu;
use App\Models\DetailTurusanKayu;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;

class NotaKayuInfolist
{
    /** Hasil ringkasan per kayu masuk, dihitung sekali per request. */
    protected static array $ringkasanCache = [];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([

                // ───────────── 1. Header ringkas: Seri / Supplier / Nopol ─────────────
                Section::make()
                    ->compact()
                    ->schema([
                        Grid::make(3)->schema([
                            TextEntry::make('kayu_seri')
                                ->label('Seri kayu')
                                ->inlineLabel()
                                ->weight(FontWeight::Bold)
                                ->getStateUsing(fn($record) => $record->kayuMasuk->seri ?? '-'),

                            TextEntry::make('supplier')
                                ->label('Supplier')
                                ->inlineLabel()
                                ->weight(FontWeight::Bold)
                                ->getStateUsing(fn($record) => $record->kayuMasuk->penggunaanSupplier->nama_supplier ?? '-'),

                            TextEntry::make('nopol')
                                ->label('Nomor polisi')
                                ->inlineLabel()
                                ->weight(FontWeight::Bold)
                                ->getStateUsing(fn($record) => $record->kayuMasuk->penggunaanKendaraanSupplier->nopol_kendaraan ?? '-'),
                        ]),

                        // Info lainnya: satu baris tipis, dibuka kalau perlu
                        Section::make('Info lainnya')
                            ->secondary()
                            ->compact()
                            ->collapsible()
                            ->collapsed()
                            ->schema([
                                Grid::make(3)->schema([
                                    TextEntry::make('no_telepon')
                                        ->label('Telepon supplier')
                                        ->inlineLabel()
                                        ->getStateUsing(fn($record) => $record->kayuMasuk->penggunaanSupplier->no_telepon ?? '-'),

                                    TextEntry::make('jenis_kendaraan')
                                        ->label('Jenis kendaraan')
                                        ->inlineLabel()
                                        ->getStateUsing(fn($record) => $record->kayuMasuk->penggunaanKendaraanSupplier->jenis_kendaraan ?? '-'),

                                    TextEntry::make('pemilik_kendaraan')
                                        ->label('Pemilik kendaraan')
                                        ->inlineLabel()
                                        ->getStateUsing(fn($record) => $record->kayuMasuk->penggunaanKendaraanSupplier->pemilik_kendaraan ?? '-'),

                                    TextEntry::make('penanggung_jawab')
                                        ->label('Penanggung jawab')
                                        ->inlineLabel(),

                                    TextEntry::make('penerima')
                                        ->label('Penerima')
                                        ->inlineLabel(),

                                    TextEntry::make('satpam')
                                        ->label('Satpam')
                                        ->inlineLabel(),
                                ]),
                            ]),
                    ]),

                // ───────────── 2. Verifikasi fisik ─────────────
                Section::make('Verifikasi fisik')
                    ->compact()
                    ->afterHeader([
                        TextEntry::make('status_verifikasi')
                            ->hiddenLabel()
                            ->badge()
                            ->state(fn($record) => self::ringkasan($record)['cocok'] ? 'Cocok' : 'Belum cocok')
                            ->color(fn($record) => self::ringkasan($record)['cocok'] ? 'success' : 'danger')
                            ->icon(fn($record) => self::ringkasan($record)['cocok']
                                ? 'heroicon-m-check-circle'
                                : 'heroicon-m-exclamation-triangle'),
                    ])
                    ->schema([
                        View::make('filament.nota-kayu.verifikasi-fisik')
                            ->viewData(fn($record) => ['cards' => self::ringkasan($record)['cards']]),
                    ]),
            ]);
    }

    /**
     * Ringkasan perbandingan, di-cache per kayu masuk supaya 3 query agregat
     * hanya jalan sekali walau dipanggil berkali-kali oleh badge dan kartu.
     */
    protected static function ringkasan($record): array
    {
        $key = $record->kayuMasuk?->id ?? 'tidak-ada';

        return static::$ringkasanCache[$key] ??= static::hitungRingkasan($record);
    }

    /**
     * Hitung perbandingan Turun Kayu vs Turusan 1 vs Turusan 2.
     */
    protected static function hitungRingkasan($record): array
    {
        $kayuMasuk = $record->kayuMasuk;

        if (!$kayuMasuk) {
            return [
                'cocok' => false,
                'cards' => [
                    ['label' => 'Turun Kayu', 'btg' => '0', 'kubikasi' => null, 'ok' => false, 'note' => 'Data Kayu Masuk tidak ditemukan'],
                ],
            ];
        }

        $t1 = DetailKayuMasuk::hitungTotalByKayuMasuk($kayuMasuk->id);   // Turusan 1
        $t2 = DetailTurusanKayu::hitungTotalByKayuMasuk($kayuMasuk->id); // Turusan 2
        $turun = (int) DetailTurunKayu::where('id_kayu_masuk', $kayuMasuk->id)->sum('jumlah_kayu');

        $selisihBtg = (int) $t2['total_batang'] - (int) $t1['total_batang'];
        $selisihKub = (float) $t2['total_kubikasi'] - (float) $t1['total_kubikasi'];

        $turunSamaT1 = $turun > 0 && $turun == (int) $t1['total_batang'];
        $t1SamaTurun = $turun == (int) $t1['total_batang'];
        $t2SamaT1 = $selisihBtg === 0 && abs($selisihKub) < 0.0001;

        $notaTurun = $turunSamaT1 ? 'Sama dengan Turusan 1' : 'Beda dengan Turusan 1';
        $notaT1 = $t1SamaTurun ? 'Sama dengan Turun Kayu' : 'Beda dengan Turun Kayu';

        if ($t2SamaT1) {
            $notaT2 = 'Sama dengan Turusan 1';
        } else {
            $arah = $selisihBtg < 0 || ($selisihBtg === 0 && $selisihKub < 0) ? 'Kurang' : 'Lebih';
            $notaT2 = sprintf(
                '%s %s btg · %s m³',
                $arah,
                number_format(abs($selisihBtg), 0, ',', '.'),
                number_format(abs($selisihKub), 4, ',', '.')
            );
        }

        return [
            'cocok' => $turunSamaT1 && $t2SamaT1,
            'cards' => [
                [
                    'label' => 'Turun Kayu',
                    'btg' => number_format($turun, 0, ',', '.'),
                    'kubikasi' => null,
                    'ok' => $turunSamaT1,
                    'note' => $notaTurun,
                ],
                [
                    'label' => 'Turusan 1 · Detail Kayu Masuk',
                    'btg' => number_format($t1['total_batang'], 0, ',', '.'),
                    'kubikasi' => number_format($t1['total_kubikasi'], 4, ',', '.'),
                    'ok' => $t1SamaTurun,
                    'note' => $notaT1,
                ],
                [
                    'label' => 'Turusan 2 · Detail Turusan',
                    'btg' => number_format($t2['total_batang'], 0, ',', '.'),
                    'kubikasi' => number_format($t2['total_kubikasi'], 4, ',', '.'),
                    'ok' => $t2SamaT1,
                    'note' => $notaT2,
                ],
            ],
        ];
    }
}