<?php

namespace App\Http\Controllers;

use App\Models\PoPembelian;
use App\Services\AkuntansiSupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PoPembelianController extends Controller
{
    public function index(AkuntansiSupplierService $supplierService): View
    {
        $pos = PoPembelian::with('items')
            ->orderByDesc('id')
            ->get();

        $suppliers = $supplierService->fetchSuppliers();

        $nextUrutByUnit = [];
        foreach (array_keys(PoPembelian::KODE_UNITS) as $unit) {
            $nextUrutByUnit[$unit] = PoPembelian::nextNoUrut($unit);
        }

        return view('po-pembelian.index', [
            'pos' => $pos,
            'suppliers' => $suppliers,
            'kodeUnits' => PoPembelian::KODE_UNITS,
            'jenisPoOptions' => PoPembelian::JENIS_PO_OPTIONS,
            'nextUrutByUnit' => $nextUrutByUnit,
        ]);
    }

    public function store(Request $request, AkuntansiSupplierService $supplierService): RedirectResponse
    {
        $validated = $request->validate([
            'kode_unit' => 'required|string|max:20',
            'no_urut' => 'required|integer|min:1',
            'no_po' => 'required|string|max:255|unique:po_pembelians,no_po',
            'tanggal' => 'required|date',
            'akuntansi_supplier_id' => 'nullable|integer',
            'nama_supplier' => 'nullable|string|max:255',
            'supplier_baru' => 'nullable|string|max:255',
            'jenis_po' => 'nullable|string|max:30',
            'termin_pembayaran' => 'nullable|string|max:100',
            'keterangan' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.kode_item' => 'nullable|string|max:50',
            'items.*.nama_barang' => 'required|string|max:255',
            'items.*.qty' => 'required|numeric|min:0.01',
            'items.*.satuan' => 'required|string|max:50',
            'items.*.harga' => 'required|numeric|min:0',
            'items.*.ket_item' => 'nullable|string|max:255',
        ]);

        $supplierId = $validated['akuntansi_supplier_id'] ?? null;
        $namaSupplier = $validated['nama_supplier'] ?? null;

        if (!empty($validated['supplier_baru'])) {
            $created = $supplierService->resolveOrCreate([
                'nama' => $validated['supplier_baru'],
            ]);
            if ($created && isset($created['id'])) {
                $supplierId = (int) $created['id'];
                $namaSupplier = $created['nama'] ?? $validated['supplier_baru'];
            } else {
                $namaSupplier = $validated['supplier_baru'];
            }
        }

        DB::transaction(function () use ($validated, $supplierId, $namaSupplier) {
            $po = PoPembelian::create([
                'kode_unit' => $validated['kode_unit'],
                'no_urut' => $validated['no_urut'],
                'no_po' => $validated['no_po'],
                'tanggal' => $validated['tanggal'],
                'akuntansi_supplier_id' => $supplierId,
                'nama_supplier' => $namaSupplier,
                'jenis_po' => $validated['jenis_po'] ?? 'PPN',
                'termin_pembayaran' => $validated['termin_pembayaran'] ?? null,
                'keterangan' => $validated['keterangan'] ?? null,
                'total' => 0,
                'created_by' => Auth::id(),
            ]);

            foreach ($validated['items'] as $index => $item) {
                $po->items()->create([
                    'no_item' => $index + 1,
                    'kode_item' => $item['kode_item'] ?? null,
                    'nama_barang' => $item['nama_barang'],
                    'qty' => $item['qty'],
                    'satuan' => $item['satuan'],
                    'harga' => $item['harga'],
                    'ket_item' => $item['ket_item'] ?? null,
                ]);
            }

            $po->recalculateTotal();
        });

        return redirect()->route('po-pembelian.index')->with('success', 'PO Pembelian berhasil disimpan.');
    }

    public function destroy(PoPembelian $poPembelian): RedirectResponse
    {
        $poPembelian->delete();

        return redirect()->route('po-pembelian.index')->with('success', 'PO Pembelian berhasil dihapus.');
    }

    public function nota(PoPembelian $poPembelian, AkuntansiSupplierService $supplierService): View
    {
        $poPembelian->load(['items', 'creator']);
        $supplier = $supplierService->findSupplierById($poPembelian->akuntansi_supplier_id);

        return view('po-pembelian.nota', [
            'po' => $poPembelian,
            'alamatSupplier' => $supplier['alamat'] ?? null,
        ]);
    }

    public function updateSupplier(Request $request, PoPembelian $poPembelian, AkuntansiSupplierService $supplierService)
    {
        $validated = $request->validate([
            'nama_supplier' => 'required|string|max:255',
            'alamat_supplier' => 'nullable|string|max:500',
        ]);

        $poPembelian->update([
            'nama_supplier' => $validated['nama_supplier'],
        ]);

        if ($poPembelian->akuntansi_supplier_id) {
            $supplierService->updateSupplier($poPembelian->akuntansi_supplier_id, [
                'nama' => $validated['nama_supplier'],
                'alamat' => $validated['alamat_supplier'] ?? '',
            ]);
        }

        return response()->json([
            'success' => true,
            'nama_supplier' => $validated['nama_supplier'],
            'alamat_supplier' => $validated['alamat_supplier'] ?? '',
        ]);
    }
}
