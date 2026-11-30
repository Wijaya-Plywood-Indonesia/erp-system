<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Invoice Resmi - {{ $record->no_invoice_resmi ?? $record->no_nota }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 12px;
            color: #000;
            margin: 0;
            padding: 0;
            background: #fff;
        }

        @media screen {
            body {
                background: #e2e8f0;
                padding: 20px;
            }

            .page {
                background: #fff;
                width: 210mm;
                min-height: 297mm;
                padding: 12mm 15mm;
                margin: 0 auto;
                box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15);
            }

            .no-print {
                display: block;
                max-width: 210mm;
                margin: 0 auto 15px auto;
                text-align: right;
            }
        }

        @media print {
            body {
                margin: 0;
                padding: 0;
                background: #fff;
            }

            .no-print {
                display: none !important;
            }

            .page {
                width: 100%;
                padding: 12mm 15mm;
                margin: 0;
                box-shadow: none;
            }
        }

        .title {
            text-align: center;
            font-size: 16px;
            font-weight: bold;
            margin-bottom: 14px;
        }

        .subtitle-no {
            text-align: center;
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 22px;
        }

        /* Kotak identitas (PKP + Pembeli dalam satu kotak) */
        .identity-box {
            width: 100%;
            border: 1.5px solid #000;
            border-collapse: collapse;
            margin-bottom: 26px;
        }

        .identity-section {
            padding: 14px 14px 10px 14px;
        }

        .identity-box tr+tr .identity-section {
            border-top: 2px solid #000;
        }

        .identity-header {
            font-weight: bold;
            font-size: 12.5px;
            margin-bottom: 14px;
            text-transform: uppercase;
        }

        .identity-table {
            width: 100%;
            border-collapse: collapse;
        }

        .identity-table td {
            padding: 3px 0;
            vertical-align: top;
            font-size: 12.5px;
        }

        .identity-label {
            width: 18%;
        }

        .identity-value {
            padding-left: 6px !important;
        }

        /* Tabel barang + ringkasan */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .items-table th,
        .items-table td {
            border: 1px solid #000;
            padding: 5px 8px;
            font-size: 12px;
            vertical-align: middle;
        }

        .items-table th {
            text-align: center;
            font-weight: normal;
            line-height: 1.2;
        }

        .text-center {
            text-align: center;
        }

        .text-left {
            text-align: left;
        }

        .money {
            display: flex;
            justify-content: space-between;
            white-space: nowrap;
        }

        /* baris ringkasan: semua sel punya garis tabel penuh */
        .sum-row td {
            border: 1px solid #000;
            padding: 5px 8px;
        }

        .sum-row.total td {
            font-weight: bold;
        }

        .terbilang td {
            border: 1px solid #000;
            padding: 5px 8px;
        }

        /* Footer */
        .footer-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 28px;
        }

        .footer-table td {
            vertical-align: top;
            font-size: 12.5px;
        }

        .pay-table td {
            padding: 1px 0;
            font-size: 12.5px;
        }

        .btn-print {
            background-color: #2563eb;
            color: #fff;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 600;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-family: Arial, sans-serif;
        }

        .btn-print:hover {
            background-color: #1d4ed8;
        }
    </style>
</head>

