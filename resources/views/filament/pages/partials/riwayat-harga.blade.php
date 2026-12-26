<div
    wire:ignore
    x-data="{
        open: false, loading: false, error: false,
        rows: [], limit: 50, hasMore: false,
        search: '', filter: 'semua',

        show() { this.open = true; this.rows = []; this.hasMore = false; this.load(); },

        async load() {
            this.loading = true;
            this.error = false;
            try {
                const res = await $wire.getPriceHistory(this.limit);
                this.rows = res.rows;
                this.hasMore = res.hasMore;
            } catch (e) {
                this.error = true;
            }
            this.loading = false;
        },

        more() { this.limit += 50; this.load(); },

        rp(n) { return n === null ? '—' : 'Rp ' + Number(n).toLocaleString('id-ID'); },

        get groups() {
            const q = this.search.toLowerCase();
            const map = {};
            this.rows
                .filter(r => this.filter === 'semua' || r.type === this.filter)
                .filter(r => `${r.spec} ${r.diam} ${r.petugas}`.toLowerCase().includes(q))
                .forEach(r => (map[r.date] ??= []).push(r));
            return Object.entries(map);
        }
    }"
    x-on:open-riwayat.window="show()"
    x-on:keydown.escape.window="open = false">

    <div x-show="open" x-cloak class="fixed inset-0 z-50">
        <div x-show="open" x-transition.opacity class="absolute inset-0 bg-black/60" x-on:click="open = false"></div>

        <div
            x-show="open"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="translate-x-full"
            role="dialog" aria-modal="true" aria-label="Riwayat harga kayu"
            class="absolute inset-y-0 right-0 flex w-full max-w-md flex-col border-l border-gray-200 bg-white shadow-2xl dark:border-white/10 dark:bg-gray-900">

            <div class="space-y-3 border-b border-gray-200 p-4 dark:border-white/10">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white">Riwayat Harga</h3>
                    <button type="button" x-on:click="open = false" aria-label="Tutup" class="rounded-lg p-1.5 text-gray-400 hover:bg-gray-100 dark:hover:bg-white/10">
                        <x-heroicon-m-x-mark class="h-5 w-5" />
                    </button>
                </div>

                <input type="search" x-model="search" placeholder="Cari kayu, diameter, atau petugas..."
                    class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-900 outline-none focus:border-amber-500 dark:border-white/10 dark:bg-white/5 dark:text-white">

                <div class="flex gap-2">
                    <template x-for="[key, label] in [['semua', 'Semua'], ['acc', 'Disetujui'], ['tolak', 'Ditolak']]" :key="key">
                        <button type="button" x-on:click="filter = key" x-text="label"
                            class="rounded-full border px-3 py-1 text-xs font-medium"
                            :class="filter === key ? 'border-amber-500 bg-amber-500 text-gray-950' : 'border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400'"></button>
                    </template>
                </div>
            </div>

            <div class="flex-1 overflow-y-auto p-4">
                <div x-show="error" class="py-6 text-center text-sm text-rose-500">
                    Riwayat gagal dimuat.
                    <button type="button" x-on:click="load()" class="underline">Coba lagi</button>
                </div>

                <p x-show="!loading && !error && groups.length === 0" class="py-10 text-center text-sm text-gray-400">
                    Belum ada riwayat yang cocok.
                </p>

                <template x-for="[date, items] in groups" :key="date">
                    <div class="mb-5">
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-gray-400" x-text="date"></p>

                        <template x-for="r in items" :key="r.id">
                            <div class="mb-2 rounded-xl border border-gray-200 p-3 dark:border-white/10">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="text-sm font-semibold text-gray-900 dark:text-white" x-text="r.spec"></p>
                                        <p class="text-xs text-gray-500" x-text="`Ø ${r.diam}`"></p>
                                    </div>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                        :class="r.type === 'acc' ? 'bg-emerald-500/15 text-emerald-500' : 'bg-rose-500/15 text-rose-500'"
                                        x-text="r.type === 'acc' ? 'Disetujui' : 'Ditolak'"></span>
                                </div>

                                <div class="mt-3 grid grid-cols-2 gap-2 text-sm tabular-nums">
                                    <div class="rounded-lg bg-gray-50 p-2 dark:bg-white/5">
                                        <p class="text-[10px] uppercase text-gray-400" x-text="r.type === 'acc' ? 'Sebelum' : 'Harga tetap'"></p>
                                        <p class="text-gray-600 dark:text-gray-300" x-text="rp(r.old)"></p>
                                    </div>
                                    <div class="rounded-lg bg-gray-50 p-2 dark:bg-white/5">
                                        <p class="text-[10px] uppercase text-gray-400" x-text="r.type === 'acc' ? 'Sesudah' : 'Usulan ditolak'"></p>
                                        <p class="font-semibold text-gray-900 dark:text-white" :class="r.type === 'tolak' && 'line-through opacity-60'" x-text="rp(r.new)"></p>
                                    </div>
                                </div>

                                <p x-show="r.type === 'acc' && r.old !== null && r.new !== null" class="mt-2 text-xs font-semibold"
                                    :class="r.new > r.old ? 'text-amber-500' : 'text-emerald-500'"
                                    x-text="(r.new > r.old ? '▲ Naik ' : '▼ Turun ') + rp(Math.abs(r.new - r.old))"></p>

                                <p x-show="r.note" class="mt-2 text-xs text-rose-500" x-text="`Alasan: ${r.note}`"></p>
                                <p class="mt-2 text-[11px] text-gray-400" x-text="`${r.petugas} • ${r.time}`"></p>
                            </div>
                        </template>
                    </div>
                </template>

                {{-- SKELETON --}}
                <div x-show="loading" role="status" class="animate-pulse motion-reduce:animate-none">
                    <span class="sr-only">Memuat riwayat...</span>
                    <div class="mb-2 h-3 w-20 rounded bg-gray-200 dark:bg-white/10"></div>

                    @for ($i = 0; $i < 3; $i++)
                        <div aria-hidden="true" class="mb-2 rounded-xl border border-gray-200 p-3 dark:border-white/10">
                        <div class="flex items-start justify-between">
                            <div class="space-y-2">
                                <div class="h-3.5 w-44 rounded bg-gray-200 dark:bg-white/10"></div>
                                <div class="h-3 w-24 rounded bg-gray-100 dark:bg-white/5"></div>
                            </div>
                            <div class="h-4 w-16 rounded-full bg-gray-200 dark:bg-white/10"></div>
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <div class="h-14 rounded-lg bg-gray-100 dark:bg-white/5"></div>
                            <div class="h-14 rounded-lg bg-gray-100 dark:bg-white/5"></div>
                        </div>
                        <div class="mt-3 h-3 w-28 rounded bg-gray-200 dark:bg-white/10"></div>
                        <div class="mt-2 h-2.5 w-36 rounded bg-gray-100 dark:bg-white/5"></div>
                </div>
                @endfor
            </div>

            <button type="button" x-show="hasMore && !loading" x-on:click="more()"
                class="w-full rounded-lg border border-gray-200 py-2 text-xs font-medium text-gray-500 dark:border-white/10">
                Muat lebih banyak
            </button>
        </div>
    </div>
</div>
</div>