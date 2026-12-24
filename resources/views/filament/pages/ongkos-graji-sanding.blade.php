<x-filament-panels::page>
    @include('filament.pages.partials.ongkos-style')
    @php
        $rp = fn ($v, $d = 0) => $v === null ? '-' : number_format($v, $d, ',', '.');
        $data = $laporan[$tab] ?? ['blok' => [], 'summary' => null];
        $s = $data['summary'];
        $isGraji = str_starts_with($tab, 'graji');
        $c = 'px-2 py-1 border border-zinc-300 dark:border-zinc-700 whitespace-nowrap';
    @endphp

    <div class="p-4 bg-white dark:bg-zinc-900 rounded-lg shadow border border-zinc-200 dark:border-zinc-700">
        {{ $this->form }}
    </div>

    <div class="inline-flex flex-wrap rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1 w-fit">
        @foreach (\App\Filament\Pages\OngkosGrajiSanding::BAGIAN as $key => $label)
            <button type="button" wire:click="gantiTab('{{ $key }}')"
                class="px-5 py-2 text-sm font-semibold rounded-md {{ $tab === $key ? 'bg-white dark:bg-zinc-950 text-primary-600 shadow' : 'text-zinc-500' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($s)
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ([
                ['Volume', $rp($s['m3'], 3) . ' m³', $rp($s['byk']) . ' lembar, ' . $s['hari'] . ' hari'],
                ['Rata-rata ongkos/m³', 'Rp ' . $rp($s['per_m3']), 'Pekerja ' . $rp($s['pkj'], 2) . ' orang'],
                ['Ongkos/m³ + mesin', 'Rp ' . $rp($s['per_m3_mesin']), 'Termasuk ongkos mesin'],
                ['Ongkos/lembar', 'Rp ' . $rp($s['per_lb']), 'Tanpa ongkos mesin'],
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
                    @foreach (['Tanggal', 'Mesin', 'p', 'l', 't', 'jenis', 'byk', 'm³', 'TTL PKJ', 'HARGA', 'ONGKOS/M3', 'ONGKOS/LB', 'ONGKOS MESIN', 'ONGKOS/M3 + MESIN'] as $h)
                        <th class="{{ $c }}">{{ $h }}</th>
                    @endforeach
                    @if ($isGraji)
                        <th class="{{ $c }}">PEGAWAI / KETERANGAN</th>
                    @endif
                </tr>
            </thead>
            @forelse (collect($data['blok'])->groupBy('tanggal') as $tanggal => $daftar)
                {{-- Satu tanggal = satu kelompok, tanggalnya ditulis sekali --}}
                @php $tinggi = $daftar->sum(fn ($x) => max(count($x['rows']), 1) + 1); @endphp
                <tbody class="border-t-4 border-zinc-500">
                    @foreach ($daftar as $b)
                        @php
                            $rows = $b['rows'] ?: [null]; $n = count($rows);
                            $tanggalDiSini = $loop->first;
                        @endphp
                        @foreach ($rows as $i => $r)
                            <tr>
                                @if ($tanggalDiSini && $i === 0)
                                    <td rowspan="{{ $tinggi }}" class="{{ $c }} font-semibold">{{ \Carbon\Carbon::parse($tanggal)->format('d/m/Y') }}</td>
                                @endif
                                @if ($i === 0)
                                    <td rowspan="{{ $n }}" class="{{ $c }}">{{ $b['mesin'] }}</td>
                                @endif
                                <td class="{{ $c }} text-center">{{ $r ? $r['p'] + 0 : '' }}</td>
                                <td class="{{ $c }} text-center">{{ $r ? $r['l'] + 0 : '' }}</td>
                                <td class="{{ $c }} text-center">{{ $r ? $r['t'] + 0 : '' }}</td>
                                <td class="{{ $c }}">{{ $r['jenis'] ?? '' }}</td>
                                <td class="{{ $c }} text-right">{{ $r ? $rp($r['byk']) : '' }}</td>
                                <td class="{{ $c }} text-right">{{ $r ? $rp($r['m3'], 3) : '' }}</td>
                                @if ($i === 0)
                                    @foreach (['pkj', 'harga', 'per_m3', 'per_lb', 'ongkos_mesin', 'per_m3_mesin'] as $k)
                                        <td rowspan="{{ $n }}" class="{{ $c }} text-right font-semibold">{{ $rp($b[$k]) }}</td>
                                    @endforeach
                                    @if ($isGraji)
                                        <td rowspan="{{ $n + 1 }}" class="px-2 py-1 border border-zinc-300 dark:border-zinc-700 align-top" style="min-width:220px;">
                                            @foreach ($b['pegawai'] as $p)
                                                <div>{{ $p['nama'] }}@if ($p['ket'] !== '') <span class="text-zinc-500">({{ $p['ket'] }})</span>@endif</div>
                                            @endforeach
                                            @foreach ($b['kendala'] as $k)
                                                <div class="mt-2 text-zinc-600 dark:text-zinc-400">{{ $k }}</div>
                                            @endforeach
                                        </td>
                                    @endif
                                @endif
                            </tr>
                        @endforeach
                        <tr class="og-total font-semibold">
                            <td colspan="5" class="{{ $c }} text-right">Total</td>
                            <td class="{{ $c }} text-right">{{ $rp($b['byk']) }}</td>
                            <td class="{{ $c }} text-right">{{ $rp($b['m3'], 3) }}</td>
                            <td colspan="6" class="px-2 py-1 border border-zinc-300 dark:border-zinc-700 font-normal">
                                {{ $isGraji ? '' : implode(' • ', $b['kendala']) }}
                                @foreach ($b['peringatan'] as $w)
                                    <span class="ml-2 text-amber-600">⚠ {{ $w }}</span>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody><tr><td colspan="{{ $isGraji ? 15 : 14 }}" class="py-16 text-center text-zinc-400">Tidak ada produksi pada periode ini.</td></tr></tbody>
            @endforelse
        </table>
    </div>
</x-filament-panels::page>
