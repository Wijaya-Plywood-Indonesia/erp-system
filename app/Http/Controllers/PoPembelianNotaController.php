<?php

namespace App\Http\Controllers;

use App\Models\PoPembelian;
use Illuminate\View\View;

class PoPembelianNotaController extends Controller
{
    public function show(PoPembelian $poPembelian): View
    {
        $poPembelian->load('items');

        return view('po-pembelian.nota', [
            'po' => $poPembelian,
        ]);
    }
}
