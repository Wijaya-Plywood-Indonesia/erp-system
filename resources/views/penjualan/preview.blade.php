<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Preview {{ $jenis === 'sales' ? 'Nota Sales' : 'Nota Kantor' }} - {{ $record->no_nota }}</title>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen text-gray-800 font-sans p-4 sm:p-6 lg:p-8">
    <div class="max-w-4xl mx-auto">
        <!-- Card Navigasi / Header -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mb-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-gray-100 pb-4 mb-5">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $jenis === 'sales' ? 'bg-amber-100 text-amber-800' : 'bg-blue-100 text-blue-800' }}">
                            {{ $jenis === 'sales' ? 'Nota Sales' : 'Nota Kantor' }}
                        </span>
                        <h1 class="text-xl font-bold text-gray-900">Preview & Pilihan Pembayaran</h1>
                    </div>
                    <p class="text-sm text-gray-500 mt-1">No. Nota: <span class="font-semibold text-gray-700">{{ $record->no_nota }}</span> &bull; Kepada: <span class="font-semibold text-gray-700">{{ $record->tujuan_nota }}</span></p>
                </div>
                <div>
                    <a href="javascript:history.back()" class="inline-flex items-center px-3 py-2 border border-gray-300 shadow-sm text-sm leading-4 font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50">
                        &larr; Kembali
                    </a>
                </div>
            </div>

            <!-- Form Metode Pembayaran -->
            <form id="paymentForm" action="{{ route('penjualan.save-payment', $record) }}" method="POST">
                @csrf
                <input type="hidden" name="jenis" value="{{ $jenis }}">

                <div class="grid grid-cols-1 md:grid-cols-4 gap-5 bg-gray-50 p-5 rounded-lg border border-gray-200">
                    <div>
                        <label for="metode_pembayaran" class="block text-sm font-semibold text-gray-700 mb-1">
                            Metode Pembayaran <span class="text-red-500">*</span>
                        </label>
                        <select id="metode_pembayaran" name="metode_pembayaran" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm py-2 px-3 border bg-white">
                            <option value="Tunai">Tunai</option>
                            <option value="Transfer">Transfer</option>
                            <option value="Cek / Giro">Cek / Giro</option>
                        </select>
                        <p class="text-xs text-gray-500 mt-1">Pilihan disimpan 1 tahun.</p>
                    </div>

                    <div id="rekeningWrapper" class="hidden">
                        <label for="id_rekening_perusahaan" class="block text-sm font-semibold text-gray-700 mb-1">
                            Pilih Rekening <span class="text-red-500">*</span>
                        </label>
                        <select id="id_rekening_perusahaan" name="id_rekening_perusahaan" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm py-2 px-3 border bg-white">
                            <option value="">-- Pilih Rekening --</option>
                            @foreach ($rekeningList as $rek)
                                <option value="{{ $rek->id }}"
                                    data-bank="{{ $rek->nama_bank }}"
                                    data-norek="{{ $rek->no_rekening }}"
                                    data-an="{{ $rek->atas_nama }}"
                                    {{ (string) $record->id_rekening_perusahaan === (string) $rek->id ? 'selected' : '' }}>
                                    {{ $rek->nama_bank }} - {{ $rek->no_rekening }} (a/n {{ $rek->atas_nama }})
                                </option>
                            @endforeach
                        </select>
                        <p class="text-xs text-gray-500 mt-1">Dicetak di nota.</p>
                    </div>

                    <div class="flex flex-col justify-between">
                        <label class="block text-sm font-semibold text-gray-700 mb-1">
                            PPN 12%
                        </label>
                        <div class="flex items-center mt-2">
                            <label class="inline-flex items-center cursor-pointer">
                                <input type="checkbox" id="pakai_ppn" name="pakai_ppn" value="1" {{ ($record->pakai_ppn ?? false) ? 'checked' : '' }} class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500 h-5 w-5">
                                <span class="ml-2 text-sm font-medium text-gray-800">Gunakan PPN (12%)</span>
                            </label>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">Cetak Invoice Resmi jika aktif.</p>
                    </div>

                    <div>
                        <label for="ongkir" class="block text-sm font-semibold text-gray-700 mb-1">
                            Biaya Ongkir (Rp)
                        </label>
                        <div class="flex items-center space-x-2">
                            <span class="text-sm font-semibold text-gray-500">Rp</span>
                            <input type="number" step="1" min="0" id="ongkir" name="ongkir" value="{{ (float) ($record->ongkir ?? 0) }}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm py-2 px-3 border bg-white" placeholder="0">
                        </div>
                        <p class="text-xs text-gray-500 mt-1">Biaya kirim/ekspedisi</p>
                    </div>
                </div>

                <!-- Bagian Pengusaha Kena Pajak & Pembeli BKP (Tampil jika PPN aktif) -->
                <div id="invoiceResmiFields" class="mt-4 p-4 bg-blue-50/50 rounded-lg border border-blue-200 {{ ($record->pakai_ppn ?? false) ? '' : 'hidden' }}">
                    <div class="text-sm font-bold text-blue-900 mb-3 flex items-center justify-between">
                        <span>Data Faktur / Invoice Resmi</span>
                        <span class="text-xs font-normal text-blue-700">*Auto-fill default perusahaan, dapat disesuaikan</span>
                    </div>

                    <div class="mb-3">
                        <label for="custom_no_sj" class="block text-xs font-semibold text-gray-700 mb-1">
                            Nomor Surat Jalan (Custom)
                        </label>
                        <input type="text" id="custom_no_sj" name="custom_no_sj" value="{{ $record->custom_no_sj ?? ('SJ-' . date('m') . str_pad((int) $record->no_nota, 2, '0', STR_PAD_LEFT)) }}" class="w-full md:w-1/2 text-xs rounded-md border-gray-300 shadow-sm py-1.5 px-3 bg-white border" placeholder="Contoh: SJ 9977 atau 0017">
                        <p class="text-xs text-gray-500 mt-1">Dapat diubah sebelum mencetak Surat Jalan PPN (tidak mengubah No. Nota di tabel utama).</p>
                    </div>

                    <div class="mb-3">
                        <label for="no_invoice_resmi" class="block text-xs font-semibold text-gray-700 mb-1">Nomor Invoice Resmi</label>
                        <input type="text" id="no_invoice_resmi" name="no_invoice_resmi" value="{{ $record->no_invoice_resmi ?? ('INV/WP/' . ($record->tanggal ? $record->tanggal->format('m/Y') : date('m/Y')) . '/' . $record->no_nota) }}" class="w-full text-xs rounded-md border-gray-300 shadow-sm py-1.5 px-3 bg-white border">
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- PKP -->
                        <div class="bg-white p-3 rounded border border-gray-200">
                            <div class="font-bold text-xs uppercase text-gray-700 mb-2 border-b pb-1">Pengusaha Kena Pajak (Penjual)</div>
                            <div class="space-y-2">
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600">Nama PKP</label>
                                    <input type="text" name="pkp_nama" value="{{ $record->pkp_nama ?: 'EDDY ANGKAWIJAYA' }}" class="w-full text-xs rounded border-gray-300 py-1 px-2 border">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600">Alamat PKP</label>
                                    <textarea name="pkp_alamat" rows="2" class="w-full text-xs rounded border-gray-300 py-1 px-2 border">{{ $record->pkp_alamat ?: 'Jl.Dr. Cipto GG.Kalianyar Rt.005/Rw.001, Bedali Lawang Kab Malang Jawa Timur' }}</textarea>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600">N.P.W.P</label>
                                    <input type="text" name="pkp_npwp" value="{{ $record->pkp_npwp ?: '06.059.324.1-657.000' }}" class="w-full text-xs rounded border-gray-300 py-1 px-2 border">
                                </div>
                            </div>
                        </div>

                        <!-- Pembeli BKP -->
                        <div class="bg-white p-3 rounded border border-gray-200">
                            <div class="font-bold text-xs uppercase text-gray-700 mb-2 border-b pb-1">Pembeli BKP / Penerima JKP</div>
                            <div class="space-y-2">
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600">Nama Pembeli BKP</label>
                                    <input type="text" name="pembeli_bkp_nama" value="{{ $record->pembeli_bkp_nama ?: ($record->tujuan_nota ?: '') }}" class="w-full text-xs rounded border-gray-300 py-1 px-2 border">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600">Alamat Pembeli BKP</label>
                                    <textarea name="pembeli_bkp_alamat" rows="2" class="w-full text-xs rounded border-gray-300 py-1 px-2 border">{{ $record->pembeli_bkp_alamat ?: ($record->alamat ?: '') }}</textarea>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600">N.P.W.P Pembeli</label>
                                    <input type="text" name="pembeli_bkp_npwp" value="{{ $record->pembeli_bkp_npwp ?: '' }}" placeholder="00.000.000.0-000.000" class="w-full text-xs rounded border-gray-300 py-1 px-2 border">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap items-center justify-end gap-3">
                    <button type="submit" name="cetak_action" value="save" class="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-semibold rounded-lg shadow-sm text-white bg-amber-600 hover:bg-amber-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-amber-500 transition">
                        Simpan
                    </button>
                    <button type="submit" id="btnInvoiceResmi" name="cetak_action" value="invoice_resmi" class="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-semibold rounded-lg shadow-sm text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition {{ ($record->pakai_ppn ?? false) ? '' : 'hidden' }}">
                        Cetak Invoice Resmi
                    </button>
                    <button type="submit" id="btnNotaKantor" name="cetak_action" value="nota_kantor" class="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-semibold rounded-lg shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition {{ ($record->pakai_ppn ?? false) ? 'hidden' : '' }}">
                        Cetak Nota Kantor
                    </button>
                    <button type="submit" id="btnNotaSales" name="cetak_action" value="nota_sales" class="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-semibold rounded-lg shadow-sm text-white bg-violet-600 hover:bg-violet-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-violet-500 transition {{ ($record->pakai_ppn ?? false) ? 'hidden' : '' }}">
                        Cetak Nota Sales
                    </button>
                    <button type="submit" name="cetak_action" value="sj" class="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-semibold rounded-lg shadow-sm text-white bg-emerald-600 hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-500 transition">
                        Cetak SJ
                    </button>
                    <button type="submit" name="cetak_action" value="semua" class="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-semibold rounded-lg shadow-sm text-white bg-slate-800 hover:bg-slate-900 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-slate-500 transition">
                        Cetak Semua (SJ & Nota)
                    </button>
                </div>
            </form>
        </div>

        <!-- Ringkasan Item Nota yang akan dicetak -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex justify-between items-center mb-4 pb-2 border-b border-gray-100">
                <h2 class="text-lg font-bold text-gray-900">Daftar Barang (Item Nota)</h2>
            </div>
            
            <div id="reset-success-alert" class="mb-4 bg-green-50 text-green-700 p-3 rounded-md text-sm border border-green-200 {{ session('success') ? '' : 'hidden' }}">
                {{ session('success') }}
            </div>

            <form action="{{ route('penjualan.update-items', $record) }}" method="POST">
                @csrf
                <input type="hidden" name="jenis" value="{{ $jenis }}">
                <div class="overflow-x-auto">
                    @php
                        $hasM3 = collect($items)->contains(fn($item) => $item->m3 !== null);
                    @endphp
                    <table class="w-full text-left border-collapse text-sm">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 font-semibold text-xs uppercase tracking-wider">
                                <th class="py-3 px-3 w-12 text-center">No</th>
                                <th class="py-3 px-3">Nama Barang</th>
                                <th class="py-3 px-3 text-center w-20">Satuan</th>
                                <th class="py-3 px-3 text-right w-20">Qty</th>
                                @if($hasM3)
                                <th class="py-3 px-3 text-right w-28 whitespace-nowrap">m3</th>
                                @endif
                                <th class="py-3 px-3 text-center w-24">Hitung</th>
                                <th class="py-3 px-3 text-right w-32">Harga</th>
                                @if($jenis === 'sales')
                                <th class="py-3 px-3 text-right w-24">Pot/pcs</th>
                                <th class="py-3 px-3 text-right w-24">Total Pot</th>
                                @endif
                                <th class="py-3 px-3 text-right w-36">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($items as $index => $item)
                                <tr class="hover:bg-gray-50"
                                    data-detail-id="{{ $item->id_detail ?? '' }}"
                                    data-qty="{{ $item->qty }}"
                                    data-m3="{{ $item->m3 ?? 'null' }}"
                                    data-hitkbk="{{ $item->hit_kbk ?? 'b' }}">
                                    <td class="py-2.5 px-3 text-center text-gray-500">{{ $index + 1 }}</td>
                                    <td class="py-2.5 px-3 font-medium text-gray-900">
                                        @if(isset($item->id_detail) && $item->id_detail)
                                            <input type="text" name="items[{{ $item->id_detail }}][nama_barang]" value="{{ $item->nama_barang }}" class="w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-2 py-1">
                                        @else
                                            {{ $item->nama_barang }}
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 text-center text-gray-600">{{ $item->satuan }}</td>
                                    <td class="py-2.5 px-3 text-right text-gray-900">{{ number_format($item->qty) }}</td>
                                    @if($hasM3)
                                    <td class="py-2.5 px-3 text-right text-gray-900 whitespace-nowrap">{{ $item->m3 !== null ? number_format($item->m3, 4, ',', '.') : '-' }}</td>
                                    @endif
                                    <td class="py-2.5 px-3 text-center">
                                        @if(isset($item->id_detail) && $item->id_detail)
                                            <select name="items[{{ $item->id_detail }}][hit_kbk]" class="text-xs border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-1 px-1 bg-white">
                                                <option value="b" {{ ($item->hit_kbk ?? 'b') === 'b' ? 'selected' : '' }}>Qty (b)</option>
                                                <option value="m" {{ ($item->hit_kbk ?? 'b') === 'm' ? 'selected' : '' }}>m³ (m)</option>
                                            </select>
                                        @else
                                            <span class="text-xs px-2 py-0.5 rounded bg-gray-100 text-gray-700 font-semibold uppercase">{{ $item->hit_kbk ?? 'b' }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 text-right text-gray-900">
                                        @if(isset($item->id_detail) && $item->id_detail)
                                            <input type="text" name="items[{{ $item->id_detail }}][harga]" value="{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->harga) }}" class="inp-harga w-full text-right border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-2 py-1">
                                        @else
                                            {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->harga) }}
                                        @endif
                                    </td>
                                    @if($jenis === 'sales')
                                    <td class="py-2.5 px-3 text-right text-gray-500">
                                        @if(isset($item->id_detail) && $item->id_detail)
                                            <input type="text" name="items[{{ $item->id_detail }}][potongan]" value="{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->potongan ?? 0) }}" class="inp-potongan w-full text-right border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-2 py-1">
                                        @else
                                            {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->potongan ?? 0) }}
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 text-right text-gray-500">
                                        {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->total_pot ?? 0) }}
                                    </td>
                                    @endif
                                    <td class="py-2.5 px-3 text-right font-semibold text-gray-900">
                                        @if(isset($item->id_detail) && $item->id_detail)
                                            <input type="text" name="items[{{ $item->id_detail }}][subtotal]" value="{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->subtotal) }}" class="inp-subtotal w-full text-right border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm px-2 py-1 font-semibold" title="Subtotal dapat diedit langsung jika ada pembulatan desimal khusus">
                                        @else
                                            {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->subtotal) }}
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    @php
                                        $colCount = $jenis === 'sales' ? ($hasM3 ? 10 : 9) : ($hasM3 ? 8 : 7);
                                    @endphp
                                    <td colspan="{{ $colCount }}" class="py-6 text-center text-gray-400">
                                        Tidak ada item barang pada nota ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            @php
                                $footColCount = $jenis === 'sales' ? ($hasM3 ? 9 : 8) : ($hasM3 ? 7 : 6);
                                $pakaiPpnVal = $record->pakai_ppn ?? true;
                                $ppnPersenVal = $pakaiPpnVal ? (float) ($record->ppn_persen ?: 11) : 0;
                                $ppnNominalVal = round(($grandTotal * $ppnPersenVal) / 100);
                                $ongkirVal = (float) ($record->ongkir ?? 0);
                                $totalWithPpn = $grandTotal + $ppnNominalVal + $ongkirVal;
                            @endphp
                            <tr class="bg-gray-50 font-bold text-gray-700 border-t-2 border-gray-200">
                                <td colspan="{{ $footColCount }}" class="py-2.5 px-3 text-right uppercase text-xs">Subtotal:</td>
                                <td class="py-2.5 px-3 text-right text-gray-900"><span id="footer-grand-total">{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($grandTotal) }}</span></td>
                            </tr>
                            @if($ppnPersenVal > 0)
                            <tr class="bg-gray-50 font-semibold text-gray-600 border-t border-gray-200">
                                <td colspan="{{ $footColCount }}" class="py-2 px-3 text-right text-xs">PPN (12%):</td>
                                <td class="py-2 px-3 text-right text-emerald-700"><span id="footer-ppn">+ {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($ppnNominalVal) }}</span></td>
                            </tr>
                            @endif
                            @if($ongkirVal > 0)
                            <tr class="bg-gray-50 font-semibold text-gray-600 border-t border-gray-200">
                                <td colspan="{{ $footColCount }}" class="py-2 px-3 text-right text-xs">Ongkir:</td>
                                <td class="py-2 px-3 text-right text-blue-700">+ {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($ongkirVal) }}</td>
                            </tr>
                            @endif
                            @if($ppnPersenVal > 0 || $ongkirVal > 0)
                            <tr class="bg-indigo-50 font-extrabold text-gray-900 border-t-2 border-indigo-200">
                                <td colspan="{{ $footColCount }}" class="py-3 px-3 text-right uppercase text-sm text-indigo-900">Total Akhir:</td>
                                <td class="py-3 px-3 text-right text-indigo-700 text-base"><span id="footer-total">{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($totalWithPpn) }}</span></td>
                            </tr>
                            @else
                            <tr class="bg-gray-50 font-bold text-gray-900 border-t-2 border-gray-200">
                                <td colspan="{{ $footColCount }}" class="py-3 px-3 text-right uppercase">Total:</td>
                                <td class="py-3 px-3 text-right text-indigo-700 text-base"><span id="footer-total">{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($grandTotal) }}</span></td>
                            </tr>
                            @endif
                        </tfoot>
                    </table>
                </div>
                
                <div class="mt-4 flex justify-end space-x-3">
                    <button type="button" onclick="resetItemsDefault(this)" class="bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 font-medium py-2 px-4 rounded-md shadow-sm text-sm transition duration-150 ease-in-out">
                        Reset ke Default
                    </button>
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-medium py-2 px-4 rounded-md shadow-sm text-sm transition duration-150 ease-in-out">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
            
            <form id="resetForm" action="{{ route('penjualan.reset-items', $record) }}" method="POST" class="hidden">
                @csrf
            </form>
        </div>

        <div id="previewNonPpn" class="{{ ($record->pakai_ppn ?? false) ? 'hidden' : '' }}">
        <!-- Preview Barang: Nota Kantor -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mt-6">
            <div class="flex justify-between items-center mb-3 pb-2 border-b border-gray-100">
                <h2 class="text-base font-bold text-gray-900">Preview Barang - Nota Kantor</h2>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-800">Nota Kantor</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 font-semibold text-xs uppercase tracking-wider">
                            <th class="py-2.5 px-3 w-12 text-center">No</th>
                            <th class="py-2.5 px-3">Nama Barang</th>
                            <th class="py-2.5 px-3 text-center w-24">Satuan</th>
                            <th class="py-2.5 px-3 text-right w-20">Qty</th>
                            <th class="py-2.5 px-3 text-right w-32">Harga</th>
                            <th class="py-2.5 px-3 text-right w-36">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($itemsKantor ?? [] as $index => $item)
                            <tr class="hover:bg-gray-50">
                                <td class="py-2 px-3 text-center text-gray-500">{{ $index + 1 }}</td>
                                <td class="py-2 px-3 font-medium text-gray-900">{{ $item->nama_barang }}</td>
                                <td class="py-2 px-3 text-center text-gray-600">{{ $item->satuan }}</td>
                                <td class="py-2 px-3 text-right text-gray-900">{{ number_format($item->qty) }}</td>
                                <td class="py-2 px-3 text-right text-gray-900">{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->harga) }}</td>
                                <td class="py-2 px-3 text-right font-semibold text-gray-900">{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->subtotal) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-4 text-center text-gray-400">Tidak ada item.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Preview Barang: Nota Sales -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mt-6">
            <div class="flex justify-between items-center mb-3 pb-2 border-b border-gray-100">
                <h2 class="text-base font-bold text-gray-900">Preview Barang - Nota Sales</h2>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Nota Sales</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 font-semibold text-xs uppercase tracking-wider">
                            <th class="py-2.5 px-3 w-12 text-center">No</th>
                            <th class="py-2.5 px-3">Nama Barang</th>
                            <th class="py-2.5 px-3 text-center w-24">Satuan</th>
                            <th class="py-2.5 px-3 text-right w-20">Qty</th>
                            <th class="py-2.5 px-3 text-right w-32">Harga</th>
                            <th class="py-2.5 px-3 text-right w-24">Pot/pcs</th>
                            <th class="py-2.5 px-3 text-right w-36">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($itemsSales ?? [] as $index => $item)
                            <tr class="hover:bg-gray-50">
                                <td class="py-2 px-3 text-center text-gray-500">{{ $index + 1 }}</td>
                                <td class="py-2 px-3 font-medium text-gray-900">{{ $item->nama_barang }}</td>
                                <td class="py-2 px-3 text-center text-gray-600">{{ $item->satuan }}</td>
                                <td class="py-2 px-3 text-right text-gray-900">{{ number_format($item->qty) }}</td>
                                <td class="py-2 px-3 text-right text-gray-900">{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->harga) }}</td>
                                <td class="py-2 px-3 text-right text-gray-500">{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->potongan ?? 0) }}</td>
                                <td class="py-2 px-3 text-right font-semibold text-gray-900">{{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->subtotal) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-4 text-center text-gray-400">Tidak ada item.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        </div>

        <!-- Preview Barang: Item Invoice (Tampil jika PPN aktif) -->
        @php
            $invHargaJual = (float) $grandTotal;
            $invDppNilaiLain = round(($invHargaJual * 11) / 12, 2);
            $invPpnNominal = round(($invDppNilaiLain * 12) / 100, 2);
            $invOngkir = (float) ($record->ongkir ?? 0);
            $invTotal = round($invHargaJual + $invPpnNominal + $invOngkir);
        @endphp
        <div id="previewInvoice" class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mt-6 {{ ($record->pakai_ppn ?? false) ? '' : 'hidden' }}">
            <div class="flex justify-between items-center mb-3 pb-2 border-b border-gray-100">
                <h2 class="text-base font-bold text-gray-900">Preview Item Invoice</h2>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-800">Invoice Resmi</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 font-semibold text-xs uppercase tracking-wider">
                            <th class="py-2.5 px-3 w-16 text-center">No urut</th>
                            <th class="py-2.5 px-3">Nama Barang Kena Pajak</th>
                            <th class="py-2.5 px-3 text-right w-24">Banyak<br><span class="text-[10px] font-normal">(LB)</span></th>
                            <th class="py-2.5 px-3 text-right w-32">Harga Satuan</th>
                            <th class="py-2.5 px-3 text-right w-36">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($itemsKantor ?? [] as $index => $item)
                            <tr class="hover:bg-gray-50">
                                <td class="py-2 px-3 text-center text-gray-500">{{ $index + 1 }}</td>
                                <td class="py-2 px-3 font-medium text-gray-900">{{ $item->nama_barang }}</td>
                                <td class="py-2 px-3 text-right text-gray-900">{{ number_format($item->qty) }}</td>
                                <td class="py-2 px-3 text-right text-gray-900">Rp {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->harga) }}</td>
                                <td class="py-2 px-3 text-right font-semibold text-gray-900">Rp. {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($item->subtotal) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-4 text-center text-gray-400">Tidak ada item.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="border-t-2 border-gray-200 text-sm">
                        <tr class="bg-gray-50 font-semibold text-gray-700">
                            <td colspan="4" class="py-2 px-3 text-right">Harga</td>
                            <td class="py-2 px-3 text-right text-gray-900">Rp. {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($invHargaJual) }}</td>
                        </tr>
                        <tr class="bg-gray-50 text-gray-600 border-t border-gray-200">
                            <td colspan="4" class="py-2 px-3 text-right">DPP Nilai Lain</td>
                            <td class="py-2 px-3 text-right">Rp. {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($invDppNilaiLain) }}</td>
                        </tr>
                        <tr class="bg-gray-50 text-gray-600 border-t border-gray-200">
                            <td colspan="4" class="py-2 px-3 text-right">PPN 12%</td>
                            <td class="py-2 px-3 text-right">Rp. {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($invPpnNominal) }}</td>
                        </tr>
                        <tr class="bg-blue-50 font-bold text-gray-900 border-t-2 border-blue-200">
                            <td colspan="4" class="py-2.5 px-3 text-right">Total</td>
                            <td class="py-2.5 px-3 text-right text-blue-700">Rp. {{ \App\Http\Controllers\PenjualanCetakController::formatRupiah($invTotal) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- Script kalkulasi realtime client-side -->
    <script>
    (function () {
        // ── Konfigurasi dari server ──────────────────────────────────────────
        const PAKAI_PPN   = {{ ($record->pakai_ppn ?? false) ? 'true' : 'false' }};
        const PPN_PERSEN  = {{ (float) ($record->ppn_persen ?: 11) }};

        // ── Helpers ──────────────────────────────────────────────────────────

        /**
         * Parse angka dari input user.
         * Simpan nilai mentah (raw) di dataset.rawValue saat focus,
         * sehingga saat blur kita pakai nilai itu — bukan string berformat.
         *
         * Format yang didukung:
         *   "1.234.567"       → 1234567   (ribuan pakai titik, tanpa desimal)
         *   "1.234.567,89"    → 1234567.89
         *   "117117,1234"     → 117117.1234
         *   "117117.1234"     → 117117.1234  (titik desimal, tanpa ribuan)
         *   "117.117"         → 117117  (titik ribuan — 3 digit setelah titik terakhir)
         */
        function parseRp(str) {
            if (str === null || str === undefined || str === '') return 0;
            str = String(str).trim().replace(/\s/g, '');
            if (str === '') return 0;

            const hasComma = str.includes(',');

            if (hasComma) {
                // Format ID: titik = ribuan, koma = desimal
                // "1.234.567,89" → "1234567.89"
                str = str.replace(/\./g, '').replace(',', '.');
            } else {
                // Tidak ada koma. Cek apakah titik adalah pemisah ribuan.
                const dotIdx   = str.lastIndexOf('.');
                if (dotIdx !== -1) {
                    const afterDot = str.substring(dotIdx + 1);
                    // Jika setelah titik terakhir tepat 3 digit → semua titik adalah ribuan
                    if (afterDot.length === 3 && /^\d+$/.test(afterDot)) {
                        str = str.replace(/\./g, '');   // hapus semua titik ribuan
                    }
                    // selain itu: titik terakhir dianggap desimal (tidak diubah)
                }
            }

            return parseFloat(str.replace(/[^\d.\-]/g, '')) || 0;
        }

        /** Format integer rupiah: 1234567 → "1.234.567" */
        function fmtRp(val) {
            return Math.round(val).toLocaleString('id-ID');
        }

        /** Format rupiah dengan desimal koma-koma (maks 2 desimal): 117117.12 → "117.117,12" */
        function fmtRpDecimal(val) {
            if (val === 0) return '0';
            const rounded = Math.round(val * 100) / 100;
            const intPart = Math.trunc(rounded);
            const dec     = Math.round((Math.abs(rounded) - Math.abs(intPart)) * 100);
            const decStr  = dec > 0 ? String(dec).padStart(2, '0').replace(/0+$/, '') : '';
            const intFmt  = intPart.toLocaleString('id-ID');
            return decStr ? intFmt + ',' + decStr : intFmt;
        }

        // ── Kalkulasi kor ────────────────────────────────────────────────────
        function hitungSubtotalDariHarga(dpp, multiplier, potongan, qty) {
            if (PAKAI_PPN) {
                const factors = [...new Set([1 + PPN_PERSEN / 100, 1.11, 1.12])];
                for (const f of factors) {
                    if (f <= 1) continue;
                    const inc = dpp * f;
                    const roundInc = Math.round(inc);
                    if (Math.abs(inc - roundInc) < 0.05) {
                        return Math.max(0, (multiplier * roundInc) / f - potongan * qty);
                    }
                }
            }
            return Math.max(0, dpp * multiplier - potongan * qty);
        }

        function hitungHargaDariSubtotal(subtotal, multiplier, potongan, qty) {
            if (multiplier <= 0) return 0;
            return (subtotal + potongan * qty) / multiplier;
        }

        // ── Ambil data row ────────────────────────────────────────────────────
        function getRowData(row) {
            const qty    = parseFloat(row.dataset.qty) || 0;
            const m3Raw  = row.dataset.m3;
            const m3     = (m3Raw && m3Raw !== 'null') ? parseFloat(m3Raw) : null;
            const hitKbkSel  = row.querySelector('select[name$="[hit_kbk]"]');
            const hitKbk     = hitKbkSel ? hitKbkSel.value : (row.dataset.hitkbk || 'b');
            const multiplier = (hitKbk === 'm' && m3 !== null) ? m3 : qty;

            const hargaInput    = row.querySelector('.inp-harga');
            const subtotalInput = row.querySelector('.inp-subtotal');
            const potonganInput = row.querySelector('.inp-potongan');
            const potongan      = potonganInput ? parseRp(potonganInput.value) : 0;

            return { qty, m3, hitKbk, multiplier, potongan, hargaInput, subtotalInput, potonganInput };
        }

        // ── Update footer ─────────────────────────────────────────────────────
        function updateFooter() {
            let grandTotal = 0;
            document.querySelectorAll('tr[data-detail-id] .inp-subtotal').forEach(inp => {
                grandTotal += parseRp(inp.value);
            });

            const ongkirEl   = document.getElementById('ongkir');
            const ongkir     = ongkirEl ? parseFloat(ongkirEl.value) || 0 : {{ (float)($record->ongkir ?? 0) }};
            const ppnPersen  = PAKAI_PPN ? PPN_PERSEN : 0;
            const ppnNominal = grandTotal * ppnPersen / 100;
            const total      = Math.round(grandTotal + ppnNominal + ongkir);

            const elGrand = document.getElementById('footer-grand-total');
            const elPpn   = document.getElementById('footer-ppn');
            const elTotal = document.getElementById('footer-total');
            if (elGrand) elGrand.textContent = fmtRpDecimal(grandTotal);
            if (elPpn)   elPpn.textContent   = '+ ' + fmtRpDecimal(ppnNominal);
            if (elTotal) elTotal.textContent  = fmtRp(total);
        }

        // ── Input live: format saat mengetik ─────────────────────────────────

        // Harga: boleh koma desimal. Contoh: "117117,1171" → "117.117,1171"
        function onHargaInput(e) {
            const el  = e.target;
            const pos = el.selectionStart;
            const old = el.value;

            // Pisahkan bagian integer dan desimal (koma)
            const commaIdx = old.indexOf(',');
            let intRaw, decRaw;
            if (commaIdx !== -1) {
                intRaw = old.substring(0, commaIdx).replace(/\D/g, '');
                decRaw = old.substring(commaIdx + 1).replace(/\D/g, '');
            } else {
                intRaw = old.replace(/\D/g, '');
                decRaw = null;
            }

            const intFmt = intRaw === '' ? '' : parseInt(intRaw, 10).toLocaleString('id-ID');
            const newVal = decRaw !== null ? intFmt + ',' + decRaw : intFmt;

            // Hitung offset kursor agar tidak melompat
            const added = newVal.length - old.length;
            el.value = newVal;
            const newPos = Math.max(0, pos + added);
            el.setSelectionRange(newPos, newPos);
        }

        // Subtotal & Potongan: integer saja. Contoh: "1171170" → "1.171.170"
        function onIntInput(e) {
            const el  = e.target;
            const pos = el.selectionStart;
            const old = el.value;

            const raw    = old.replace(/\D/g, '');
            const newVal = raw === '' ? '' : parseInt(raw, 10).toLocaleString('id-ID');

            const added = newVal.length - old.length;
            el.value = newVal;
            const newPos = Math.max(0, pos + added);
            el.setSelectionRange(newPos, newPos);
        }

        // ── Focus: strip format → tampilkan angka mentah ─────────────────────
        function onHargaFocus(e) {
            const val = parseRp(e.target.value);
            if (val === 0) {
                e.target.value = '';
            } else {
                // Tampilkan angka mentah: tanpa titik ribuan, desimal pakai koma
                // Misal 117117.1234 → "117117,1234"
                const rounded = Math.round(val * 100) / 100;
                const intPart = Math.trunc(rounded);
                const dec = Math.round((Math.abs(rounded) - Math.abs(intPart)) * 100);
                const decStr = dec > 0 ? ',' + String(dec).padStart(2, '0').replace(/0+$/, '') : '';
                e.target.value = String(intPart) + decStr;
            }
            e.target.select();
        }

        function onSubtotalFocus(e) {
            const val = parseRp(e.target.value);
            if (val === 0) {
                e.target.value = '';
            } else {
                const rounded = Math.round(val * 100) / 100;
                const intPart = Math.trunc(rounded);
                const dec = Math.round((Math.abs(rounded) - Math.abs(intPart)) * 100);
                const decStr = dec > 0 ? ',' + String(dec).padStart(2, '0').replace(/0+$/, '') : '';
                e.target.value = String(intPart) + decStr;
            }
            e.target.select();
        }

        function onPotonganFocus(e) {
            const val = parseRp(e.target.value);
            e.target.value = val === 0 ? '' : String(Math.round(val));
            e.target.select();
        }

        // ── Blur: format + hitung ─────────────────────────────────────────────
        function onHargaBlur(e) {
            const row = e.target.closest('tr[data-detail-id]');
            if (!row) return;
            const { qty, multiplier, potongan, subtotalInput } = getRowData(row);

            const dpp = parseRp(e.target.value);
            e.target.value = fmtRpDecimal(dpp);

            if (subtotalInput) {
                subtotalInput.value = fmtRpDecimal(hitungSubtotalDariHarga(dpp, multiplier, potongan, qty));
            }
            updateFooter();
        }

        function onSubtotalBlur(e) {
            const row = e.target.closest('tr[data-detail-id]');
            if (!row) return;
            const { qty, multiplier, potongan, hargaInput } = getRowData(row);

            const sub = parseRp(e.target.value);
            e.target.value = fmtRpDecimal(sub);

            if (hargaInput) {
                const dpp = hitungHargaDariSubtotal(sub, multiplier, potongan, qty);
                hargaInput.value = fmtRpDecimal(dpp);
            }
            updateFooter();
        }

        function onPotonganBlur(e) {
            const row = e.target.closest('tr[data-detail-id]');
            if (!row) return;
            const { qty, multiplier, potongan, hargaInput, subtotalInput } = getRowData(row);

            e.target.value = fmtRp(parseRp(e.target.value));

            if (hargaInput && subtotalInput) {
                const dpp = parseRp(hargaInput.value);
                if (dpp > 0) {
                    subtotalInput.value = fmtRpDecimal(hitungSubtotalDariHarga(dpp, multiplier, potongan, qty));
                }
            }
            updateFooter();
        }

        function onHitKbkChange(e) {
            const row = e.target.closest('tr[data-detail-id]');
            if (!row) return;
            const { qty, multiplier, potongan, hargaInput, subtotalInput } = getRowData(row);
            if (!hargaInput || !subtotalInput) return;

            const dpp = parseRp(hargaInput.value);
            if (dpp > 0) {
                subtotalInput.value = fmtRpDecimal(hitungSubtotalDariHarga(dpp, multiplier, potongan, qty));
            }
            updateFooter();
        }

        // ── Pasang event listener ─────────────────────────────────────────────
        document.addEventListener('DOMContentLoaded', function () {
            const tbody = document.querySelector('tbody');
            if (!tbody) return;

            // Input live: format saat mengetik
            tbody.addEventListener('input', function (e) {
                if (e.target.classList.contains('inp-harga'))    onHargaInput(e);
                if (e.target.classList.contains('inp-subtotal')) onHargaInput(e);
                if (e.target.classList.contains('inp-potongan')) onIntInput(e);
            });

            // Focus: strip format
            tbody.addEventListener('focus', function (e) {
                if (e.target.classList.contains('inp-harga'))    onHargaFocus(e);
                if (e.target.classList.contains('inp-subtotal')) onSubtotalFocus(e);
                if (e.target.classList.contains('inp-potongan')) onPotonganFocus(e);
            }, true);

            // Blur: format + hitung
            tbody.addEventListener('blur', function (e) {
                if (e.target.classList.contains('inp-harga'))    onHargaBlur(e);
                if (e.target.classList.contains('inp-subtotal')) onSubtotalBlur(e);
                if (e.target.classList.contains('inp-potongan')) onPotonganBlur(e);
            }, true);

            // Change hit_kbk
            tbody.addEventListener('change', function (e) {
                if (e.target.tagName === 'SELECT' && e.target.name && e.target.name.includes('[hit_kbk]')) {
                    onHitKbkChange(e);
                }
            });

            // Sebelum submit: pastikan semua field dalam format yang bisa di-parse server
            // (strip titik ribuan, ganti koma desimal → titik, biarkan server parseRupiahInput handle)
            const updateForm = document.querySelector('form[action*="update-items"]');
            if (updateForm) {
                updateForm.addEventListener('submit', function () {
                    updateForm.querySelectorAll('.inp-harga, .inp-subtotal, .inp-potongan').forEach(function (inp) {
                        const val = parseRp(inp.value);
                        // Kirim sebagai angka mentah (server parseRupiahInput bisa handle)
                        if (inp.classList.contains('inp-harga') || inp.classList.contains('inp-subtotal')) {
                            // Harga & subtotal: kirim dengan desimal titik maks 2 angka
                            const rounded = Math.round(val * 100) / 100;
                            inp.value = String(rounded);
                        } else {
                            inp.value = String(Math.round(val));
                        }
                    });
                });
            }
        });
    })();
    </script>

    <!-- Script localStorage 1 Tahun -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const STORAGE_KEY = 'nota_metode_pembayaran_pref';
            const ONE_YEAR_MS = 365 * 24 * 60 * 60 * 1000;

            const selectMetode = document.getElementById('metode_pembayaran');
            const selectRekening = document.getElementById('id_rekening_perusahaan');
            const rekeningWrapper = document.getElementById('rekeningWrapper');
            const paymentForm = document.getElementById('paymentForm');
            const checkboxPpn = document.getElementById('pakai_ppn');
            const invoiceResmiFields = document.getElementById('invoiceResmiFields');
            const btnInvoiceResmi = document.getElementById('btnInvoiceResmi');
            const btnNotaKantor = document.getElementById('btnNotaKantor');
            const btnNotaSales = document.getElementById('btnNotaSales');
            const previewNonPpn = document.getElementById('previewNonPpn');
            const previewInvoice = document.getElementById('previewInvoice');

            if (checkboxPpn) {
                checkboxPpn.addEventListener('change', function () {
                    fetch('{{ route('penjualan.toggle-ppn', $record) }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ pakai_ppn: this.checked })
                    }).catch(function () {});

                    if (this.checked) {
                        invoiceResmiFields.classList.remove('hidden');
                        btnInvoiceResmi.classList.remove('hidden');
                        if (btnNotaKantor) btnNotaKantor.classList.add('hidden');
                        if (btnNotaSales) btnNotaSales.classList.add('hidden');
                        if (previewNonPpn) previewNonPpn.classList.add('hidden');
                        if (previewInvoice) previewInvoice.classList.remove('hidden');
                    } else {
                        invoiceResmiFields.classList.add('hidden');
                        btnInvoiceResmi.classList.add('hidden');
                        if (btnNotaKantor) btnNotaKantor.classList.remove('hidden');
                        if (btnNotaSales) btnNotaSales.classList.remove('hidden');
                        if (previewNonPpn) previewNonPpn.classList.remove('hidden');
                        if (previewInvoice) previewInvoice.classList.add('hidden');
                    }
                });
            }

            function toggleRekening(metode) {
                if (metode === 'Transfer') {
                    rekeningWrapper.classList.remove('hidden');
                    selectRekening.setAttribute('required', 'required');
                } else {
                    rekeningWrapper.classList.add('hidden');
                    selectRekening.removeAttribute('required');
                }
            }

            // 1. Baca dari localStorage dengan kontrol expiry 1 tahun
            let savedMetode = 'Tunai';
            let savedRekeningId = '';

            try {
                const raw = localStorage.getItem(STORAGE_KEY);
                if (raw) {
                    const parsed = JSON.parse(raw);
                    const now = new Date().getTime();
                    // Cek masa berlaku 1 tahun
                    if (parsed && parsed.expiry && now < parsed.expiry) {
                        if (parsed.metode) savedMetode = parsed.metode;
                        if (parsed.rekeningId) savedRekeningId = parsed.rekeningId;
                    } else {
                        // Expired -> hapus
                        localStorage.removeItem(STORAGE_KEY);
                    }
                }
            } catch (e) {
                console.error('Gagal membaca localStorage', e);
            }

            // Utamakan data yang sudah ada di record database jika sudah tersimpan sebelumnya
            const existingRecordMetode = @json($record->metode_pembayaran);
            const existingRecordRekening = @json($record->id_rekening_perusahaan);

            const initialMetode = existingRecordMetode || savedMetode || 'Tunai';
            selectMetode.value = initialMetode;

            if (existingRecordRekening) {
                selectRekening.value = existingRecordRekening;
            } else if (savedRekeningId && selectRekening.querySelector(`option[value="${savedRekeningId}"]`)) {
                selectRekening.value = savedRekeningId;
            }

            toggleRekening(selectMetode.value);

            // Listener saat metode pembayaran diganti
            selectMetode.addEventListener('change', function () {
                toggleRekening(this.value);
            });

            // Simpan ke localStorage saat form disubmit
            paymentForm.addEventListener('submit', function (e) {
                const metode = selectMetode.value;
                const rekeningId = selectRekening.value;
                const now = new Date().getTime();

                const payload = {
                    metode: metode,
                    rekeningId: rekeningId,
                    expiry: now + ONE_YEAR_MS,
                    savedAt: now
                };

                try {
                    localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
                } catch (err) {
                    console.error('Gagal menyimpan ke localStorage', err);
                }
            });
        });
    </script>
    <script>
        async function resetItemsDefault(btn) {
            if (!confirm('Apakah Anda yakin ingin mengembalikan semua data nama & harga ke nilai default?')) {
                return;
            }

            const originalText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Mereset...';

            try {
                const response = await fetch('{{ route('penjualan.reset-items', $record) }}', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });

                if (!response.ok) {
                    throw new Error('Gagal mereset data.');
                }

                const data = await response.json();
                const updateForm = document.querySelector('form[action="{{ route('penjualan.update-items', $record) }}"]');

                if (updateForm && Array.isArray(data.items)) {
                    data.items.forEach(function (item) {
                        if (!item.id_detail) return;
                        const row = updateForm.querySelector('tr[data-detail-id="' + item.id_detail + '"]');
                        if (!row) return;

                        const namaInput = row.querySelector('input[name="items[' + item.id_detail + '][nama_barang]"]');
                        if (namaInput) namaInput.value = item.nama_barang ?? '';

                        const hargaInput = row.querySelector('.inp-harga');
                        if (hargaInput) {
                            hargaInput.value = item.harga_formatted ?? '0';
                            hargaInput.dispatchEvent(new Event('input', { bubbles: true }));
                        }

                        const potonganInput = row.querySelector('.inp-potongan');
                        if (potonganInput) {
                            potonganInput.value = item.potongan ?? 0;
                        }

                        const subtotalInput = row.querySelector('.inp-subtotal');
                        if (subtotalInput) {
                            subtotalInput.value = item.subtotal_formatted ?? '0';
                        }
                    });
                }

                const alertEl = document.getElementById('reset-success-alert');
                if (alertEl) {
                    alertEl.textContent = data.message || 'Berhasil mereset harga dan nama barang ke default.';
                    alertEl.classList.remove('hidden');
                }
            } catch (err) {
                alert(err.message || 'Terjadi kesalahan saat mereset data.');
            } finally {
                btn.disabled = false;
                btn.textContent = originalText;
            }
        }
    </script>
</body>
</html>