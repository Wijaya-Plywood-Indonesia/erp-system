<x-filament-panels::page>
    @include('filament.pages.partials.ongkos-style')
    @php
        $rp  = fn ($v) => $v === null ? '-' : number_format($v, 0, ',', '.');
        $dec = fn ($v, $d = 2) => $v === null ? '-' : number_format($v, $d, ',', '.');
        $s = $laporan['summary'] ?? null;
        $days = collect($laporan['days'] ?? [])->filter(fn ($d) => $d['blok'] ?? null);
        $cell = 'px-2 py-1 border border-zinc-200 dark:border-zinc-800';
    @endphp

    <div class="p-4 bg-white dark:bg-zinc-900 rounded-lg shadow border border-zinc-200 dark:border-zinc-700">
        {{ $this->form }}
    </div>

    @if ($s)
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ([
                ['Hari turun kayu', $s['hari'] . ' hari', 'Rata-rata ' . $dec($s['avg_pkj'], 1) . ' pekerja/hari'],
                ['Total volume', $dec($s['total_m3'], 1) . ' m³', $rp($s['total_kendaraan']) . ' kendaraan'],
                ['Total biaya', 'Rp ' . $rp($s['total_biaya']), 'Pekerja'],
                ['Rata-rata ongkos/m³', 'Rp ' . $rp($s['avg_per_m3']), 'Tarif pekerja Rp ' . $rp($laporan['tarif']['pekerja'] ?? 0)],
            ] as [$j, $nilai, $ket])
                <div class="p-4 rounded-lg bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 shadow-sm">
                    <div class="text-xs font-medium text-zinc-500">{{ $j }}</div>
                    <div class="mt-1 text-xl font-bold text-zinc-900 dark:text-zinc-100">{{ $nilai }}</div>
                    <div class="mt-0.5 text-xs text-zinc-500">{{ $ket }}</div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="bg-white dark:bg-zinc-950 rounded-lg shadow border border-zinc-200 dark:border-zinc-800 overflow-hidden">
        <div class="px-4 py-3 bg-zinc-100 dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800">
            <h2 class="text-sm font-black uppercase tracking-widest text-zinc-800 dark:text-zinc-200">Turun Kayu</h2>
        </div>

        <div class="w-full overflow-x-auto max-h-[70vh]">
            <table class="w-full text-xs border-collapse">
                <thead class="sticky top-0 z-10">
                    <tr class="bg-zinc-800 text-white uppercase text-center">
                        @foreach (['Tanggal','Kendaraan','Kapasitas (m³)','Jumlah','m³','TTL PKJ','Harga','Ongkos/m³','Keterangan'] as $h)
                            <th class="px-2 py-2 border border-zinc-600 whitespace-nowrap">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($days as $day)
                        @php
                            $b = $day['blok'];
                            $zebra = $loop->odd ? 'og-odd' : 'og-zebra';
                        @endphp
                        @foreach ($b['rows'] as $n => $r)
                            <tr class="{{ $zebra }} {{ $n === 0 ? 'border-t-2 border-zinc-300 dark:border-zinc-700' : '' }}">
                                @if ($n === 0)
                                    <td rowspan="3" class="{{ $cell }} text-center font-semibold whitespace-nowrap align-middle">
                                        {{ \Carbon\Carbon::parse($day['tanggal'])->locale('id')->translatedFormat('d M') }}
                                    </td>
                                @endif
                                <td class="{{ $cell }} text-center font-medium">{{ $r['nama'] }}</td>
                                <td class="{{ $cell }} text-center">{{ $dec($r['kapasitas'], 1) }}</td>
                                <td class="{{ $cell }} text-right">{{ $r['jumlah'] ?: '' }}</td>
                                <td class="{{ $cell }} text-right">{{ $r['jumlah'] ? $dec($r['m3'], 1) : '' }}</td>
                                @if ($n === 0)
                                    <td rowspan="3" class="{{ $cell }} text-center align-middle">{{ $b['ttl_pkj'] }}</td>
                                    <td rowspan="3" class="{{ $cell }} text-right align-middle">{{ $rp($b['harga']) }}</td>
                                    <td rowspan="3" class="{{ $cell }} text-right align-middle font-bold text-primary-600">{{ $rp($b['ongkos_per_m3']) }}</td>
                                    <td rowspan="3" class="{{ $cell }} align-top min-w-[240px]">
                                        @foreach ($b['kendala'] as $k)
                                            <div class="text-zinc-600 dark:text-zinc-400">• {{ $k }}</div>
                                        @endforeach
                                        @foreach ($b['peringatan'] as $w)
                                            <div class="mt-1 text-amber-600 font-medium">⚠ {{ $w }}</div>
                                        @endforeach
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="9" class="py-16 text-center text-zinc-400">Tidak ada data turun kayu pada bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
