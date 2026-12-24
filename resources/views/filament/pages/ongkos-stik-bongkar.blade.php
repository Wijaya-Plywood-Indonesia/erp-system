<x-filament-panels::page>
    @php
        $rp  = fn ($v) => $v === null ? '-' : number_format($v, 0, ',', '.');
        $dec = fn ($v, $d = 2) => $v === null ? '-' : number_format($v, $d, ',', '.');
        $bongkar = $sisi === 'bongkar';
        $s = $laporan['summary'][$sisi] ?? null;
        $days = collect($laporan['days'] ?? [])->filter(fn ($d) => $d[$sisi] ?? null);
        $cell = 'px-2 py-1 border border-zinc-200 dark:border-zinc-800';
        $headers = $bongkar
            ? ['Tanggal','Kedi','P','L','T','Jenis','KW1','KW2','KW3','KW4','KW5','AF (cm)','Banyak','m³','TTL PKJ','Harga','Ongkos/m³','Mesin','Ongkos mesin','Ongkos/m³ + mesin','Ongkos/lembar','Keterangan']
            : ['Tanggal','P','L','T','Jenis','KW1','KW2','KW3','KW4','KW5','AF (cm)','Banyak','m³','TTL PKJ','Harga','Ongkos/m³','Ongkos/lembar','Keterangan'];
    @endphp

    <div class="p-4 bg-white dark:bg-zinc-900 rounded-lg shadow border border-zinc-200 dark:border-zinc-700">
        {{ $this->form }}
    </div>

    <div class="inline-flex rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1 w-fit">
        @foreach (['stik' => 'Stik', 'bongkar' => 'Bongkar Kedi'] as $key => $label)
            <button type="button" wire:click="$set('sisi', '{{ $key }}')"
                class="px-5 py-2 text-sm font-semibold rounded-md transition
                    {{ $sisi === $key ? 'bg-white dark:bg-zinc-950 text-primary-600 shadow' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($s)
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ([
                ['Hari produksi', $s['hari_produksi'] . ' hari', 'Rata-rata ' . $dec($s['avg_pkj'], 1) . ' pekerja/hari'],
                ['Total volume', $dec($s['total_m3'], 2) . ' m³', $rp($s['total_byk']) . ' lembar'],
                ['Total biaya', 'Rp ' . $rp($s['total_biaya']), $bongkar ? 'Pekerja + mesin kedi' : 'Pekerja'],
                [$bongkar ? 'Rata-rata ongkos/m³ + mesin' : 'Rata-rata ongkos/m³', 'Rp ' . $rp($bongkar ? $s['avg_m3_mesin'] : $s['avg_per_m3']), 'Per lembar: Rp ' . $dec($s['avg_per_lb'], 0)],
            ] as [$judul, $nilai, $ket])
                <div class="p-4 rounded-lg bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 shadow-sm">
                    <div class="text-xs font-medium text-zinc-500">{{ $judul }}</div>
                    <div class="mt-1 text-xl font-bold text-zinc-900 dark:text-zinc-100">{{ $nilai }}</div>
                    <div class="mt-0.5 text-xs text-zinc-500">{{ $ket }}</div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="bg-white dark:bg-zinc-950 rounded-lg shadow border border-zinc-200 dark:border-zinc-800 overflow-hidden">
        <div class="px-4 py-3 bg-zinc-100 dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 flex flex-wrap justify-between gap-2">
            <h2 class="text-sm font-black uppercase tracking-widest text-zinc-800 dark:text-zinc-200">{{ $bongkar ? 'Bongkar Kedi' : 'Stik' }}</h2>
            <span class="text-xs text-zinc-500">
                Tarif pekerja Rp {{ $rp($laporan['tarif']['pekerja'] ?? 0) }}@if ($bongkar) · tarif kedi Rp {{ $rp($laporan['tarif']['kedi'] ?? 0) }}@endif
            </span>
        </div>

        <div class="w-full overflow-x-auto max-h-[70vh]">
            <table class="w-full text-xs border-collapse">
                <thead class="sticky top-0 z-10">
                    <tr class="bg-zinc-800 text-white uppercase text-center">
                        @foreach ($headers as $h)
                            <th class="px-2 py-2 border border-zinc-600 whitespace-nowrap">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>

                <tbody>
                    @forelse ($days as $day)
                        @php
                            $b = $day[$sisi];
                            $baris = max(count($b['rows']), 1);
                            $zebra = $loop->odd ? 'bg-white dark:bg-zinc-950' : 'bg-zinc-50 dark:bg-zinc-900/60';
                        @endphp
                        @foreach ($b['rows'] ?: [null] as $n => $r)
                            <tr class="{{ $zebra }} {{ $n === 0 ? 'border-t-2 border-zinc-300 dark:border-zinc-700' : '' }}">
                                @if ($n === 0)
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} text-center font-semibold whitespace-nowrap align-middle">
                                        {{ \Carbon\Carbon::parse($day['tanggal'])->locale('id')->translatedFormat('d M') }}
                                    </td>
                                @endif

                                @if ($r)
                                    @if ($bongkar)
                                        <td class="{{ $cell }} text-center font-medium whitespace-nowrap">{{ $r['kedi_label'] }}</td>
                                    @endif
                                    <td class="{{ $cell }} text-center">{{ $r['p'] + 0 }}</td>
                                    <td class="{{ $cell }} text-center">{{ $r['l'] + 0 }}</td>
                                    <td class="{{ $cell }} text-center">{{ $r['t'] + 0 }}</td>
                                    <td class="{{ $cell }} text-center uppercase">{{ $r['jenis'] }}</td>
                                    @foreach ([1,2,3,4,5] as $k)
                                        <td class="{{ $cell }} text-right {{ $k === 5 && ! empty($r['kw_lain']) ? 'bg-amber-100 dark:bg-amber-900/40' : '' }}"
                                            @if ($k === 5 && ! empty($r['kw_lain'])) title="KW asli: {{ implode(', ', $r['kw_lain']) }}" @endif>
                                            {{ $r['kw'][$k] ? $rp($r['kw'][$k]) : '' }}
                                        </td>
                                    @endforeach
                                    <td class="{{ $cell }} text-right {{ ($r['af'] ?? 0) > 0 ? 'bg-sky-100 dark:bg-sky-900/40 font-medium' : '' }}">{{ ($r['af'] ?? 0) > 0 ? $rp($r['af']) : '' }}</td>
                                    <td class="{{ $cell }} text-right font-medium">{{ $rp($r['byk']) }}</td>
                                    <td class="{{ $cell }} text-right">{{ $dec($r['m3'], 4) }}</td>
                                @else
                                    <td colspan="{{ $bongkar ? 13 : 12 }}" class="{{ $cell }} text-center text-zinc-400">Tidak ada hasil</td>
                                @endif

                                @if ($n === 0)
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} text-center align-middle">{{ $b['ttl_pkj'] }}</td>
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} text-right align-middle">{{ $rp($b['harga']) }}</td>
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} text-right align-middle">{{ $rp($b['ongkos_per_m3']) }}</td>
                                    @if ($bongkar)
                                        <td rowspan="{{ $baris }}" class="{{ $cell }} text-center align-middle">{{ $b['jml_mesin'] }}</td>
                                        <td rowspan="{{ $baris }}" class="{{ $cell }} text-right align-middle">{{ $rp($b['ongkos_mesin']) }}</td>
                                        <td rowspan="{{ $baris }}" class="{{ $cell }} text-right align-middle font-bold text-primary-600">{{ $rp($b['ongkos_m3_mesin']) }}</td>
                                    @endif
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} text-right align-middle">{{ $dec($b['ongkos_per_lb'], 0) }}</td>
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} align-top min-w-[220px]">
                                        @foreach ($b['kendala'] as $k)
                                            <div class="text-zinc-600 dark:text-zinc-400">• {{ $k }}</div>
                                        @endforeach
                                        @foreach ($b['peringatan'] ?? [] as $w)
                                            <div class="mt-1 text-amber-600 font-medium">⚠ {{ $w }}</div>
                                        @endforeach
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="{{ count($headers) }}" class="py-16 text-center text-zinc-400">
                                Tidak ada produksi {{ $bongkar ? 'bongkar kedi' : 'stik' }} pada bulan ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
