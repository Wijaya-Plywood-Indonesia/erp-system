{{-- resources/views/filament/pages/stok-triplek-jadi.blade.php --}}
<x-filament-panels::page>

    @php
        $summaries = $this->summaries;
        $grouped = $this->groupedSummaries; // grouped per tebal
    @endphp

    {{-- Filter bar + toggle kolom --}}
    <div
        class="bg-white dark:bg-gray-800 rounded-sm border border-gray-200 dark:border-gray-700 p-3 mb-5 flex items-center gap-3 flex-wrap">
        <span class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400">Filter:</span>

        <div class="flex items-center gap-1">
            <input type="date" wire:model.live="filterTanggal" title="Stok per Tanggal"
                class="text-xs bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-300 rounded-sm px-2.5 py-1.5 outline-none focus:border-primary-500" />
            @if ($filterTanggal)
                <button type="button" wire:click="$set('filterTanggal', '')" title="Reset ke Stok Saat Ini"
                    class="text-[10px] font-bold px-2 py-1.5 rounded-sm bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-600 dark:text-gray-300">
                    ✕
                </button>
            @endif
        </div>

        <select wire:model.live="filterJenisKayu"
            class="text-xs bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-300 rounded-sm px-3 py-1.5 outline-none focus:border-primary-500">
            <option value="">Semua Jenis Kayu</option>
            @foreach (\App\Models\JenisKayu::orderBy('nama_kayu')->pluck('nama_kayu', 'id') as $id => $nama)
                <option value="{{ $id }}">{{ $nama }}</option>
            @endforeach
        </select>

        <select wire:model.live="filterTebal"
            class="text-xs bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-300 rounded-sm px-3 py-1.5 outline-none focus:border-primary-500">
            <option value="">Semua Tebal</option>
            @foreach ($this->tebalList as $t)
                <option value="{{ $t }}">{{ $t }} mm</option>
            @endforeach
        </select>

        <select wire:model.live="filterKw"
            class="text-xs bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-300 rounded-sm px-3 py-1.5 outline-none focus:border-primary-500">
            <option value="">Semua KW</option>
            @foreach ($this->kwList as $kw)
                <option value="{{ $kw }}">KW {{ $kw }}</option>
            @endforeach
        </select>

        <div class="hidden sm:block h-4 w-px bg-gray-200 dark:bg-gray-700"></div>

        <button type="button" wire:click="$toggle('showKubikasi')" @class([
            'text-[9px] font-bold uppercase tracking-tight px-2 py-1 rounded-sm border transition',
            'bg-blue-50 border-blue-300 text-blue-700 dark:bg-blue-900/30 dark:border-blue-700 dark:text-blue-400' => $showKubikasi,
            'bg-transparent border-gray-200 dark:border-gray-700 text-gray-400 dark:text-gray-500' => !$showKubikasi,
        ])>
            m³
        </button>

        <button type="button" wire:click="$toggle('showHppAverage')" @class([
            'text-[9px] font-bold uppercase tracking-tight px-2 py-1 rounded-sm border transition',
            'bg-amber-50 border-amber-300 text-amber-700 dark:bg-amber-900/30 dark:border-amber-700 dark:text-amber-400' => $showHppAverage,
            'bg-transparent border-gray-200 dark:border-gray-700 text-gray-400 dark:text-gray-500' => !$showHppAverage,
        ])>
            HPP
        </button>

        <button type="button" wire:click="$toggle('showNilaiStok')" @class([
            'text-[9px] font-bold uppercase tracking-tight px-2 py-1 rounded-sm border transition',
            'bg-emerald-50 border-emerald-300 text-emerald-700 dark:bg-emerald-900/30 dark:border-emerald-700 dark:text-emerald-400' => $showNilaiStok,
            'bg-transparent border-gray-200 dark:border-gray-700 text-gray-400 dark:text-gray-500' => !$showNilaiStok,
        ])>
            Rp
        </button>

        <span
            class="w-full sm:w-auto sm:ml-auto text-[10px] font-black uppercase tracking-widest text-gray-400 mt-2 sm:mt-0">
            {{ $summaries->count() }} kombinasi · {{ number_format($this->totalLembar) }} lbr · Rp
            {{ number_format($this->totalNilaiStok, 0, ',', '.') }}
        </span>
    </div>

    <div class="flex flex-col gap-8">

        {{-- SECTION 1: RINGKASAN PER TEBAL --}}
        <div class="space-y-6">
            @forelse($grouped as $tebal => $rows)
                <div class="space-y-3">
                    <div class="flex items-center gap-3 flex-wrap">
                        <span
                            class="bg-gray-800 dark:bg-gray-100 text-white dark:text-gray-900 text-[10px] font-black px-4 py-1.5 rounded uppercase tracking-widest shadow-sm">
                            Tebal {{ (float) $tebal }} mm
                        </span>
                        <div class="hidden sm:block h-px flex-1 bg-gray-100 dark:bg-gray-900"></div>
                        <span class="text-[10px] font-black text-gray-500 dark:text-gray-400 tabular-nums">
                            {{ number_format($rows->sum('stok_lembar')) }} lbr
                            @if ($showKubikasi)
                                · {{ number_format($rows->sum('stok_kubikasi'), 4) }} m³
                            @endif
                        </span>
                    </div>

                    <div
                        class="bg-white dark:bg-gray-900 rounded border border-gray-200 dark:border-gray-800 shadow-sm overflow-x-auto">
                        <table class="w-full min-w-[800px] text-sm text-left border-separate border-spacing-0">
                            <thead>
                                <tr
                                    class="text-gray-400 dark:text-gray-400 uppercase text-[9px] tracking-widest font-black bg-gray-50/50 dark:bg-gray-800/50">
                                    <th
                                        class="px-6 py-3 text-center border-b border-gray-100 dark:border-gray-800 w-12">
                                        No</th>
                                    <th class="px-6 py-3 border-b border-gray-100 dark:border-gray-800">Jenis Kayu</th>
                                    <th class="px-6 py-3 border-b border-gray-100 dark:border-gray-800">Ukuran (p×l×t)
                                    </th>
                                    <th class="px-6 py-3 text-center border-b border-gray-100 dark:border-gray-800">
                                        Kw/Grade</th>
                                    <th class="px-6 py-3 text-center border-b border-gray-100 dark:border-gray-800">Stok
                                        Lembar</th>
                                    @if ($showKubikasi)
                                        <th class="px-6 py-3 text-right border-b border-gray-100 dark:border-gray-800">
                                            Kubikasi (m³)</th>
                                    @endif
                                    @if ($showHppAverage)
                                        <th
                                            class="px-6 py-3 text-right border-b border-gray-100 dark:border-gray-800 bg-amber-50/50 dark:bg-amber-900/10">
                                            HPP Average
                                            <div
                                                class="text-[9px] font-medium normal-case tracking-normal text-amber-500">
                                                Sebelum → Sekarang</div>
                                        </th>
                                    @endif
                                    @if ($showNilaiStok)
                                        <th class="px-6 py-3 text-right border-b border-gray-100 dark:border-gray-800">
                                            Nilai Stok</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50 dark:divide-gray-800">
                                @foreach ($rows as $row)
                                    @php
                                        $wipRow = $this->wipUntuk(
                                            $row->id_jenis_kayu,
                                            $row->panjang,
                                            $row->lebar,
                                            $row->tebal,
                                            $row->kw_grade,
                                        );
                                        $stokMinus = (float) $row->stok_lembar < 0;
                                    @endphp
                                    <tr @class([
                                        'group hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors',
                                        'bg-red-50/40 dark:bg-red-900/10' => $stokMinus,
                                    ])>
                                        <td
                                            class="px-6 py-4 text-center text-gray-300 dark:text-gray-600 font-mono text-xs">
                                            {{ $loop->iteration }}</td>

                                        <td class="px-6 py-4">
                                            <div class="flex items-center gap-2">
                                                <div @class([
                                                    'w-2 h-2 rounded-sm',
                                                    'bg-emerald-500' => str_contains(
                                                        strtolower($row->jenisKayu?->nama_kayu ?? ''),
                                                        'sengon'),
                                                    'bg-amber-500' => !str_contains(
                                                        strtolower($row->jenisKayu?->nama_kayu ?? ''),
                                                        'sengon'),
                                                ])></div>
                                                <span
                                                    class="font-bold text-gray-700 dark:text-gray-300 uppercase tracking-tight">
                                                    {{ $row->jenisKayu?->nama_kayu ?? '-' }}
                                                </span>
                                            </div>
                                        </td>

                                        <td
                                            class="px-6 py-4 font-mono text-xs text-gray-500 dark:text-gray-400 tabular-nums">
                                            {{ (float) $row->panjang }}×{{ (float) $row->lebar }}×{{ (float) $row->tebal }}
                                        </td>

                                        <td class="px-6 py-4 text-center">
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-sm text-[9px] font-black uppercase tracking-tight bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">
                                                {{ $row->kw_grade ?? '-' }}
                                            </span>
                                        </td>

                                        <td class="px-6 py-4 text-center">
                                            <span @class([
                                                'font-black tabular-nums text-lg',
                                                'text-red-600 dark:text-red-400' => $stokMinus,
                                                'text-gray-700 dark:text-gray-300' => !$stokMinus,
                                            ])>
                                                {{ number_format($row->stok_lembar) }}
                                            </span>
                                            <div class="text-[9px] text-gray-400 uppercase tracking-tight">lembar</div>
                                            @if ($stokMinus)
                                                <div
                                                    class="text-[8px] font-black uppercase tracking-tight text-red-500">
                                                    ⚠ Stok Minus</div>
                                            @endif

                                            {{-- BADGE WIP SANDING: porsi stok baris ini yang sedang diproses di sanding --}}
                                            @if ($wipRow > 0)
                                                <div class="mt-1.5 flex flex-col items-center gap-1">
                                                    <span
                                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-sm text-[9px] font-black uppercase tracking-tight bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300 whitespace-nowrap"
                                                        title="Dari stok ini, {{ number_format($wipRow) }} lembar sedang diproses di Produksi Sanding (sudah keluar & diterima di sana, hasilnya belum kembali). Barang tidak hilang — sedang dikerjakan.">
                                                        <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2.5"
                                                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                        </svg>
                                                        {{ number_format($wipRow) }} wip sanding
                                                    </span>

                                                    <button type="button"
                                                        wire:click="selesaikanWip('{{ $row->id_jenis_kayu }}', '{{ $row->panjang }}', '{{ $row->lebar }}', '{{ $row->tebal }}', '{{ $row->kw_grade }}')"
                                                        wire:confirm="Selesaikan WIP {{ number_format($wipRow) }} lembar untuk {{ $row->jenisKayu?->nama_kayu }} {{ $row->kw_grade }} ({{ (float) $row->panjang }}×{{ (float) $row->lebar }}×{{ (float) $row->tebal }})?&#10;&#10;Sisa yang belum kembali akan dianggap SUSUT tercatat. Lakukan hanya jika sudah tidak ada barang spesifikasi ini yang benar-benar di mesin sanding."
                                                        wire:loading.attr="disabled"
                                                        class="text-[8px] font-bold uppercase tracking-tight text-gray-400 hover:text-red-500 dark:text-gray-500 dark:hover:text-red-400 underline decoration-dotted underline-offset-2 transition-colors">
                                                        Selesaikan WIP
                                                    </button>
                                                </div>
                                            @endif
                                        </td>

                                        @if ($showKubikasi)
                                            <td
                                                class="px-6 py-4 text-right font-mono font-black tabular-nums {{ $stokMinus ? 'text-red-600 dark:text-red-400' : 'text-blue-600 dark:text-blue-400' }}">
                                                {{ number_format($row->stok_kubikasi, 4) }}
                                                <span class="text-xs text-gray-400 font-normal">m³</span>
                                            </td>
                                        @endif

                                        @if ($showHppAverage)
                                            @php
                                                $hppSekarang = (float) ($row->hpp_average ?? 0);
                                                $lastLog = $row->lastLog;
                                                $hppSebelum = $lastLog
                                                    ? (float) ($lastLog->stok_kubikasi_before > 0
                                                        ? $lastLog->nilai_stok_before / $lastLog->stok_kubikasi_before
                                                        : 0)
                                                    : 0;
                                            @endphp
                                            <td class="px-6 py-4 text-right bg-amber-50/20 dark:bg-amber-900/5">
                                                @if ($hppSebelum > 0)
                                                    <div
                                                        class="flex items-center justify-end gap-1.5 font-mono text-xs tabular-nums mb-0.5">
                                                        <span class="text-gray-400 dark:text-gray-500">Rp
                                                            {{ number_format($hppSebelum, 0, ',', '.') }}</span>
                                                        <span
                                                            class="text-gray-300 dark:text-gray-700 text-[10px]">→</span>
                                                    </div>
                                                @endif
                                                <span
                                                    class="font-black text-amber-700 dark:text-amber-400 tabular-nums text-base">
                                                    Rp {{ number_format($hppSekarang, 0, ',', '.') }}
                                                </span>
                                                <div class="text-[9px] text-gray-400 uppercase tracking-tight">/m³</div>
                                            </td>
                                        @endif

                                        @if ($showNilaiStok)
                                            <td class="px-6 py-4 text-right">
                                                <span @class([
                                                    'font-black tabular-nums',
                                                    'text-red-600 dark:text-red-400' => $stokMinus,
                                                    'text-gray-800 dark:text-gray-200' => !$stokMinus,
                                                ])>
                                                    Rp {{ number_format($row->nilai_stok ?? 0, 0, ',', '.') }}
                                                </span>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>

                        </table>
                    </div>
                </div>
            @empty
                <div
                    class="py-12 text-center text-gray-400 dark:text-gray-600 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded">
                    Tidak ada stok triplek jadi tersedia
                </div>
            @endforelse
        </div>

        {{-- SECTION 2: TOTAL KESELURUHAN --}}
        @if ($summaries->count())
            <div
                class="bg-white dark:bg-gray-900 rounded border border-gray-200 dark:border-gray-800 shadow-sm overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 dark:bg-gray-800 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="text-[10px] font-black uppercase tracking-widest text-gray-500">Total Keseluruhan</h3>
                </div>
                <div @class([
                    'grid divide-y sm:divide-y-0 sm:divide-x divide-gray-100 dark:divide-gray-800',
                    'grid-cols-1' => !$showKubikasi && !$showNilaiStok,
                    'grid-cols-1 sm:grid-cols-2' => $showKubikasi xor $showNilaiStok,
                    'grid-cols-1 sm:grid-cols-3' => $showKubikasi && $showNilaiStok,
                ])>
                    <div class="px-6 py-5">
                        <div class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-1">Total Lembar
                        </div>
                        <div @class([
                            'text-2xl font-black tabular-nums',
                            'text-red-600 dark:text-red-400' => $this->totalLembar < 0,
                            'text-gray-800 dark:text-gray-200' => $this->totalLembar >= 0,
                        ])>
                            {{ number_format($this->totalLembar) }}
                        </div>
                        <div class="text-xs text-gray-400 mt-0.5">lembar triplek jadi</div>
                    </div>

                    @if ($showKubikasi)
                        <div class="px-6 py-5">
                            <div class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-1">Total
                                Kubikasi</div>
                            <div class="text-2xl font-black text-blue-600 dark:text-blue-400 tabular-nums">
                                {{ number_format($summaries->sum('stok_kubikasi'), 4) }}
                            </div>
                            <div class="text-xs text-gray-400 mt-0.5">m³</div>
                        </div>
                    @endif

                    @if ($showNilaiStok)
                        <div class="px-6 py-5">
                            <div class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-1">Total Nilai
                                Stok</div>
                            <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 tabular-nums">
                                Rp {{ number_format($this->totalNilaiStok, 0, ',', '.') }}
                            </div>
                            <div class="text-xs text-gray-400 mt-0.5">nilai persediaan</div>
                        </div>
                    @endif
                </div>
            </div>
        @endif

    </div>

</x-filament-panels::page>