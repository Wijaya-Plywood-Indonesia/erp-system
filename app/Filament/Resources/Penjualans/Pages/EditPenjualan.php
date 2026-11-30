<?php

namespace App\Filament\Resources\Penjualans\Pages;

use App\Filament\Resources\Penjualans\PenjualanResource;
use App\Http\Controllers\PenjualanCetakController;
use App\Services\Akuntansi\CustomerSyncService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPenjualan extends EditRecord
{
    protected static string $resource = PenjualanResource::class;

    protected function afterSave(): void
    {
        $record = $this->record;

        // Hitung ulang sub_total, ppn_nominal, dan total setelah edit
        $controller = app(PenjualanCetakController::class);
        [, $grandTotal] = $controller->resolvePenjualanItems($record, 'kantor');
        $pakaiPpn = (bool) ($record->pakai_ppn ?? false);
        $ppnPersen = $pakaiPpn ? (float) ($record->ppn_persen ?: 11) : 0;
        $ppnNominal = round(($grandTotal * $ppnPersen) / 100);
        $ongkir = (float) ($record->ongkir ?? 0);
        $totalAkhir = $grandTotal + $ppnNominal + $ongkir;

        $record->update([
            'sub_total' => $grandTotal,
            'ppn_nominal' => $ppnNominal,
            'total' => $totalAkhir,
        ]);

        if (!empty($record->tujuan_nota)) {
            app(CustomerSyncService::class)->syncCustomer(
                $record->tujuan_nota,
                $record->alamat,
                $record->pembeli_bkp_npwp
            );
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
