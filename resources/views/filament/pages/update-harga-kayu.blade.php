<x-filament-panels::page>
    @php
    $pendingCount = $this->pendingPrices->count();
    $isSubmitter = $this->isSubmitter;
    $recordsMap = $this->recordsMap;
    @endphp

    <div
        wire:ignore.self
        x-data="{
            mode: '{{ $pendingCount > 0 ? 'review' : 'edit' }}',
            records: @js($recordsMap),
            selectedIds: [],
            drafts: {},
            hasPending: @js($hasPending),
            isSubmitter: @js($isSubmitter),
            pendingCount: @js($pendingCount),
            canOverride: @js($this->canOverride),

            // Modal Preview
            showPreview: false,
            previewMode: 'review',
            sortKey: 'spec',
            sortDir: 'asc',

            // Modal Tolak
            showReject: false,
            rejectReason: '',
            rejectNote: '',

            // Tooltip
            tt: { show: false, x: 0, y: 0, item: null },

            init() {
                window.addEventListener('matrix-updated', (event) => {
                    const detail = Array.isArray(event.detail) ? event.detail[0] : (event.detail || {});

                    if (detail.records) this.records = detail.records;
                    if (typeof detail.hasPending === 'boolean') this.hasPending = detail.hasPending;
                    if (typeof detail.isSubmitter === 'boolean') this.isSubmitter = detail.isSubmitter;
                    if (typeof detail.pendingCount === 'number') this.pendingCount = detail.pendingCount;

                    this.selectedIds = [];
                    this.showPreview = false;
                    this.showReject = false;
                    this.rejectReason = '';
                    this.rejectNote = '';
                    this.mode = this.pendingCount > 0 ? 'review' : 'edit';

                    this.$nextTick(() => this.resetDrafts());
                });
            },

            resetDrafts() {
                this.drafts = {};
                this.$root.querySelectorAll('input[data-harga]').forEach(el => el.value = el.defaultValue);
            },

            formatRp(n) {
                if (n === null || n === undefined || isNaN(n)) return '—';
                return 'Rp ' + Number(n).toLocaleString('id-ID');
            },

            toggleCell(id) {
                if (this.mode !== 'review' || this.isSubmitter) return;
                const rec = this.records[id];
                if (!rec || !['pending', 'ditolak'].includes(rec.status)) return;

                const idx = this.selectedIds.indexOf(id);
                if (idx > -1) this.selectedIds.splice(idx, 1);
                else this.selectedIds.push(id);
            },

            toggleGroup(ids) {
                if (this.mode !== 'review' || this.isSubmitter) return;
                const pendingIds = ids.filter(id => {
                    const r = this.records[id];
                    return r && ['pending', 'ditolak'].includes(r.status);
                });
                if (pendingIds.length === 0) return;

                const allSelected = pendingIds.every(id => this.selectedIds.includes(id));
                if (allSelected) {
                    this.selectedIds = this.selectedIds.filter(id => !pendingIds.includes(id));
                } else {
                    pendingIds.forEach(id => {
                        if (!this.selectedIds.includes(id)) this.selectedIds.push(id);
                    });
                }
            },

            toggleSelectAllPending() {
                const allPending = Object.values(this.records)
                    .filter(r => ['pending', 'ditolak'].includes(r.status))
                    .map(r => r.id);
                if (allPending.length === 0) return;

                const allSelected = allPending.every(id => this.selectedIds.includes(id));
                this.selectedIds = allSelected ? [] : allPending;
            },

            onEdit(id, el) {
                if (!this.records[id]) return;

                if (el.value === '' || Number(el.value) === Number(el.defaultValue)) {
                    delete this.drafts[id];
                } else {
                    this.drafts[id] = Number(el.value);
                }
            },

            get draftCount() {
                return Object.keys(this.drafts).length;
            },

            openPreview(mode) {
                this.previewMode = mode;
                this.showPreview = true;
            },

            sortPreview(key) {
                if (this.sortKey === key) {
                    this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    this.sortKey = key;
                    this.sortDir = 'asc';
                }
            },

            get previewRows() {
                const ids = this.previewMode === 'review'
                    ? this.selectedIds
                    : Object.keys(this.drafts).map(Number);

                const rows = ids.map(id => {
                    const r = this.records[id];
                    if (!r) return null;
                    const oldP = r.oldPrice;
                    const newP = this.previewMode === 'review' ? r.newPrice : this.drafts[id];
                    return {
                        ...r,
                        groupKey: `${r.wood} • ${r.len} • ${r.grade}`,
                        oldP,
                        newP,
                        diff: newP - oldP,
                    };
                }).filter(Boolean);

                rows.sort((a, b) => {
                    let cmp = 0;
                    if (this.sortKey === 'spec') {
                        cmp = a.groupKey.localeCompare(b.groupKey);
                        if (cmp === 0) cmp = a.min - b.min;
                    } else {
                        cmp = a[this.sortKey] - b[this.sortKey];
                    }
                    return this.sortDir === 'asc' ? cmp : -cmp;
                });

                return rows;
            },

            get groupedPreview() {
                const map = {};
                this.previewRows.forEach(row => {
                    if (!map[row.groupKey]) map[row.groupKey] = [];
                    map[row.groupKey].push(row);
                });
                return Object.entries(map);
            },

            get displayGroups() {
                return this.sortKey === 'spec' ? this.groupedPreview : [['flat', this.previewRows]];
            },

            submitDrafts() {
                $wire.submit(this.drafts);
            },

            approveSelected() {
                $wire.approve(this.selectedIds);
            },

            openReject() {
                this.showPreview = false;
                this.rejectReason = '';
                this.rejectNote = '';
                this.showReject = true;
            },

            confirmReject() {
                const finalNote = [this.rejectReason, this.rejectNote].filter(Boolean).join(' — ');
                $wire.reject(this.selectedIds, finalNote);
            },

            showTooltip(e, id) {
                if (this.mode !== 'review') return;
                const rec = this.records[id];
                if (!rec || !['pending', 'ditolak'].includes(rec.status)) return;
                this.tt.item = rec;
                this.tt.show = true;
                this.moveTooltip(e);
            },

            moveTooltip(e) {
                if (!this.tt.show) return;
                let x = e.clientX + 16;
                let y = e.clientY + 16;
                if (x + 250 > window.innerWidth) x = e.clientX - 260;
                if (y + 150 > window.innerHeight) y = e.clientY - 150;
                this.tt.x = x;
                this.tt.y = y;
            },

            hideTooltip() {
                this.tt.show = false;
            }
        }"
        class="flex flex-col gap-4 pb-24">
        {{-- TOP BAR --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 flex-wrap">
                @if ($pendingCount > 0)
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-500/10 border border-amber-500/30 text-amber-500 text-xs font-medium">
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                    {{ $pendingCount }} Pengajuan Menunggu
                </span>
                @else
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-500 text-xs font-medium">
                    <x-heroicon-m-check-circle class="w-3.5 h-3.5" />
                    Semua Harga Aktif
                </span>
                @endif

                <span class="text-xs text-gray-500 dark:text-gray-400">
                    Alur: Edit &rarr; Ajukan Review &rarr; Setujui / Tolak
                </span>

                @if ($isSubmitter && $pendingCount > 0)
                <span class="text-xs text-amber-500">
                    Anda pengaju. Setujui / Tolak harus dilakukan user lain.
                </span>
                @endif
            </div>

            <div class="flex items-center gap-2">
                <button type="button" x-on:click="$dispatch('open-riwayat')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border border-gray-200 dark:border-white/10 text-gray-700 dark:text-gray-200 hover:border-amber-500/60 transition">
                    <x-heroicon-m-clock class="w-3.5 h-3.5" />
                    Riwayat
                </button>

                @if ($pendingCount > 0 && ! $isSubmitter)
                <button
                    type="button"
                    x-show="mode === 'review'"
                    x-on:click="toggleSelectAllPending()"
                    class="px-3 py-1.5 rounded-lg text-xs font-medium border border-gray-200 dark:border-white/10 bg-white dark:bg-gray-900 text-gray-700 dark:text-gray-200 hover:border-amber-500/60 transition">
                    <span x-text="selectedIds.length === pendingCount ? 'Batal Pilih Semua' : 'Pilih Semua Pengajuan'"></span>
                </button>
                @endif

                @if ($isSubmitter && $pendingCount > 0)
                <x-filament::button color="danger" size="sm" outlined wire:click="cancelSubmission"
                    wire:confirm="Batalkan seluruh pengajuan harga Anda?" icon="heroicon-m-x-circle">
                    Batalkan Pengajuan
                </x-filament::button>
                @endif

                <div class="inline-flex items-center p-1 rounded-xl bg-gray-100 dark:bg-white/5 border border-gray-200 dark:border-white/10">
                    <button
                        type="button"
                        x-on:click="mode = 'review'; hideTooltip()"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold transition inline-flex items-center gap-1.5"
                        :class="mode === 'review' ? 'bg-amber-500 text-gray-950 shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'">
                        <x-heroicon-m-check-badge class="w-3.5 h-3.5" />
                        Review (Setujui / Tolak)
                    </button>
                    <button
                        type="button"
                        x-on:click="mode = 'edit'; hideTooltip()"
                        :disabled="hasPending && !canOverride"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold transition inline-flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                        :class="mode === 'edit' ? 'bg-amber-500 text-gray-950 shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'">
                        <x-heroicon-m-pencil-square class="w-3.5 h-3.5" />
                        Edit & Ajukan
                    </button>
                </div>
            </div>
        </div>

        {{-- FULL MATRIX TABLE --}}
        <div class="rounded-xl border border-gray-200 dark:border-white/10 bg-white dark:bg-gray-900 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-xs border-collapse">
                    <thead>
                        <tr>
                            <th rowspan="3" class="sticky left-0 z-20 border-b border-r border-gray-200 dark:border-white/10 bg-gray-100 dark:bg-gray-950 px-3 py-2 font-semibold text-gray-600 dark:text-gray-300 uppercase">
                                Min
                            </th>
                            <th rowspan="3" class="sticky left-[58px] z-20 border-b border-r border-gray-200 dark:border-white/10 bg-gray-100 dark:bg-gray-950 px-3 py-2 font-semibold text-gray-600 dark:text-gray-300 uppercase">
                                Max
                            </th>

                            @foreach ($this->matrixHeader as $woodName => $lengths)
                            @php
                            $colspan = $lengths->sum(fn ($grades) => $grades->count());
                            $woodIds = $this->prices->where('jenisKayu.nama_kayu', $woodName)->pluck('id')->values();
                            @endphp
                            <th
                                colspan="{{ $colspan }}"
                                x-on:click="toggleGroup(@js($woodIds))"
                                title="Klik untuk memilih semua pengajuan {{ $woodName }}"
                                class="border-b border-r border-amber-500/30 bg-amber-950/80 hover:bg-amber-900/80 px-3 py-2 font-bold text-amber-400 uppercase tracking-wider text-center cursor-pointer select-none transition">
                                {{ $woodName }}
                            </th>
                            @endforeach
                        </tr>

                        <tr>
                            @foreach ($this->matrixHeader as $woodName => $lengths)
                            @foreach ($lengths as $length => $grades)
                            @php
                            $lenIds = $this->prices
                            ->where('jenisKayu.nama_kayu', $woodName)
                            ->where('panjang', (int) $length)
                            ->pluck('id')->values();
                            @endphp
                            <th
                                colspan="{{ $grades->count() }}"
                                x-on:click="toggleGroup(@js($lenIds))"
                                title="Klik untuk memilih semua pengajuan {{ $woodName }} {{ $length }}m"
                                class="border-b border-r border-gray-200 dark:border-white/10 bg-gray-50 dark:bg-white/5 hover:bg-gray-100 dark:hover:bg-white/10 px-2 py-1.5 font-medium text-gray-700 dark:text-gray-300 text-center cursor-pointer select-none transition">
                                {{ $length }}m
                            </th>
                            @endforeach
                            @endforeach
                        </tr>

                        <tr>
                            @foreach ($this->matrixHeader as $woodName => $lengths)
                            @foreach ($lengths as $length => $grades)
                            @foreach ($grades as $grade)
                            @php
                            $gradeIds = $this->prices
                            ->where('jenisKayu.nama_kayu', $woodName)
                            ->where('panjang', (int) $length)
                            ->where('grade', (int) $grade)
                            ->pluck('id')->values();
                            @endphp
                            <th
                                x-on:click="toggleGroup(@js($gradeIds))"
                                title="Klik untuk memilih semua pengajuan Grade {{ $grade == 1 ? 'A' : 'B' }}"
                                class="border-b border-r border-gray-200 dark:border-white/10 bg-gray-50 dark:bg-white/[0.03] hover:bg-gray-100 dark:hover:bg-white/10 px-2 py-1.5 font-medium text-gray-500 dark:text-gray-400 text-center min-w-[88px] cursor-pointer select-none transition">
                                Grade {{ $grade == 1 ? 'A' : 'B' }}
                            </th>
                            @endforeach
                            @endforeach
                            @endforeach
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($this->diameterRanges as $range)
                        <tr class="hover:bg-gray-50/50 dark:hover:bg-white/[0.02] transition-colors">
                            <td class="sticky left-0 z-10 border-r border-gray-200 dark:border-white/10 bg-white dark:bg-gray-900 px-3 py-2 text-center font-mono text-gray-600 dark:text-gray-300 tabular-nums">
                                {{ $range->min }}
                            </td>
                            <td class="sticky left-[58px] z-10 border-r border-gray-200 dark:border-white/10 bg-white dark:bg-gray-900 px-3 py-2 text-center font-mono text-gray-600 dark:text-gray-300 tabular-nums">
                                {{ $range->max }}
                            </td>

                            @foreach ($this->matrixHeader as $wood => $lengths)
                            @foreach ($lengths as $length => $grades)
                            @foreach ($grades as $grade)
                            @php
                            $record = $this->getPriceRecord($wood, $length, $grade, $range->min, $range->max);
                            @endphp

                            <td class="border-r border-gray-200 dark:border-white/10 p-1">
                                @if ($record)
                                {{-- MODE REVIEW --}}
                                <div wire:key="review-{{ $record->id }}-{{ $record->status ?? 'aktif' }}" x-show="mode === 'review'">
                                    @if (in_array($record->status, ['pending', 'ditolak']))
                                    <button
                                        type="button"
                                        x-on:click="toggleCell({{ $record->id }})"
                                        x-on:mouseenter="showTooltip($event, {{ $record->id }})"
                                        x-on:mousemove="moveTooltip($event)"
                                        x-on:mouseleave="hideTooltip()"
                                        class="w-full py-1.5 px-2 rounded-lg font-semibold tabular-nums border relative transition"
                                        :class="selectedIds.includes({{ $record->id }})
                                            ? 'bg-emerald-500/20 border-emerald-500 text-emerald-600 dark:text-emerald-300 ring-1 ring-emerald-500/40'
                                            : 'bg-amber-500/10 border-amber-500/75 text-amber-600 dark:text-amber-400 hover:bg-amber-500/20'">
                                        <span
                                            x-show="selectedIds.includes({{ $record->id }})"
                                            class="absolute -top-1.5 -right-1.5 w-4 h-4 rounded-full bg-emerald-500 text-gray-950 flex items-center justify-center text-[10px] font-bold">✓</span>
                                        {{ $record->harga_baru }}
                                    </button>
                                    @else
                                    <div class="w-full py-1.5 px-2 rounded-lg text-center tabular-nums text-gray-400 dark:text-gray-500 bg-gray-50 dark:bg-white/[0.02] border border-gray-100 dark:border-white/5">
                                        {{ $record->harga_beli }}
                                    </div>
                                    @endif
                                </div>

                                {{-- MODE EDIT & AJUKAN --}}
                                <div x-show="mode === 'edit'" x-cloak>
                                    <input
                                        type="number"
                                        min="1"
                                        data-harga
                                        value="{{ $record->harga_baru ?? $record->harga_beli }}"
                                        x-on:input="onEdit({{ $record->id }}, $event.target)"
                                        class="w-full text-center tabular-nums rounded-lg border px-2 py-1.5 outline-none transition duration-200"
                                        :class="drafts[{{ $record->id }}] !== undefined
    ? 'border-amber-500/75 bg-amber-500/10 text-amber-600 dark:text-amber-400 ring-1 ring-amber-500/40'
    : 'border-gray-200 dark:border-white/10 bg-white dark:bg-white/5 text-gray-700 dark:text-gray-200 focus:border-amber-500'"
                                        </div>
                                    @else
                                    <div class="text-center text-gray-300 dark:text-gray-600 py-1">—</div>
                                    @endif
                            </td>
                            @endforeach
                            @endforeach
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- HOVER TOOLTIP --}}
        <div
            x-show="tt.show"
            x-cloak
            :style="`left: ${tt.x}px; top: ${tt.y}px`"
            class="fixed z-50 pointer-events-none w-60 rounded-xl bg-gray-900/95 text-white border border-white/15 shadow-2xl p-3 text-xs backdrop-blur-md">
            <template x-if="tt.item">
                <div>
                    <div class="flex items-center justify-between pb-1.5 mb-1.5 border-b border-white/10">
                        <span class="font-semibold" x-text="`${tt.item.wood} • ${tt.item.len} • ${tt.item.grade}`"></span>
                        <span class="px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-400 text-[10px]">Pending</span>
                    </div>
                    <div class="space-y-1">
                        <div class="flex justify-between text-gray-400">
                            <span>Diameter</span>
                            <span class="text-gray-200 tabular-nums" x-text="tt.item.diam"></span>
                        </div>
                        <div class="flex justify-between text-gray-400">
                            <span>Harga Lama</span>
                            <span class="text-gray-300 tabular-nums" x-text="formatRp(tt.item.oldPrice)"></span>
                        </div>
                        <div class="flex justify-between text-gray-400">
                            <span>Harga Baru</span>
                            <span class="text-amber-400 font-semibold tabular-nums" x-text="formatRp(tt.item.newPrice)"></span>
                        </div>
                        <div class="flex justify-between pt-1 mt-1 border-t border-white/10">
                            <span class="text-gray-400">Selisih</span>
                            <span
                                class="font-semibold tabular-nums"
                                :class="(tt.item.newPrice - tt.item.oldPrice) > 0 ? 'text-amber-400' : 'text-emerald-400'"
                                x-text="((tt.item.newPrice - tt.item.oldPrice) > 0 ? '+' : '') + formatRp(tt.item.newPrice - tt.item.oldPrice)"></span>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        {{-- STICKY FLOATING ACTION BAR --}}
        <div
            x-show="(mode === 'review' && selectedIds.length > 0) || (mode === 'edit' && draftCount > 0)"
            x-cloak
            x-transition
            class="fixed bottom-5 left-1/2 -translate-x-1/2 z-40 w-[94%] max-w-3xl">
            <div class="bg-gray-900/95 dark:bg-gray-950/95 backdrop-blur-xl border border-white/15 shadow-2xl rounded-2xl px-4 sm:px-5 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-white">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-xl bg-amber-500/20 border border-amber-500/40 text-amber-400 flex items-center justify-center font-bold text-xs shrink-0"
                        x-text="mode === 'review' ? selectedIds.length : draftCount"></div>
                    <div>
                        <p class="text-sm font-semibold" x-text="mode === 'review' ? `${selectedIds.length} pengajuan dipilih` : `${draftCount} sel diubah (Draft)`"></p>
                        <p class="text-[11px] text-gray-400" x-text="mode === 'review' ? 'Tinjau perbandingan harga lalu pilih Setujui atau Tolak' : 'Wajib melewati fase Ajukan Review sebelum Setujui / Tolak'"></p>
                    </div>
                </div>

                <div class="flex items-center gap-2 justify-end flex-wrap">
                    <template x-if="mode === 'review'">
                        <div class="flex items-center gap-2">
                            <button type="button" x-on:click="selectedIds = []" class="px-3 py-1.5 rounded-lg text-xs text-gray-300 hover:bg-white/10 transition">
                                Batal
                            </button>
                            <button type="button" x-on:click="openPreview('review')" class="px-3 py-1.5 rounded-lg text-xs font-medium bg-white/10 hover:bg-white/20 transition">
                                Preview
                            </button>
                            <button type="button" x-on:click="openReject()" class="px-3.5 py-1.5 rounded-lg text-xs font-medium bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 border border-rose-500/30 transition">
                                Tolak (<span x-text="selectedIds.length"></span>)
                            </button>
                            <button type="button" x-on:click="approveSelected()" class="px-4 py-1.5 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 text-white transition">
                                Setujui (<span x-text="selectedIds.length"></span>)
                            </button>
                        </div>
                    </template>

                    <template x-if="mode === 'edit'">
                        <div class="flex items-center gap-2">
                            <button type="button" x-on:click="resetDrafts()" class="px-3 py-1.5 rounded-lg text-xs text-gray-300 hover:bg-white/10 transition">
                                Batal
                            </button>
                            <button type="button" x-on:click="openPreview('edit')" class="px-3 py-1.5 rounded-lg text-xs font-medium bg-white/10 hover:bg-white/20 transition">
                                Preview
                            </button>
                            <button type="button" x-on:click="submitDrafts()" class="px-4 py-1.5 rounded-lg text-xs font-semibold bg-amber-500 hover:bg-amber-400 text-gray-950 transition">
                                Ajukan Review (<span x-text="draftCount"></span>)
                            </button>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        {{-- MODAL PREVIEW PERUBAHAN --}}
        <div x-show="showPreview" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/75 backdrop-blur-sm" x-on:click="showPreview = false"></div>
            <div class="relative bg-white dark:bg-gray-900 border border-gray-200 dark:border-white/10 rounded-2xl max-w-2xl w-full shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-white/10 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white"
                            x-text="previewMode === 'review' ? `Preview Pengajuan (${selectedIds.length} Sel)` : `Preview Draft Perubahan (${draftCount} Sel)`"></h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Klik header tabel untuk mengurutkan berdasarkan spesifikasi, harga, atau selisih.</p>
                    </div>
                    <button type="button" x-on:click="showPreview = false" class="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-white/10 transition">
                        <x-heroicon-m-x-mark class="w-4 h-4" />
                    </button>
                </div>

                <div class="overflow-y-auto flex-1">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="bg-gray-50 dark:bg-gray-950 sticky top-0 z-10 border-b border-gray-200 dark:border-white/10 text-gray-500 dark:text-gray-400 uppercase tracking-wider text-[10px]">
                            <tr>
                                <th x-on:click="sortPreview('spec')" class="py-2.5 px-4 cursor-pointer hover:text-amber-500 transition select-none">
                                    Kayu / Diameter <span x-text="sortKey === 'spec' ? (sortDir === 'asc' ? '▲' : '▼') : '↕'" :class="sortKey === 'spec' ? 'text-amber-500' : 'opacity-40'"></span>
                                </th>
                                <th x-on:click="sortPreview('oldP')" class="py-2.5 px-4 text-right cursor-pointer hover:text-amber-500 transition select-none">
                                    Harga Lama <span x-text="sortKey === 'oldP' ? (sortDir === 'asc' ? '▲' : '▼') : '↕'" :class="sortKey === 'oldP' ? 'text-amber-500' : 'opacity-40'"></span>
                                </th>
                                <th x-on:click="sortPreview('newP')" class="py-2.5 px-4 text-right cursor-pointer hover:text-amber-500 transition select-none">
                                    Harga Baru <span x-text="sortKey === 'newP' ? (sortDir === 'asc' ? '▲' : '▼') : '↕'" :class="sortKey === 'newP' ? 'text-amber-500' : 'opacity-40'"></span>
                                </th>
                                <th x-on:click="sortPreview('diff')" class="py-2.5 px-4 text-right cursor-pointer hover:text-amber-500 transition select-none">
                                    Selisih <span x-text="sortKey === 'diff' ? (sortDir === 'asc' ? '▲' : '▼') : '↕'" :class="sortKey === 'diff' ? 'text-amber-500' : 'opacity-40'"></span>
                                </th>
                            </tr>
                        </thead>

                        {{-- Satu tbody per grup; saat sort harga/selisih hanya satu grup "flat" --}}
                        <template x-for="[groupKey, items] in displayGroups" :key="groupKey">
                            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                <tr x-show="sortKey === 'spec'" class="bg-amber-500/10 border-y border-amber-500/20">
                                    <td colspan="4" class="py-2 px-4 font-semibold text-amber-600 dark:text-amber-400"
                                        x-text="`${groupKey} (${items.length} ukuran)`"></td>
                                </tr>
                                <template x-for="row in items" :key="row.id">
                                    <tr class="hover:bg-gray-100/60 dark:hover:bg-white/[0.04]">
                                        <td class="py-2 px-4 tabular-nums font-medium text-gray-800 dark:text-gray-200"
                                            x-text="sortKey === 'spec' ? `Ø ${row.diam}` : `${row.groupKey} • Ø ${row.diam}`"></td>
                                        <td class="py-2 px-4 text-right tabular-nums text-gray-500 dark:text-gray-400" x-text="formatRp(row.oldP)"></td>
                                        <td class="py-2 px-4 text-right tabular-nums font-semibold text-gray-900 dark:text-white" x-text="formatRp(row.newP)"></td>
                                        <td class="py-2 px-4 text-right tabular-nums font-semibold"
                                            :class="row.diff > 0 ? 'text-amber-500' : (row.diff < 0 ? 'text-emerald-500' : 'text-gray-400')"
                                            x-text="(row.diff > 0 ? '+' : '') + formatRp(row.diff)"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </template>
                    </table>
                </div>

                <div class="px-5 py-3.5 bg-gray-50 dark:bg-gray-950/60 border-t border-gray-200 dark:border-white/10 flex items-center justify-end gap-2">
                    <button type="button" x-on:click="showPreview = false" class="px-3.5 py-2 rounded-lg text-xs font-medium text-gray-500 hover:bg-white/10 transition">
                        Tutup
                    </button>
                    <template x-if="previewMode === 'review'">
                        <div class="flex gap-2">
                            <button type="button" x-on:click="openReject()" class="px-3.5 py-2 rounded-lg text-xs font-medium bg-rose-500/15 hover:bg-rose-500/25 text-rose-400 border border-rose-500/30 transition">
                                Tolak (<span x-text="selectedIds.length"></span>)
                            </button>
                            <button type="button" x-on:click="approveSelected()" class="px-4 py-2 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 text-white transition">
                                Setujui (<span x-text="selectedIds.length"></span>)
                            </button>
                        </div>
                    </template>
                    <template x-if="previewMode === 'edit'">
                        <button type="button" x-on:click="submitDrafts()" class="px-4 py-2 rounded-lg text-xs font-semibold bg-amber-500 hover:bg-amber-400 text-gray-950 transition">
                            Ajukan Review (<span x-text="draftCount"></span>)
                        </button>
                    </template>
                </div>
            </div>
        </div>

        {{-- MODAL PENOLAKAN HARGA --}}
        <div x-show="showReject" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/75 backdrop-blur-sm" x-on:click="showReject = false"></div>
            <div class="relative bg-white dark:bg-gray-900 border border-gray-200 dark:border-white/10 rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-white/10 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">Tolak Pengajuan Harga</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5" x-text="`${selectedIds.length} sel akan dikembalikan ke harga lama`"></p>
                    </div>
                    <button type="button" x-on:click="showReject = false" class="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-white/10 transition">
                        <x-heroicon-m-x-mark class="w-4 h-4" />
                    </button>
                </div>
                <div class="p-5 space-y-4">
                    <div>
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mb-2">Pilih alasan cepat:</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach (['Harga terlalu tinggi', 'Tidak sesuai pasar', 'Salah input diameter', 'Menunggu evaluasi bulanan'] as $reason)
                            <button
                                type="button"
                                x-on:click="rejectReason = '{{ $reason }}'"
                                class="text-xs px-3 py-1.5 rounded-lg border transition"
                                :class="rejectReason === '{{ $reason }}' ? 'border-rose-500/60 bg-rose-500/15 text-rose-400' : 'border-gray-200 dark:border-white/10 bg-gray-50 dark:bg-white/5 text-gray-600 dark:text-gray-300'">
                                {{ $reason }}
                            </button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1.5">Catatan Tambahan (Opsional)</label>
                        <textarea x-model="rejectNote" rows="3" placeholder="Tuliskan catatan untuk tim pengaju..." class="w-full rounded-xl border border-gray-200 dark:border-white/10 bg-gray-50 dark:bg-white/5 px-3.5 py-2.5 text-sm text-gray-900 dark:text-white outline-none focus:border-amber-500 resize-none"></textarea>
                    </div>
                </div>
                <div class="px-5 py-3.5 bg-gray-50 dark:bg-gray-950/60 border-t border-gray-200 dark:border-white/10 flex items-center justify-end gap-2">
                    <button type="button" x-on:click="showReject = false" class="px-3.5 py-2 rounded-lg text-xs font-medium text-gray-500 hover:bg-white/10 transition">
                        Batal
                    </button>
                    <button type="button" x-on:click="confirmReject()" class="px-4 py-2 rounded-lg text-xs font-semibold bg-rose-600 hover:bg-rose-500 text-white transition">
                        Konfirmasi Tolak (<span x-text="selectedIds.length"></span>)
                    </button>
                </div>
            </div>
        </div>
    </div>

    @include('filament.pages.partials.riwayat-harga')
</x-filament-panels::page>