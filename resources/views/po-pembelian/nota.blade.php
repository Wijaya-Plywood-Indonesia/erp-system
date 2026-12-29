<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Nota PO - {{ $po->no_po }}</title>
    <style>
        body {
            background: #fff;
            color: #000;
            font: 13px "Times New Roman", serif;
            max-width: 760px;
            margin: 0 auto;
            padding: 28px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .no-print { margin-bottom: 14px; }
        .no-print button {
            padding: 6px 14px;
            cursor: pointer;
            font-family: Arial, sans-serif;
            font-size: 13px;
        }
        table { width: 100%; border-collapse: collapse; }
        .g th, .g td { border: 1px solid #000; padding: 5px 7px; text-align: left; }
        .g th, .c { text-align: center; }
        .num { text-align: right; white-space: nowrap; }
        .kop {
            position: relative;
            border-bottom: 4px double #000;
            padding: 4px 0 6px 0;
            text-align: center;
            margin-bottom: 8px;
            min-height: 54px;
        }
        .kop img {
            position: absolute;
            left: 0;
            top: 50%;
            transform: translateY(-50%);
            max-height: 52px;
        }
        .kop .kop-text {
            padding: 0 85px;
        }
        .kop .nama-pt { font-size: 18px; font-weight: bold; }
        .kop .alamat-pt { font-size: 12px; font-weight: bold; margin-top: 2px; }
        .h { text-align: center; font-weight: bold; margin: 8px 0 14px; }
        .info td { border: 0; padding: 1px 4px; vertical-align: top; }
        .ttd { margin: 28px 0 0 auto; width: 220px; text-align: center; }
        .ed td, .ed th { background: #c6e0b4; }
        .tall tbody tr.item-row td { height: 42px; }
        @page { margin: 0; }
        @media print {
            .no-print { display: none; }
            body { padding: 15mm; }
        }
    </style>
</head>
<body>
    @php
        $unit = $po->kode_unit;
        $isPpn = $po->jenis_po === 'PPN';
        $sub = (float) $po->items->sum('total');
        $ppn = $isPpn ? round($sub * 0.11) : 0;
        $grand = $sub + $ppn;
        $tglIndo = $po->tanggal?->translatedFormat('d F Y') ?? '-';
        $tglSlash = $po->tanggal?->format('d/m/Y') ?? '-';
    @endphp

    <div class="no-print">
        <button onclick="window.print()">Cetak Nota</button>
    </div>

    @if($unit === 'WJY')
        <div class="h">
            PO WJY {{ $tglIndo }}<br>
            No : {{ $po->no_po }}
        </div>
        <table class="g">
            <thead>
                <tr>
                    <th style="width:40px">No</th>
                    <th>Nama Barang</th>
                    <th style="width:60px">QTY</th>
                    <th style="width:70px">Satuan</th>
                    <th style="width:100px">Harga</th>
                    <th style="width:110px">Jumlah</th>
                    <th style="width:160px">Ket</th>
                </tr>
            </thead>
            <tbody>
                @foreach($po->items as $idx => $item)
                    <tr>
                        <td class="c">{{ $idx + 1 }}</td>
                        <td>{{ $item->nama_barang }}</td>
                        <td class="c">{{ number_format((float) $item->qty, 0, ',', '.') }}</td>
                        <td class="c">{{ $item->satuan }}</td>
                        <td class="num">{{ number_format((float) $item->harga, 0, ',', '.') }}</td>
                        <td class="num">{{ number_format((float) $item->total, 0, ',', '.') }}</td>
                        <td>{{ $item->ket_item ?: '' }}</td>
                    </tr>
                @endforeach
                <tr>
                    <th colspan="5">Total</th>
                    <th class="num">{{ number_format($grand, 0, ',', '.') }}</th>
                    <th></th>
                </tr>
            </tbody>
        </table>
        @if($po->keterangan)
            <p>{{ $po->keterangan }}</p>
        @endif
    @else
        @if($unit === 'WPINDUS')
            <div class="kop">
                <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('images/wpindus-logo.png'))) }}" alt="Logo PT Wijaya Plywood Industri">
                <div class="kop-text">
                    <div class="nama-pt">PT WIJAYA PLYWOOD INDUSTRI</div>
                    <div class="alamat-pt">Jl. Dr. Cipto 1B No.16 Bedali Lawang, Kab. Malang</div>
                </div>
            </div>
        @elseif($unit === 'WHN' && $isPpn)
            <div class="kop">
                <img src="data:image/jpeg;base64,{{ base64_encode(file_get_contents(public_path('images/logo-wahana.jpg'))) }}" alt="Logo PT Wahana Plywood Indah">
                <div class="kop-text">
                    <div class="nama-pt">PT WAHANA PLYWOOD INDAH</div>
                    <div class="alamat-pt">
                        Jl. Yos Sudarso Dsn Setran 01/07, Bedali, Lawang, Kab. Malang, Jawa Timur<br>
                        Email : wahanaplywoodindah@gmail.com
                    </div>
                </div>
            </div>
        @endif

        <div class="h">
            <u>PURCHASE ORDER</u><br>
            {{ $unit === 'P.EDY' ? 'No: ' : 'NO : ' }}{{ $po->no_po }}
        </div>

        @if($unit === 'P.EDY')
            <div style="display:flex;gap:24px;margin-bottom:10px;">
                <div style="flex:1">
                    <b>Dari :</b><br>
                    Eddy Angkawijaya<br>
                    NPWP : 06.059.324.1-657.000<br>
                    Jl DR Cipto GG Kalianyar<br>
                    RT.5 RW.1 Bedali - Lawang
                </div>
                <div style="flex:1">
                    <b>Kepada:</b>
                    <table class="info" style="width:auto">
                        <tr><td>Perusahaan</td><td>:</td><td>{{ $po->nama_supplier ?: '-' }}</td></tr>
                        <tr><td>Alamat</td><td>:</td><td>{{ $alamatSupplier ?: '-' }}</td></tr>
                    </table>
                </div>
            </div>
        @else
            <b>Kepada</b>
            <table class="info" style="width:auto;margin-bottom:10px;">
                <tr><td>Perusahaan</td><td>:</td><td>{{ $po->nama_supplier ?: '-' }}</td></tr>
                <tr><td>Alamat</td><td>:</td><td>{{ $alamatSupplier ?: '-' }}</td></tr>
            </table>
        @endif

        <table class="g {{ $unit === 'P.EDY' ? 'ed' : '' }} {{ $unit === 'WPINDUS' ? 'tall' : '' }}">
            <thead>
                <tr>
                    <th style="width:40px">No</th>
                    <th>Nama Barang</th>
                    <th style="width:110px">Banyak</th>
                    <th style="width:110px">Harga</th>
                    <th style="width:120px">Total Harga</th>
                </tr>
            </thead>
            <tbody>
                @foreach($po->items as $idx => $item)
                    <tr class="item-row">
                        <td class="c">{{ $idx + 1 }}</td>
                        <td>{{ $item->nama_barang }}</td>
                        <td>{{ number_format((float) $item->qty, 0, ',', '.') }} {{ $item->satuan }}</td>
                        <td class="num">{{ number_format((float) $item->harga, 0, ',', '.') }}</td>
                        <td class="num">{{ number_format((float) $item->total, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
                @if($isPpn)
                    <tr>
                        <td colspan="4" class="c">Jumlah</td>
                        <td class="num">{{ number_format($sub, 0, ',', '.') }}</td>
                    </tr>
                    <tr>
                        <td colspan="4" class="c">PPN</td>
                        <td class="num">{{ number_format($ppn, 0, ',', '.') }}</td>
                    </tr>
                @endif
                <tr>
                    <th colspan="4">Total</th>
                    <td class="num"><b>{{ number_format($grand, 0, ',', '.') }}</b></td>
                </tr>
            </tbody>
        </table>

        @if($po->keterangan)
            <p>{{ $po->keterangan }}</p>
        @endif

        <br>
        <table class="info" style="width:auto">
            <tr><td>Pembayaran</td><td>:</td><td>{{ $po->termin_pembayaran ?: '-' }}</td></tr>
            <tr><td>Alamat pengiriman</td><td>:</td><td>{{ filled($po->alamat) ? $po->alamat : 'Jl. Dr. Cipto No.16 GG 1B Kalianyar, Bedali, Lawang' }}</td></tr>
        </table>

        <div class="ttd">
            Malang, {{ $tglIndo }}<br>
            Mengetahui<br>
            @php
                if ($unit === 'P.EDY') {
                    $ttdPath = public_path('images/ttd-pak-eddy.jpg');
                } else {
                    $ttdPath = $po->creator?->tanda_tangan
                        ? storage_path('app/public/' . $po->creator->tanda_tangan)
                        : null;
                }
            @endphp
            @if($ttdPath && file_exists($ttdPath))
                <img src="data:image/{{ pathinfo($ttdPath, PATHINFO_EXTENSION) }};base64,{{ base64_encode(file_get_contents($ttdPath)) }}" alt="TTD" style="max-height:58px;margin:4px auto;display:block;">
            @else
                <br><br><br><br>
            @endif
            ({{ $unit === 'P.EDY' ? 'Eddy Angkawijaya' : ($po->creator?->name ?? '-') }})
        </div>
    @endif

    <script>onload = () => print()</script>
</body>
</html>
