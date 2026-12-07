<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StokVeneerJadi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class VeneerStockApiController extends Controller
{
    protected function authorizeApiKey(Request $request): ?JsonResponse
    {
        $expectedKey = (string) env('VENEER_API_KEY', '');
        $providedKey = (string) $request->header('X-API-KEY', '');

        if ($expectedKey === '' || ! hash_equals($expectedKey, $providedKey)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: API key tidak valid.',
            ], 401);
        }

        return null;
    }

    public function index(Request $request): JsonResponse
    {
        if ($unauthorized = $this->authorizeApiKey($request)) {
            return $unauthorized;
        }

        $items = StokVeneerJadi::with('jenisKayu')
            ->where('stok_lembar', '>', 0)
            ->orderByDesc('id')
            ->get()
            ->map(function (StokVeneerJadi $item) {
                $jenisKayu = $item->jenisKayu?->nama_kayu ?? 'Kayu';
                $ukuran = sprintf('%sx%sx%s', $item->panjang, $item->lebar, $item->tebal);
                $grade = $item->kw_grade ?? '-';

                return [
                    'id' => $item->id,
                    'nama_barang' => "Veneer {$jenisKayu} {$ukuran} Grade {$grade}",
                    'jenis_kayu' => $jenisKayu,
                    'ukuran' => $ukuran,
                    'grade' => $grade,
                    'stok' => (float) $item->stok_lembar,
                    'satuan' => 'Lembar',
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }

    public function deduct(Request $request): JsonResponse
    {
        if ($unauthorized = $this->authorizeApiKey($request)) {
            return $unauthorized;
        }

        $validator = Validator::make($request->all(), [
            'veneer_id' => 'required|integer|exists:stok_veneer_jadis,id',
            'jumlah' => 'required|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $jumlah = (float) $request->input('jumlah');

        return DB::transaction(function () use ($request, $jumlah) {
            $stok = StokVeneerJadi::where('id', $request->input('veneer_id'))
                ->lockForUpdate()
                ->first();

            if (! $stok || (float) $stok->stok_lembar < $jumlah) {
                return response()->json([
                    'success' => false,
                    'message' => 'Stok veneer tidak mencukupi.',
                ], 422);
            }

            $stok->stok_lembar = (float) $stok->stok_lembar - $jumlah;
            $stok->save();

            return response()->json([
                'success' => true,
                'message' => 'Stok veneer berhasil dipotong.',
                'remaining_stock' => (float) $stok->stok_lembar,
            ]);
        });
    }
}
