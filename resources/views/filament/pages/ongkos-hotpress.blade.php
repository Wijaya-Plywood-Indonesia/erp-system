<x-filament-panels::page>
    @php
        $rp  = fn ($v) => $v === null ? '-' : number_format($v, 0, ',', '.');
        $dec = fn ($v, $d = 2) => $v === null ? '-' : number_format($v, $d, ',', '.');
        $s = $laporan['summary'] ?? null;
        $days = collect($laporan['days'] ?? [])->filter(fn ($d) => $d['blok'] ?? null);
        $cell = 'px-2 py-0.5 border border-zinc-300 dark:border-zinc-700 whitespace-nowrap';
        $Map = \App\Filament\Pages\OngkosHotpress\Transformers\OngkosHotpressDataMap::class;
        // baris bahan di dalam blok (sama dengan Excel): 0-14 bahan, 15 Total Bahan, 16-18 biaya, 19 total biaya lain, 20 TOTAL
        $labelBaris = array_fill(0, 15, '');
        foreach ($Map::BAHAN as $lb => [$off, $def]) { $labelBaris[$off] = $lb; }
        $labelBaris[9] = 'Bahan Dempul :';
        $labelBaris = array_merge($labelBaris, ['Total Bahan', 'Penyusutan (mesin)', 'Bulanan', 'Pekerja', 'Total biaya lain', 'TOTAL :']);
        $tarif = $laporan['tarif'] ?? [];
        $hargaBahan = $laporan['harga_bahan'] ?? [];
    @endphp

    <div class="p-4 bg-white dark:bg-zinc-900 rounded-lg shadow border border-zinc-200 dark:border-zinc-700">
        {{ $this->form }}
    </div>

    <div class="inline-flex rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1 w-fit">
        @foreach (['pagi' => 'Hotpress Pagi', 'malam' => 'Hotpress Malam'] as $key => $label)
            <button type="button" wire:click="gantiShift('{{ $key }}')"
                class="px-5 py-2 text-sm font-semibold rounded-md transition
                    {{ $shift === $key ? 'bg-white dark:bg-zinc-950 text-primary-600 shadow' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($s)
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ([
                ['Hari produksi', $s['hari'] . ' hari', 'Rata-rata ' . $dec($s['avg_pkj'], 1) . ' pekerja/hari'],
                ['Total volume', $dec($s['total_m3'], 2) . ' m³', $rp($s['total_byk']) . ' lembar'],
                ['Total biaya', 'Rp ' . $rp($s['total_biaya']), 'Bahan + mesin + pekerja'],
                ['Rata-rata harga/m³', 'Rp ' . $rp($s['avg_per_m3']), 'Per lembar: Rp ' . $dec($s['avg_per_lb'], 0)],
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
            <h2 class="text-sm font-black uppercase tracking-widest text-zinc-800 dark:text-zinc-200">Hotpress {{ $shift === 'malam' ? 'Malam' : 'Pagi' }}</h2>
            <span class="text-xs text-zinc-500">Hanya hari yang ada produksinya · susunan sama dengan Excel</span>
        </div>

        <div class="w-full overflow-auto max-h-[75vh]">
            <table class="w-full text-xs border-collapse">
                <thead class="sticky top-0 z-10">
                    <tr class="bg-zinc-800 text-white text-center">
                        <th class="{{ $cell }}">Tgl</th>
                        <th class="{{ $cell }}">BAHAN</th>
                        <th class="{{ $cell }}">BANYAK</th>
                        <th class="{{ $cell }}">HARGA</th>
                        <th class="{{ $cell }}">TOTAL</th>
                        <th class="{{ $cell }}">p</th>
                        <th class="{{ $cell }}">l</th>
                        <th class="{{ $cell }}">t</th>
                        <th class="{{ $cell }}">byk</th>
                        <th class="{{ $cell }}">jenis</th>
                        <th class="{{ $cell }}">kubikasi</th>
                        <th class="{{ $cell }} bg-yellow-300 text-zinc-900">ongkos tnp bhn</th>
                        <th class="{{ $cell }} bg-yellow-300 text-zinc-900">ongkos dg bhn</th>
                        <th class="{{ $cell }} bg-yellow-300 text-zinc-900">HARGA/M3 DENGAN PKJ</th>
                        <th class="{{ $cell }} bg-yellow-300 text-zinc-900">HARGA/LB DENGAN PKJ</th>
                    </tr>
                </thead>

                @forelse ($days as $day)
                    @php $b = $day['blok']; @endphp
                    <tbody class="border-t-4 border-zinc-500">
                        @for ($i = 0; $i < 21; $i++)
                            @php
                                $label = $labelBaris[$i];
                                $isBahan = $i < 15 && $i !== 9;
                                $isHeaderDempul = $i === 9;
                                $qty = $isBahan ? ($b['bahan'][$label] ?? null) : null;
                                $hrg = $isBahan ? ($hargaBahan[$label] ?? null) : null;
                                $tot = $isBahan && $qty ? $qty * $hrg : null;
                                $ringkasBiaya = in_array($i, [15, 19, 20]);
                                // kolom BANYAK/HARGA/TOTAL baris 15-20
                                $banyak = match ($i) { 16 => $b['jml_mesin'], 17 => $b['jml_bulanan'], 18 => $b['ttl_pkj'], default => $qty };
                                $harga = match ($i) { 16 => $tarif['penyusutan'] ?? null, 17 => $tarif['bulanan'] ?? null, 18 => $tarif['pekerja'] ?? null, default => $hrg };
                                $total = match ($i) {
                                    15 => $b['total_bahan'], 16 => $b['penyusutan'], 17 => $b['bulanan'], 18 => $b['pekerja'],
                                    19 => $b['total_lain'], 20 => $b['total'], default => $tot,
                                };
                                $rowBg = $i >= 15 ? 'bg-orange-100 dark:bg-orange-950/40 font-semibold' : '';
                                $r = $i < 20 ? ($b['rows'][$i] ?? null) : null;
                            @endphp
                            <tr class="{{ $i === 20 ? 'bg-yellow-200 dark:bg-yellow-900/50 font-bold' : '' }}">
                                @if ($i === 0)
                                    <td rowspan="21" class="{{ $cell }} text-center font-semibold align-middle bg-sky-100 dark:bg-sky-950/40">
                                        {{ \Carbon\Carbon::parse($day['tanggal'])->format('d/m/Y') }}
                                    </td>
                                @endif

                                <td class="{{ $cell }} {{ $rowBg }} {{ $isHeaderDempul ? 'font-bold' : '' }}">{{ $label }}</td>
                                <td class="{{ $cell }} text-right {{ $rowBg }} {{ $isBahan ? 'bg-sky-100 dark:bg-sky-950/40' : '' }}">{{ $banyak ? $dec($banyak, ($banyak == floor($banyak) ? 0 : 2)) : '' }}</td>
                                <td class="{{ $cell }} text-right text-red-600 {{ $rowBg }}">{{ $harga !== null && $i !== 15 && $i < 19 ? ($i >= 16 ? $rp($harga) : $dec($harga, ($harga == floor($harga) ? 0 : 3))) : '' }}</td>
                                <td class="{{ $cell }} text-right {{ $rowBg }}">{{ $total ? $rp($total) : ($i >= 15 ? $rp($total) : '') }}</td>

                                @if ($i < 20)
                                    <td class="{{ $cell }} text-center bg-sky-100 dark:bg-sky-950/40">{{ $r ? $r['p'] + 0 : '' }}</td>
                                    <td class="{{ $cell }} text-center bg-sky-100 dark:bg-sky-950/40">{{ $r ? $r['l'] + 0 : '' }}</td>
                                    <td class="{{ $cell }} text-center bg-sky-100 dark:bg-sky-950/40">{{ $r ? $r['t'] + 0 : '' }}</td>
                                    <td class="{{ $cell }} text-right bg-sky-100 dark:bg-sky-950/40">{{ $r ? $rp($r['byk']) : '' }}</td>
                                    <td class="{{ $cell }} bg-sky-100 dark:bg-sky-950/40">{{ $r['jenis'] ?? '' }}</td>
                                    <td class="{{ $cell }} text-right">{{ $r ? $dec($r['m3'], 4) : '' }}</td>
                                @else
                                    <td class="{{ $cell }}"></td><td class="{{ $cell }}"></td><td class="{{ $cell }}"></td>
                                    <td class="{{ $cell }} text-right">{{ $rp($b['byk']) }}</td>
                                    <td class="{{ $cell }}"></td>
                                    <td class="{{ $cell }} text-right">{{ $dec($b['m3'], 4) }}</td>
                                @endif

                                @if ($i === 0)
                                    <td rowspan="20" class="{{ $cell }} text-center font-bold align-middle bg-yellow-100 dark:bg-yellow-900/30">{{ $rp($b['ongkos_tnp_bahan']) }}</td>
                                    <td rowspan="20" class="{{ $cell }} text-center font-bold align-middle bg-yellow-100 dark:bg-yellow-900/30">{{ $rp($b['ongkos_dg_bahan']) }}</td>
                                    <td rowspan="20" class="{{ $cell }} text-center font-bold align-middle bg-yellow-100 dark:bg-yellow-900/30 text-primary-600">{{ $rp($b['harga_per_m3']) }}</td>
                                    <td rowspan="20" class="{{ $cell }} text-center font-bold align-middle bg-yellow-100 dark:bg-yellow-900/30">{{ $rp($b['harga_per_lb']) }}</td>
                                @elseif ($i === 20)
                                    <td class="{{ $cell }}"></td><td class="{{ $cell }}"></td><td class="{{ $cell }}"></td><td class="{{ $cell }}"></td>
                                @endif
                            </tr>
                        @endfor

                        @if (! empty($b['kendala']) || ! empty($b['peringatan']))
                            <tr>
                                <td></td>
                                <td colspan="14" class="px-3 py-1 border border-zinc-300 dark:border-zinc-700 text-xs">
                                    @foreach ($b['kendala'] as $k)
                                        <span class="mr-4 text-zinc-600 dark:text-zinc-400">• {{ $k }}</span>
                                    @endforeach
                                    @foreach ($b['peringatan'] as $w)
                                        <span class="mr-4 text-amber-600 font-medium">⚠ {{ $w }}</span>
                                    @endforeach
                                </td>
                            </tr>
                        @endif
                    </tbody>
                @empty
                    <tbody><tr><td colspan="15" class="py-16 text-center text-zinc-400">Tidak ada produksi hotpress pada periode ini.</td></tr></tbody>
                @endforelse
            </table>
        </div>
    </div>
    {{-- Sumber harga bahan: supaya mudah dicek dengan menu Bahan Penolong Produksi --}}
    @if (! empty($laporan['harga_info']))
        <div class="bg-white dark:bg-zinc-950 rounded-lg shadow border border-zinc-200 dark:border-zinc-800 overflow-hidden">
            <div class="px-4 py-3 bg-zinc-100 dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800">
                <h2 class="text-sm font-black uppercase tracking-widest text-zinc-800 dark:text-zinc-200">Harga bahan yang dipakai</h2>
                <p class="text-xs text-zinc-500 mt-1">Dari menu Bahan Penolong Produksi (kategori Hot Press). Bila nama bahan tidak ada di sana, dipakai harga Master Excel.</p>
            </div>
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-zinc-800 text-white text-center">
                        <th class="px-3 py-1 border border-zinc-600 text-left">Bahan (di Excel)</th>
                        <th class="px-3 py-1 border border-zinc-600">Harga dipakai</th>
                        <th class="px-3 py-1 border border-zinc-600">Sumber</th>
                        <th class="px-3 py-1 border border-zinc-600 text-left">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($laporan['harga_info'] as $nama => $info)
                        <tr class="{{ $loop->odd ? '' : 'bg-zinc-50 dark:bg-zinc-900/60' }}">
                            <td class="px-3 py-1 border border-zinc-200 dark:border-zinc-800">{{ $nama }}</td>
                            <td class="px-3 py-1 border border-zinc-200 dark:border-zinc-800 text-right font-medium">{{ $dec($info['harga'], $info['harga'] == floor($info['harga']) ? 0 : 3) }}</td>
                            <td class="px-3 py-1 border border-zinc-200 dark:border-zinc-800 text-center">
                                @if ($info['sumber'] === 'sistem')
                                    <span class="text-green-600 font-medium">Sistem</span>
                                @else
                                    <span class="text-amber-600 font-medium">Master Excel (tidak ada di sistem)</span>
                                @endif
                            </td>
                            <td class="px-3 py-1 border border-zinc-200 dark:border-zinc-800 text-amber-600">
                                @if (! empty($info['ganda']))
                                    ⚠ Nama ganda dengan harga berbeda ({{ implode(' / ', array_map(fn ($h) => $rp($h), $info['ganda'])) }}), dipakai yang terbaru
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament-panels::page>