<body onload="window.print()">
    <div class="no-print">
        <a href="{{ route('penjualan.preview', ['record' => $record, 'jenis' => 'kantor']) }}"
            style="margin-right: 10px; font-size: 13px; color: #4b5563; text-decoration: none; font-family: Arial, sans-serif;">&larr;
            Kembali ke Preview</a>
        <button class="btn-print" onclick="window.print()">Cetak Invoice</button>
    </div>

    @php
        $tarifPpn = 12; // PPN 12% atas DPP Nilai Lain (11/12 x Harga)
        $hargaJual = (float) $grandTotal;
        $dppNilaiLain = round(($hargaJual * 11) / 12, 2);
        $ppnNominal = round(($dppNilaiLain * $tarifPpn) / 100, 2);
        $ongkir = (float) ($record->ongkir ?? 0);
        $totalInvoice = round($hargaJual + $ppnNominal + $ongkir);
        $fmt = fn($v) => \App\Http\Controllers\PenjualanCetakController::formatRupiah($v);
    @endphp

    <div class="page">
        <div class="title">INVOICE (KWITANSI)</div>
        <div class="subtitle-no">
            No :
            {{ $record->no_invoice_resmi ?: ($record->no_nota ? 'INV/WP/' . ($record->tanggal ? $record->tanggal->format('m/Y') : date('m/Y')) . '/' . $record->no_nota : '-') }}
        </div>

        <!-- Kotak identitas -->
        <table class="identity-box">
            <tr>
                <td class="identity-section">
                    <div class="identity-header">PENGUSAHA KENA PAJAK</div>
                    <table class="identity-table">
                        <tr>
                            <td class="identity-label">Nama</td>
                            <td class="identity-value">: {{ $record->pkp_nama ?: 'EDDY ANGKAWIJAYA' }}</td>
                        </tr>
                        <tr>
                            <td class="identity-label">Alamat</td>
                            <td class="identity-value">:
                                {{ $record->pkp_alamat ?: 'Jl.Dr. Cipto GG.Kalianyar Rt.005/Rw.001, Bedali Lawang Kab Malang Jawa Timur' }}
                            </td>
                        </tr>
                        <tr>
                            <td class="identity-label">N.P.W.P</td>
                            <td class="identity-value">: {{ $record->pkp_npwp ?: '06.059.324.1-657.000' }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr>
                <td class="identity-section">
                    <div class="identity-header">PEMBELI BKP/PENERIMA JKP</div>
                    <table class="identity-table">
                        <tr>
                            <td class="identity-label">Nama</td>
                            <td class="identity-value">:
                                {{ $record->pembeli_bkp_nama ?: ($record->tujuan_nota ?: '-') }}</td>
                        </tr>
                        <tr>
                            <td class="identity-label">Alamat</td>
                            <td class="identity-value">: {{ $record->pembeli_bkp_alamat ?: ($record->alamat ?: '-') }}
                            </td>
                        </tr>
                        <tr>
                            <td class="identity-label">N.P.W.P</td>
                            <td class="identity-value">: {{ $record->pembeli_bkp_npwp ?: '-' }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- Tabel barang + ringkasan -->
        <table class="items-table">
            <colgroup>
                <col style="width: 9%;">
                <col style="width: 33%;">
                <col style="width: 11%;">
                <col style="width: 22%;">
                <col style="width: 25%;">
            </colgroup>
            <thead>
                <tr>
                    <th>No urut</th>
                    <th>Nama Barang Kena Pajak</th>
                    <th>Banyak<br>(LB)</th>
                    <th>Harga Satuan</th>
                    <th>Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($items as $idx => $item)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td class="text-left">{{ $item->nama_barang }}</td>
                        <td class="text-center">{{ number_format($item->qty, 0, ',', '.') }}</td>
                        <td>
                            <div class="money"><span>Rp</span><span>{{ $fmt($item->harga) }}</span></div>
                        </td>
                        <td>
                            <div class="money"><span>Rp.</span><span>{{ $fmt($item->subtotal) }}</span></div>
                        </td>
                    </tr>
                @endforeach

                <tr class="sum-row">
                    <td colspan="2">Harga</td>
                    <td></td>
                    <td></td>
                    <td>
                        <div class="money"><span>Rp.</span><span>{{ $fmt($hargaJual) }}</span></div>
                    </td>
                </tr>
                <tr class="sum-row">
                    <td colspan="2">DPP Nilai Lain</td>
                    <td></td>
                    <td></td>
                    <td>
                        <div class="money"><span>Rp.</span><span>{{ $fmt($dppNilaiLain) }}</span></div>
                    </td>
                </tr>
                <tr class="sum-row">
                    <td colspan="2">PPN {{ $tarifPpn }}%</td>
                    <td></td>
                    <td></td>
                    <td>
                        <div class="money"><span>Rp.</span><span>{{ $fmt($ppnNominal) }}</span></div>
                    </td>
                </tr>
                @if ($ongkir > 0)
                    <tr class="sum-row">
                        <td colspan="2">Ongkos Kirim</td>
                        <td></td>
                        <td></td>
                        <td>
                            <div class="money"><span>Rp.</span><span>{{ $fmt($ongkir) }}</span></div>
                        </td>
                    </tr>
                @endif
                <tr class="sum-row total">
                    <td colspan="2">Total</td>
                    <td></td>
                    <td></td>
                    <td>
                        <div class="money"><span>Rp.</span><span>{{ $fmt($totalInvoice) }}</span></div>
                    </td>
                </tr>
                <tr class="terbilang">
                    <td colspan="5">{{ \App\Http\Controllers\PenjualanCetakController::terbilang($totalInvoice) }}
                        Rupiah</td>
                </tr>
            </tbody>
        </table>

        <!-- Footer -->
        <table class="footer-table">
            <tr>
                <td style="width: 55%;">
                    <div style="margin-bottom: 4px;">Payment to</div>
                    <table class="pay-table">
                        @if ($record->rekeningPerusahaan)
                            <tr>
                                <td style="width: 45px;">{{ $record->rekeningPerusahaan->nama_bank }}</td>
                                <td>: {{ $record->rekeningPerusahaan->no_rekening }}</td>
                            </tr>
                            <tr>
                                <td>An</td>
                                <td>: {{ $record->rekeningPerusahaan->atas_nama }}</td>
                            </tr>
                        @else
                            <tr>
                                <td style="width: 45px;">BCA</td>
                                <td>: 316-539-9999</td>
                            </tr>
                            <tr>
                                <td>An</td>
                                <td>: Eddy Angkawijaya</td>
                            </tr>
                        @endif
                    </table>
                </td>
                <td style="width: 45%; text-align: center;">
                    Malang, {{ $record->tanggal ? $record->tanggal->translatedFormat('d F Y') : date('d F Y') }}
                    <div style="height: 28mm;"></div>
                    <strong>Safira Herditiya Jasmine</strong><br>
                    <span style="font-size: 11px;">Fin & Acc. Mgr</span>
                </td>
            </tr>
        </table>
    </div>
</body>

</html>
