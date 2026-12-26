<x-filament-panels::page>
    @include('filament.pages.partials.ongkos-style')
    @php
        $rp  = fn ($v) => $v === null ? '-' : number_format($v, 0, ',', '.');
        $dec = fn ($v, $d = 2) => $v === null ? '-' : number_format($v, $d, ',', '.');
        $judul = ['siku' => 'Pot Aff Siku', 'jelek' => 'Pot Aff Jelek', 'guillotine' => 'Guillotine'];
        $s = $laporan['summary'][$tabel] ?? null;
        $days = collect($laporan['days'] ?? [])->filter(fn ($d) => $d[$tabel] ?? null);
        $cell = 'px-2 py-1 border border-zinc-200 dark:border-zinc-800';
        $kolomJumlah = ['siku' => 'Byk', 'jelek' => 'KW4', 'guillotine' => 'KW3'][$tabel];
    @endphp

    <div class="p-4 bg-white dark:bg-zinc-900 rounded-lg shadow border border-zinc-200 dark:border-zinc-700">
        {{ $this->form }}
    </div>

    <div class="inline-flex rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1 w-fit">
        @foreach ($judul as $key => $label)
            <button type="button" wire:click="$set('tabel', '{{ $key }}')"
                class="px-5 py-2 text-sm font-semibold rounded-md transition
                    {{ $tabel === $key ? 'bg-white dark:bg-zinc-950 text-primary-600 shadow' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($s)
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ([
                ['Hari produksi', $s['hari_produksi'] . ' hari', 'Rata-rata ' . $dec($s['avg_pkj'], 1) . ' pekerja/hari'],
                ['Total volume', $dec($s['total_m3'], 2) . ' m³', $rp($s['total_byk']) . ' ' . strtolower($kolomJumlah)],
                ['Total biaya', 'Rp ' . $rp($s['total_biaya']), 'Pekerja'],
                ['Rata-rata ongkos/m³', 'Rp ' . $rp($s['avg_per_m3']), 'Per satuan: Rp ' . $dec($s['avg_per_lb'], 0)],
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
        <div class="px-4 py-3 bg-zinc-100 dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 flex flex-wrap justify-between gap-2">
            <h2 class="text-sm font-black uppercase tracking-widest text-zinc-800 dark:text-zinc-200">{{ $judul[$tabel] }}</h2>
            <span class="text-xs text-zinc-500">Tarif pekerja Rp {{ $rp($laporan['tarif']['pekerja'] ?? 0) }}</span>
        </div>

        <div class="w-full overflow-x-auto max-h-[70vh]">
            <table class="w-full text-xs border-collapse">
                <thead class="sticky top-0 z-10">
                    <tr class="bg-zinc-800 text-white uppercase text-center">
                        @foreach (['Tanggal','P','L','T','Jenis',$kolomJumlah,'m³','TTL PKJ','Harga','Ongkos/m³','Ongkos/satuan','Keterangan'] as $h)
                            <th class="px-2 py-2 border border-zinc-600 whitespace-nowrap">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($days as $day)
                        @php
                            $b = $day[$tabel];
                            $baris = max(count($b['rows']), 1);
                            $zebra = $loop->odd ? 'og-odd' : 'og-zebra';
                        @endphp
                        @foreach ($b['rows'] ?: [null] as $n => $r)
                            <tr class="{{ $zebra }} {{ $n === 0 ? 'border-t-2 border-zinc-300 dark:border-zinc-700' : '' }}">
                                @if ($n === 0)
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} text-center font-semibold whitespace-nowrap align-middle">
                                        {{ \Carbon\Carbon::parse($day['tanggal'])->locale('id')->translatedFormat('d M') }}
                                    </td>
                                @endif
                                @if ($r)
                                    <td class="{{ $cell }} text-center">{{ $r['p'] + 0 }}</td>
                                    <td class="{{ $cell }} text-center">{{ $r['l'] + 0 }}</td>
                                    <td class="{{ $cell }} text-center">{{ $r['t'] + 0 }}</td>
                                    <td class="{{ $cell }} text-center uppercase">{{ $r['jenis'] }}</td>
                                    <td class="{{ $cell }} text-right font-medium">{{ $rp($r['jumlah']) }}</td>
                                    <td class="{{ $cell }} text-right">{{ $dec($r['m3'], 4) }}</td>
                                @else
                                    <td colspan="6" class="{{ $cell }} text-center text-zinc-400">Tidak ada hasil</td>
                                @endif
                                @if ($n === 0)
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} text-center align-middle">{{ $b['ttl_pkj'] }}</td>
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} text-right align-middle">{{ $rp($b['harga']) }}</td>
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} text-right align-middle font-bold text-primary-600">{{ $rp($b['ongkos_per_m3']) }}</td>
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} text-right align-middle">{{ $dec($b['ongkos_per_lb'], 0) }}</td>
                                    <td rowspan="{{ $baris }}" class="{{ $cell }} align-top min-w-[200px]">
                                        @foreach ($b['kendala'] as $k)
                                            <div class="text-zinc-600 dark:text-zinc-400">• {{ $k }}</div>
                                        @endforeach
                                        @if ($b['overflow'] > 0)
                                            <div class="mt-1 text-amber-600 font-medium">⚠ Ada {{ $b['overflow'] }} ukuran lain yang tidak muat di Excel (maks 10 baris/hari).</div>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="12" class="py-16 text-center text-zinc-400">Tidak ada produksi {{ strtolower($judul[$tabel]) }} pada bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
