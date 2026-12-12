<x-filament-panels::page>

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <button type="button" wire:click="$set('showFormKeluarModal', true)"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-sm text-[11px] font-bold text-white bg-amber-600 hover:bg-amber-500 transition-colors w-fit">
            <span>+ Catat Barang Keluar</span>
        </button>

        <input type="text" wire:model.live.debounce.300ms="search"
            placeholder="Cari stok: ukuran, jenis kayu, KW..."
            class="w-full sm:w-72 text-xs bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300 rounded-sm px-3 py-2 outline-none focus:border-primary-500" />
    </div>

    {{-- ═══ STOK GUDANG SATU ═══ --}}
    <div class="bg-white dark:bg-gray-900 rounded border border-gray-200 dark:border-gray-800 shadow-sm overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="bg-gray-50 dark:bg-gray-950/40 text-[10px] uppercase tracking-wider text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-4 py-2 text-left">Jenis Kayu</th>
                    <th class="px-4 py-2 text-left">Ukuran</th>
                    <th class="px-4 py-2 text-left">KW</th>
                    <th class="px-4 py-2 text-right">Stok (Lbr)</th>
                    <th class="px-4 py-2 text-right">Kubikasi (m³)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($this->stok as $s)
                    <tr wire:key="stok-{{ $s->id }}">
                        <td class="px-4 py-2 font-bold uppercase text-gray-700 dark:text-gray-300">{{ $s->jenisKayu->nama_kayu }}</td>
                        <td class="px-4 py-2 font-mono text-gray-500 dark:text-gray-400">{{ $s->panjang + 0 }}×{{ $s->lebar + 0 }}×{{ $s->tebal + 0 }}</td>
                        <td class="px-4 py-2">{{ $s->kw_grade ?? '-' }}</td>
                        <td class="px-4 py-2 text-right font-black text-amber-500 tabular-nums">{{ number_format($s->stok_lembar) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ number_format((float) $s->stok_kubikasi, 4) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Belum ada stok</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- ═══ RIWAYAT KELUAR ═══ --}}
    <div class="flex items-center justify-between gap-3">
        <span class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Riwayat Barang Keluar</span>
        <input type="text" wire:model.live.debounce.300ms="keluarSearchQuery" placeholder="Cari riwayat keluar..."
            class="w-full sm:w-64 text-xs bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300 rounded-sm px-3 py-2 outline-none focus:border-primary-500" />
    </div>

    <div class="bg-white dark:bg-gray-900 rounded border border-gray-200 dark:border-gray-800 shadow-sm divide-y divide-gray-100 dark:divide-gray-800">
        @forelse ($this->riwayatKeluar as $rk)
            @php
                $totalPalet = $rk->palets->count();
                $diterima = $rk->palets->whereNotNull('diterima_by')->count();
            @endphp
            <div wire:key="rk-{{ $rk->id }}" class="flex flex-wrap items-center gap-2 sm:gap-3 px-4 py-3 text-xs">
                <span class="text-gray-400 tabular-nums">{{ $rk->created_at->format('d/m/Y H:i') }}</span>
                <span class="font-bold uppercase text-gray-700 dark:text-gray-300">{{ $rk->jenisKayu?->nama_kayu ?? '-' }}</span>
                <span class="font-mono text-gray-500 dark:text-gray-400">{{ $rk->panjang + 0 }}×{{ $rk->lebar + 0 }}×{{ $rk->tebal + 0 }}</span>
                <span class="px-1.5 py-0.5 rounded-sm text-[9px] font-black uppercase bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400">{{ $rk->kw_grade ?? '-' }}</span>
                <span class="font-black text-amber-500 tabular-nums">{{ number_format($rk->palets->sum('jumlah_lembar')) }} Lbr</span>
                <span class="text-gray-500 dark:text-gray-400">→ {{ \App\Filament\Pages\GudangSatu::TUJUAN_LABELS[strtolower($rk->tujuan)] ?? $rk->tujuan }}</span>
                <span class="ml-auto px-2 py-0.5 rounded-sm text-[9px] font-black uppercase {{ $diterima === $totalPalet && $totalPalet > 0 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400' }}">
                    Diterima {{ $diterima }}/{{ $totalPalet }} palet
                </span>
                @if ($rk->keterangan)
                    <span class="w-full text-[11px] text-gray-400">{{ $rk->keterangan }}</span>
                @endif
            </div>
        @empty
            <div class="px-4 py-6 text-center text-gray-400 text-xs">Belum ada riwayat pengeluaran</div>
        @endforelse
    </div>

    {{-- TEMPEL MODAL DI SINI (lihat langkah di bawah) --}}
    @if ($showFormKeluarModal)
        <div class="fixed inset-0 z-[100] flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/60 backdrop-blur-sm"
                wire:click="$set('showFormKeluarModal', false)"></div>

            <div
                class="relative w-full max-w-lg bg-white dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-800 shadow-2xl max-h-[90vh] overflow-y-auto">
                <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center gap-2">
                    <span class="inline-block w-1.5 h-4 bg-amber-500 rounded-sm"></span>
                    <span class="text-sm font-black uppercase tracking-wider text-amber-600 dark:text-amber-400">Form
                        Barang Keluar</span>
                </div>

                <form wire:submit.prevent="prosesKeluar" class="p-5 space-y-4 text-xs">

                    {{-- 1. PILIH BARANG (search dropdown dari stok) --}}
                    <x-pilih-stok model="selectedStokId" label="Pilih Barang" :items="$this->stokOpsiKeluar" />
                    
                    {{-- 2A. JUMLAH PALET --}}
                    <div class="space-y-1.5">
                        <label
                            class="text-[11px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider block">Jumlah
                            Palet</label>
                        <input type="text" inputmode="numeric" wire:model.live="jumlahPalet" required
                            class="w-full text-sm p-2 bg-white dark:bg-gray-950 border border-gray-300 dark:border-gray-700 rounded-sm text-gray-900 dark:text-gray-100 focus:border-amber-500 focus:outline-none font-bold" />
                    </div>

                    {{-- 2B. ISI PER PALET (dinamis) --}}
                    <div class="space-y-1.5">
                        <label
                            class="text-[11px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider block">Isi
                            per palet</label>
                        <div
                            class="grid grid-cols-2 gap-2.5 max-h-[160px] overflow-y-auto border border-gray-200 dark:border-gray-800 bg-gray-50 dark:bg-gray-950/30 p-3 rounded-sm">
                            @for ($i = 0; $i < max(1, (int) $jumlahPalet); $i++)
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between">
                                        <span
                                            class="text-[10px] text-gray-400 dark:text-gray-500 font-bold uppercase block">Palet
                                            #{{ $i + 1 }}</span>
                                        @if (count($paletQuantities) > 1)
                                            <button type="button" wire:click="hapusPalet({{ $i }})"
                                                class="text-gray-300 dark:text-gray-600 hover:text-red-500 transition-colors">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        @endif
                                    </div>
                                    <div class="relative">
                                        <input type="text" inputmode="numeric"
                                            wire:model="paletQuantities.{{ $i }}" placeholder="Kuantitas"
                                            required
                                            class="w-full text-xs p-2 border border-gray-300 dark:border-gray-700 rounded-sm bg-white dark:bg-gray-950 text-gray-900 dark:text-gray-100 focus:border-amber-500 focus:outline-none" />
                                        <span
                                            class="absolute right-2.5 top-2 text-[11px] text-gray-400 dark:text-gray-500">lbr</span>
                                    </div>
                                </div>
                            @endfor
                        </div>
                    </div>

                    {{-- LIVE TOTAL --}}
                    @php
                        $totalLbr = array_sum(array_map('intval', $paletQuantities));
                    @endphp
                    @if ($totalLbr > 0)
                        <div
                            class="p-3 border border-dashed border-amber-500/30 bg-amber-500/5 rounded-sm flex items-center justify-between">
                            <div>
                                <p
                                    class="text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-widest font-black">
                                    Total Lembar</p>
                                <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                                    {{ max(1, (int) $jumlahPalet) }} palet
                                    ({{ implode(' + ', array_map(fn($v) => $v ?: 0, $paletQuantities)) }})
                                </p>
                            </div>
                            <span class="px-3 py-1 bg-amber-500 text-gray-950 font-black text-sm rounded-sm">
                                {{ number_format($totalLbr) }} Lbr
                            </span>
                        </div>
                    @endif

                    {{-- 3. TUJUAN KELUAR --}}
                    <div class="space-y-1.5">
                        <label
                            class="text-[11px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider block">Tujuan
                            Keluar</label>
                        <select wire:model="tujuanKeluar" required
                            class="w-full text-sm p-2 border border-gray-300 dark:border-gray-700 rounded-sm bg-white dark:bg-gray-950 text-gray-900 dark:text-gray-100 focus:border-amber-500 focus:outline-none font-bold">
                            @foreach (\App\Filament\Pages\GudangSatu::TUJUAN_OPTIONS as $opt)
                                <option value="{{ $opt }}">
                                    {{ \App\Filament\Pages\GudangSatu::TUJUAN_LABELS[$opt] ?? $opt }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 4. KETERANGAN --}}
                    <div class="space-y-1.5">
                        <label
                            class="text-[11px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider block">Keterangan</label>
                        <textarea wire:model="keteranganKeluar" placeholder="Tulis PO, atau nama mandor lapangan..." rows="2"
                            class="w-full text-sm p-2.5 border border-gray-300 dark:border-gray-700 rounded-sm bg-white dark:bg-gray-950 text-gray-900 dark:text-gray-100 focus:border-amber-500 focus:outline-none"></textarea>
                    </div>

                    {{-- AKSI --}}
                    <div class="pt-2 flex justify-end gap-2">
                        <button type="button" wire:click="$set('showFormKeluarModal', false)"
                            class="px-3.5 py-1.5 rounded-sm text-[11px] font-bold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors">
                            Batal
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="prosesKeluar"
                            class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-sm text-[11px] font-bold text-gray-950 bg-amber-500 hover:bg-amber-400 disabled:opacity-50 transition-colors">
                            <span wire:loading.remove wire:target="prosesKeluar">Proses Barang Keluar</span>
                            <span wire:loading wire:target="prosesKeluar">Memproses…</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif



</x-filament-panels::page>