<x-filament-panels::page>
    @include('filament.pages.partials.ongkos-style')
    @php
        $rp = fn ($v, $d = 0) => $v === null ? '-' : number_format($v, $d, ',', '.');
        $s = $laporan['summary'] ?? null;
        $c = 'px-2 py-0.5 border border-zinc-300 dark:border-zinc-700 whitespace-nowrap';
    @endphp

    <div class="p-4 bg-white dark:bg-zinc-900 rounded-lg shadow border border-zinc-200 dark:border-zinc-700">
        {{ $this->form }}
    </div>

    @if ($s)
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ([
                ['Volume', $rp($s['m3'], 3) . ' m³', $rp($s['byk']) . ' lembar, ' . $s['hari'] . ' hari'],
                ['Total biaya', 'Rp ' . $rp($s['total']), 'Rata-rata ' . $rp($s['pkj'], 2) . ' pekerja/hari'],
                ['Rata-rata harga/m³', 'Rp ' . $rp($s['per_m3']), 'Tanpa bahan: Rp ' . $rp($s['tnp_bahan'])],
                ['Rata-rata harga/lembar', 'Rp ' . $rp($s['per_lb']), 'Ongkos dg bahan: Rp ' . $rp($s['dg_bahan']) . '/m³'],
            ] as [$judul, $nilai, $ket])
                <div class="p-4 rounded-lg bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700">
                    <div class="text-xs text-zinc-500">{{ $judul }}</div>
                    <div class="mt-1 text-xl font-bold">{{ $nilai }}</div>
                    <div class="text-xs text-zinc-500">{{ $ket }}</div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="bg-white dark:bg-zinc-950 rounded-lg shadow border border-zinc-200 dark:border-zinc-800 overflow-auto max-h-[75vh]">
        <table class="w-full text-xs border-collapse">
            <thead class="sticky top-0 bg-zinc-800 text-white">
                <tr>
                    @foreach (['Tgl', 'BAHAN', 'BANYAK', 'HARGA', 'TOTAL', 'p', 'l', 't', 'byk', 'jenis', 'kubikasi', 'ongkos tnp bhn', 'ongkos dg bhn', 'HARGA/M3 DENGAN PKJ', 'HARGA/LB DENGAN PKJ', 'PEGAWAI / KETERANGAN'] as $h)
                        <th class="{{ $c }}">{{ $h }}</th>
                    @endforeach
                </tr>
            </thead>
            @forelse ($laporan['blok'] ?? [] as $b)
                @php $n = max(count($b['baris']), count($b['rows'])); @endphp
                <tbody class="border-t-4 border-zinc-500">
                    @for ($i = 0; $i < $n; $i++)
                        @php $x = $b['baris'][$i] ?? null; $r = $b['rows'][$i] ?? null; @endphp
                        <tr>
                            @if ($i === 0)
                                <td rowspan="{{ $n + 1 }}" class="{{ $c }} font-semibold text-center">{{ \Carbon\Carbon::parse($b['tanggal'])->format('d/m/Y') }}</td>
                            @endif
                            <td class="{{ $c }}">{{ $x['label'] ?? '' }}</td>
                            <td class="{{ $c }} text-right">{{ $x && $x['qty'] ? $rp($x['qty'], $x['qty'] == floor($x['qty']) ? 0 : 2) : '' }}</td>
                            <td class="{{ $c }} text-right text-red-600">{{ $x ? $rp($x['harga']) : '' }}</td>
                            <td class="{{ $c }} text-right">{{ $x ? $rp($x['total']) : '' }}</td>
                            <td class="{{ $c }} text-center">{{ $r ? $r['p'] + 0 : '' }}</td>
                            <td class="{{ $c }} text-center">{{ $r ? $r['l'] + 0 : '' }}</td>
                            <td class="{{ $c }} text-center">{{ $r ? $r['t'] + 0 : '' }}</td>
                            <td class="{{ $c }} text-right">{{ $r ? $rp($r['byk']) : '' }}</td>
                            <td class="{{ $c }}">{{ $r['jenis'] ?? '' }}</td>
                            <td class="{{ $c }} text-right">{{ $r ? $rp($r['m3'], 4) : '' }}</td>
                            @if ($i === 0)
                                @foreach (['tnp_bahan', 'dg_bahan', 'per_m3', 'per_lb'] as $k)
                                    <td rowspan="{{ $n }}" class="{{ $c }} text-center font-bold og-yellow">{{ $rp($b[$k]) }}</td>
                                @endforeach
                                <td rowspan="{{ $n + 1 }}" class="px-2 py-1 border border-zinc-300 dark:border-zinc-700 align-top" style="min-width:240px;">
                                    @foreach ($b['pegawai'] as $p)
                                        <div>{{ $p['nama'] }}@if ($p['ket'] !== '') <span class="text-zinc-500">({{ $p['ket'] }})</span>@endif</div>
                                    @endforeach
                                    @foreach ($b['keterangan'] as $k)
                                        <div class="mt-2 text-zinc-600 dark:text-zinc-400">{{ $k }}</div>
                                    @endforeach
                                    @foreach ($b['peringatan'] as $w)
                                        <div class="mt-2 text-amber-600" style="white-space:normal;">⚠ {{ $w }}</div>
                                    @endforeach
                                </td>
                            @endif
                        </tr>
                    @endfor
                    <tr class="og-yellow-strong font-bold">
                        <td colspan="3" class="{{ $c }}">TOTAL :</td>
                        <td class="{{ $c }} text-right">{{ $rp($b['total']) }}</td>
                        <td colspan="3" class="{{ $c }}"></td>
                        <td class="{{ $c }} text-right">{{ $rp($b['byk']) }}</td>
                        <td class="{{ $c }}"></td>
                        <td class="{{ $c }} text-right">{{ $rp($b['m3'], 4) }}</td>
                        <td colspan="4" class="{{ $c }}"></td>
                    </tr>
                </tbody>
            @empty
                <tbody><tr><td colspan="16" class="py-16 text-center text-zinc-400">Tidak ada produksi pada periode ini.</td></tr></tbody>
            @endforelse
        </table>
    </div>
</x-filament-panels::page>
