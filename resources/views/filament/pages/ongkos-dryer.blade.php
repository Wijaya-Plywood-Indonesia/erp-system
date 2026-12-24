<x-filament-panels::page>
    @php
        $rp  = fn ($v) => $v === null ? '-' : number_format($v, 0, ',', '.');
        $dec = fn ($v, $d = 2) => $v === null ? '-' : number_format($v, $d, ',', '.');
        $s   = $laporan['summary'][$shift] ?? null;
        $days = collect($laporan['days'] ?? [])->filter(fn ($d) => $d[$shift] ?? null);
    @endphp

    {{-- Filter periode --}}
    <div class="p-4 bg-white dark:bg-zinc-900 rounded-lg shadow border border-zinc-200 dark:border-zinc-700">
        {{ $this->form }}
    </div>

    {{-- Pilih shift --}}
    <div class="inline-flex rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1 w-fit">
        @foreach (['pagi' => 'Dryer Pagi', 'malam' => 'Dryer Malam'] as $key => $label)
            <button type="button" wire:click="$set('shift', '{{ $key }}')"
                class="px-5 py-2 text-sm font-semibold rounded-md transition
                    {{ $shift === $key
                        ? 'bg-white dark:bg-zinc-950 text-primary-600 shadow'
                        : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- Ringkasan bulanan --}}
    @if ($s)
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ([
                ['Hari produksi', $s['hari_produksi'] . ' hari', 'Rata-rata ' . $dec($s['avg_pkj'], 1) . ' pekerja/hari'],
                ['Total volume', $dec($s['total_m3'], 2) . ' m³', $rp($s['total_byk']) . ' lembar'],
                ['Total biaya', 'Rp ' . $rp($s['total_biaya']), 'Pekerja + mesin'],
                ['Rata-rata ongkos/m³ + mesin', 'Rp ' . $rp($s['avg_m3_mesin']), 'Per lembar: Rp ' . $dec($s['avg_per_lb'], 0)],
            ] as [$judul, $nilai, $ket])
                <div class="p-4 rounded-lg bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 shadow-sm">
                    <div class="text-xs font-medium text-zinc-500">{{ $judul }}</div>
                    <div class="mt-1 text-xl font-bold text-zinc-900 dark:text-zinc-100">{{ $nilai }}</div>
                    <div class="mt-0.5 text-xs text-zinc-500">{{ $ket }}</div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Tabel harian --}}
    <div class="bg-white dark:bg-zinc-950 rounded-lg shadow border border-zinc-200 dark:border-zinc-800 overflow-hidden">
        <div class="px-4 py-3 bg-zinc-100 dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 flex flex-wrap justify-between gap-2">
            <h2 class="text-sm font-black uppercase tracking-widest text-zinc-800 dark:text-zinc-200">
                Dryer {{ $shift === 'pagi' ? 'Pagi' : 'Malam' }}
            </h2>
            <span class="text-xs text-zinc-500">
                Tarif pekerja Rp {{ $rp($laporan['tarif']['pekerja'] ?? 0) }} · tarif mesin Rp {{ $rp($laporan['tarif']['mesin'] ?? 0) }}
            </span>
        </div>

        <div class="w-full overflow-x-auto max-h-[70vh]">
            <table class="w-full text-xs border-collapse">
                <thead class="sticky top-0 z-10">
                    <tr class="bg-zinc-800 text-white uppercase text-center">
                        @foreach (['Tanggal','P','L','T','Jenis','KW1','KW2','KW3','KW4','AF (cm)','Banyak','m³','TTL PKJ','Harga','Ongkos/m³','Mesin','Ongkos mesin','Ongkos/m³ + mesin','Ongkos/lembar','Keterangan'] as $h)
                            <th class="px-2 py-2 border border-zinc-600 whitespace-nowrap">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>

                <tbody>
                    @forelse ($days as $i => $day)
                        @php
                            $b = $day[$shift];
                            $baris = max(count($b['rows']), 1);
                            $zebra = $loop->odd ? 'bg-white dark:bg-zinc-950' : 'bg-zinc-50 dark:bg-zinc-900/60';
                        @endphp
                        @foreach ($b['rows'] ?: [null] as $n => $r)
                            <tr class="{{ $zebra }} {{ $n === 0 ? 'border-t-2 border-zinc-300 dark:border-zinc-700' : '' }}">
                                @if ($n === 0)
                                    <td rowspan="{{ $baris }}" class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-center font-semibold whitespace-nowrap align-middle">
                                        {{ \Carbon\Carbon::parse($day['tanggal'])->locale('id')->translatedFormat('d M') }}
                                    </td>
                                @endif

                                @if ($r)
                                    <td class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-center">{{ $r['p'] + 0 }}</td>
                                    <td class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-center">{{ $r['l'] + 0 }}</td>
                                    <td class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-center">{{ $r['t'] + 0 }}</td>
                                    <td class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-center uppercase">{{ $r['jenis'] }}</td>
                                    @foreach ([1,2,3,4] as $k)
                                        <td class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-right">{{ $r['kw'][$k] ? $rp($r['kw'][$k]) : '' }}</td>
                                    @endforeach
                                    <td class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-right {{ ($r['af'] ?? 0) > 0 ? 'bg-sky-100 dark:bg-sky-900/40 font-medium' : '' }}">{{ ($r['af'] ?? 0) > 0 ? $rp($r['af']) : '' }}</td>
                                    <td class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-right font-medium">{{ $rp($r['byk']) }}</td>
                                    <td class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-right">{{ $dec($r['m3'], 4) }}</td>
                                @else
                                    <td colspan="11" class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-center text-zinc-400">Tidak ada hasil</td>
                                @endif

                                @if ($n === 0)
                                    <td rowspan="{{ $baris }}" class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-center align-middle">{{ $b['ttl_pkj'] }}</td>
                                    <td rowspan="{{ $baris }}" class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-right align-middle">{{ $rp($b['harga']) }}</td>
                                    <td rowspan="{{ $baris }}" class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-right align-middle">{{ $rp($b['ongkos_per_m3']) }}</td>
                                    <td rowspan="{{ $baris }}" class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-center align-middle">{{ $b['jml_mesin'] }}</td>
                                    <td rowspan="{{ $baris }}" class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-right align-middle">{{ $rp($b['ongkos_mesin']) }}</td>
                                    <td rowspan="{{ $baris }}" class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-right align-middle font-bold text-primary-600">{{ $rp($b['ongkos_m3_mesin']) }}</td>
                                    <td rowspan="{{ $baris }}" class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 text-right align-middle">{{ $dec($b['ongkos_per_lb'], 0) }}</td>
                                    <td rowspan="{{ $baris }}" class="px-2 py-1 border border-zinc-200 dark:border-zinc-800 align-top min-w-[220px]">
                                        @foreach ($b['kendala'] as $k)
                                            <div class="text-zinc-600 dark:text-zinc-400">• {{ $k }}</div>
                                        @endforeach
                                        @foreach ($b['peringatan'] ?? [] as $w)
                                            <div class="mt-1 text-amber-600 font-medium">⚠ {{ $w }}</div>
                                        @endforeach
                                        @if ($b['overflow'] > 0)
                                            <div class="mt-1 text-amber-600 font-medium">
                                                ⚠ Ada {{ $b['overflow'] }} ukuran lain yang tidak muat di Excel (maks 6 baris/hari).
                                            </div>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="20" class="py-16 text-center text-zinc-400">
                                Tidak ada produksi dryer {{ $shift }} pada bulan ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>

                @if ($s && $days->isNotEmpty())
                    <tfoot>
                        <tr class="bg-zinc-100 dark:bg-zinc-900 font-bold border-t-2 border-zinc-400">
                            <td class="px-2 py-2 border border-zinc-300 dark:border-zinc-700 text-center" colspan="10">Total / rata-rata</td>
                            <td class="px-2 py-2 border border-zinc-300 dark:border-zinc-700 text-right">{{ $rp($s['total_byk']) }}</td>
                            <td class="px-2 py-2 border border-zinc-300 dark:border-zinc-700 text-right">{{ $dec($s['total_m3'], 4) }}</td>
                            <td class="px-2 py-2 border border-zinc-300 dark:border-zinc-700 text-center">{{ $dec($s['avg_pkj'], 1) }}</td>
                            <td class="px-2 py-2 border border-zinc-300 dark:border-zinc-700"></td>
                            <td class="px-2 py-2 border border-zinc-300 dark:border-zinc-700 text-right">{{ $rp($s['avg_per_m3']) }}</td>
                            <td class="px-2 py-2 border border-zinc-300 dark:border-zinc-700" colspan="2"></td>
                            <td class="px-2 py-2 border border-zinc-300 dark:border-zinc-700 text-right text-primary-600">{{ $rp($s['avg_m3_mesin']) }}</td>
                            <td class="px-2 py-2 border border-zinc-300 dark:border-zinc-700 text-right">{{ $dec($s['avg_per_lb'], 0) }}</td>
                            <td class="px-2 py-2 border border-zinc-300 dark:border-zinc-700"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</x-filament-panels::page>
