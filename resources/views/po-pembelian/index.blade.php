<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PO Pembelian</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 13px;
            background: #f3f4f6;
            color: #111827;
            margin: 0;
            padding: 24px;
        }
        .container {
            max-width: 1100px;
            margin: 0 auto;
        }
        .card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        h1, h2 {
            margin: 0 0 14px 0;
        }
        h1 { font-size: 20px; }
        h2 { font-size: 16px; }
        .grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            margin-bottom: 12px;
        }
        .grid-2 {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 12px;
        }
        label {
            display: block;
            font-weight: bold;
            margin-bottom: 4px;
            font-size: 12px;
        }
        input, select, textarea {
            width: 100%;
            padding: 7px 9px;
            border: 1px solid #d1d5db;
            border-radius: 5px;
            font-size: 13px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            border: 1px solid #d1d5db;
            padding: 7px 8px;
            text-align: left;
        }
        th {
            background: #f9fafb;
            font-weight: bold;
        }
        .num { text-align: right; }
        .btn {
            display: inline-block;
            padding: 7px 14px;
            border-radius: 5px;
            border: none;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            font-size: 12px;
        }
        .btn-primary { background: #2563eb; color: #fff; }
        .btn-success { background: #16a34a; color: #fff; }
        .btn-danger { background: #dc2626; color: #fff; }
        .btn-secondary { background: #6b7280; color: #fff; }
        .alert {
            padding: 10px 14px;
            border-radius: 6px;
            margin-bottom: 16px;
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border-color: #fca5a5;
        }
    </style>
</head>
<body>
<div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
        <h1>PO Pembelian</h1>
        <a href="/admin" class="btn btn-secondary">Kembali ke Admin</a>
    </div>

    @if(session('success'))
        <div class="alert">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-error">
            <ul style="margin:0;padding-left:18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <h2>Buat PO Pembelian Baru</h2>
        <form method="POST" action="{{ route('po-pembelian.store') }}">
            @csrf
            <div class="grid">
                <div>
                    <label>Unit / Kode PO</label>
                    <select name="kode_unit" id="kode_unit" required>
                        @foreach($kodeUnits as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Tanggal</label>
                    <input type="date" name="tanggal" id="tanggal" value="{{ date('Y-m-d') }}" required>
                </div>
                <div>
                    <label>No. Urut</label>
                    <input type="number" name="no_urut" id="no_urut" value="{{ $nextUrutByUnit['WJY'] ?? 1 }}" min="1" required>
                </div>
                <div>
                    <label>No. PO</label>
                    <input type="text" name="no_po" id="no_po" required>
                </div>
            </div>

            <div class="grid">
                <div>
                    <label>Kepada (Supplier Akuntansi)</label>
                    <select name="akuntansi_supplier_id" id="akuntansi_supplier_id">
                        <option value="">-- Pilih Supplier --</option>
                        @foreach($suppliers as $sup)
                            <option value="{{ $sup['id'] }}" data-nama="{{ $sup['nama'] }}">{{ $sup['nama'] }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="nama_supplier" id="nama_supplier">
                </div>
                <div>
                    <label>Atau Tambah Supplier Baru (ke Akuntansi)</label>
                    <input type="text" name="supplier_baru" placeholder="Isi jika supplier belum ada">
                </div>
                <div>
                    <label>Jenis PO</label>
                    <select name="jenis_po">
                        @foreach($jenisPoOptions as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Termin Pembayaran</label>
                    <input type="text" name="termin_pembayaran" placeholder="Contoh: 30 hari, Cash">
                </div>
            </div>

            <div style="margin-bottom:12px;">
                <label>Keterangan</label>
                <textarea name="keterangan" rows="2"></textarea>
            </div>

            <h2 style="margin-top:16px;">Daftar Barang</h2>
            <table id="items-table">
                <thead>
                    <tr>
                        <th style="width:90px;">Kode Item</th>
                        <th>Nama Barang</th>
                        <th style="width:90px;">QTY</th>
                        <th style="width:90px;">Satuan</th>
                        <th style="width:130px;">Harga</th>
                        <th style="width:130px;">Total</th>
                        <th>Keterangan</th>
                        <th style="width:60px;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="items-body">
                    <tr>
                        <td><input type="text" name="items[0][kode_item]"></td>
                        <td><input type="text" name="items[0][nama_barang]" required></td>
                        <td><input type="number" step="0.01" name="items[0][qty]" class="qty" value="1" required></td>
                        <td><input type="text" name="items[0][satuan]" value="PCS" required></td>
                        <td><input type="number" step="0.01" name="items[0][harga]" class="harga" value="0" required></td>
                        <td class="num row-total">0</td>
                        <td><input type="text" name="items[0][ket_item]"></td>
                        <td><button type="button" class="btn btn-danger remove-row">X</button></td>
                    </tr>
                </tbody>
            </table>

            <div style="margin-top:10px;display:flex;justify-content:space-between;align-items:center;">
                <button type="button" id="add-row" class="btn btn-secondary">+ Tambah Barang</button>
                <button type="submit" class="btn btn-primary">Simpan PO Pembelian</button>
            </div>
        </form>
    </div>

    <div class="card">
        <h2>Daftar PO Pembelian</h2>
        <table>
            <thead>
                <tr>
                    <th>No. PO</th>
                    <th>Unit</th>
                    <th>Tanggal</th>
                    <th>Kepada (Supplier)</th>
                    <th>Jenis PO</th>
                    <th>Termin</th>
                    <th class="num">Total</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pos as $po)
                    <tr>
                        <td><strong>{{ $po->no_po }}</strong></td>
                        <td>{{ $po->kode_unit }}</td>
                        <td>{{ $po->tanggal?->format('d/m/Y') }}</td>
                        <td>{{ $po->nama_supplier ?: '-' }}</td>
                        <td>{{ $po->jenis_po }}</td>
                        <td>{{ $po->termin_pembayaran ?: '-' }}</td>
                        <td class="num">Rp{{ number_format((float) $po->total, 0, ',', '.') }}</td>
                        <td style="white-space:nowrap;">
                            <a href="{{ route('po-pembelian.nota', $po) }}" target="_blank" class="btn btn-success">Cetak Nota</a>
                            <form method="POST" action="{{ route('po-pembelian.destroy', $po) }}" style="display:inline;" onsubmit="return confirm('Hapus PO ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align:center;">Belum ada data PO Pembelian.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
    const nextUrutByUnit = @json($nextUrutByUnit);
    const unitEl = document.getElementById('kode_unit');
    const tanggalEl = document.getElementById('tanggal');
    const urutEl = document.getElementById('no_urut');
    const noPoEl = document.getElementById('no_po');
    const supplierEl = document.getElementById('akuntansi_supplier_id');
    const namaSupplierEl = document.getElementById('nama_supplier');

    function updateNoPo() {
        const unit = unitEl.value || 'WJY';
        const urut = urutEl.value || 1;
        const parts = (tanggalEl.value || '').split('-');
        if (parts.length === 3) {
            noPoEl.value = `${unit}-PO${urut}/${parts[2]}/${parts[1]}/${parts[0]}`;
        }
    }

    unitEl.addEventListener('change', () => {
        urutEl.value = nextUrutByUnit[unitEl.value] || 1;
        updateNoPo();
    });
    tanggalEl.addEventListener('change', updateNoPo);
    urutEl.addEventListener('input', updateNoPo);
    updateNoPo();

    supplierEl.addEventListener('change', () => {
        const opt = supplierEl.options[supplierEl.selectedIndex];
        namaSupplierEl.value = opt ? (opt.getAttribute('data-nama') || '') : '';
    });

    let rowIdx = 1;
    document.getElementById('add-row').addEventListener('click', () => {
        const tbody = document.getElementById('items-body');
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td><input type="text" name="items[${rowIdx}][kode_item]"></td>
            <td><input type="text" name="items[${rowIdx}][nama_barang]" required></td>
            <td><input type="number" step="0.01" name="items[${rowIdx}][qty]" class="qty" value="1" required></td>
            <td><input type="text" name="items[${rowIdx}][satuan]" value="PCS" required></td>
            <td><input type="number" step="0.01" name="items[${rowIdx}][harga]" class="harga" value="0" required></td>
            <td class="num row-total">0</td>
            <td><input type="text" name="items[${rowIdx}][ket_item]"></td>
            <td><button type="button" class="btn btn-danger remove-row">X</button></td>
        `;
        tbody.appendChild(tr);
        rowIdx++;
    });

    document.getElementById('items-body').addEventListener('input', (e) => {
        if (e.target.classList.contains('qty') || e.target.classList.contains('harga')) {
            const tr = e.target.closest('tr');
            const qty = parseFloat(tr.querySelector('.qty').value) || 0;
            const harga = parseFloat(tr.querySelector('.harga').value) || 0;
            tr.querySelector('.row-total').textContent = (qty * harga).toLocaleString('id-ID');
        }
    });

    document.getElementById('items-body').addEventListener('click', (e) => {
        if (e.target.classList.contains('remove-row')) {
            const tbody = document.getElementById('items-body');
            if (tbody.querySelectorAll('tr').length > 1) {
                e.target.closest('tr').remove();
            }
        }
    });
</script>
</body>
</html>
