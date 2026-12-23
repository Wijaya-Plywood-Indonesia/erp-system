<x-filament-panels::page>
    {{-- CSS ditulis di sini supaya jalan tanpa custom theme --}}
    <style>
        .pt { --garis: #e5e7eb; --latar: #fff; --zebra: #f9fafb; --redup: #6b7280; --angka: #15803d; --grade: #1d4ed8; font-variant-numeric: tabular-nums; }
        .dark .pt { --garis: #27272a; --latar: #18181b; --zebra: #1f1f23; --redup: #a1a1aa; --angka: #4ade80; --grade: #93c5fd; }
        .pt-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
        .pt-input { height: 32px; padding: 0 10px; font-size: 13px; border: 1px solid var(--garis); border-radius: 6px; background: var(--latar); }
        .pt-btn { height: 32px; padding: 0 10px; font-size: 12px; font-weight: 600; border: 1px solid var(--garis); border-radius: 6px; background: var(--latar); cursor: pointer; }
        .pt-btn.aktif { background: #f59e0b; border-color: #f59e0b; color: #18181b; }
        .pt-kartu { margin-top: 12px; border: 1px solid var(--garis); border-radius: 10px; background: var(--latar); }
        .pt-judul { padding: 8px 12px; font-size: 14px; font-weight: 700; border-bottom: 1px solid var(--garis); }
        .pt-judul span { font-weight: 400; color: var(--redup); margin-left: 8px; }
        .pt-kolom { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(470px, 100%), 1fr)); column-gap: 20px; align-items: start; padding: 0 12px 6px; }
        [x-cloak] { display: none !important; }
        @media (max-width: 640px) { .pt-gulir { overflow-x: auto; } }
        .pt table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .pt th { padding: 6px 4px; text-align: left; font-size: 11px; font-weight: 600; color: var(--redup); }
        .pt td { padding: 3px 4px; height: 30px; border-top: 1px solid var(--garis); }
        .pt tbody tr:nth-child(even) { background: var(--zebra); }
        .pt .kanan { text-align: right; }
        .pt-ukuran { font-family: ui-monospace, monospace; white-space: nowrap; }
        .pt-grade { color: var(--grade); font-weight: 700; white-space: nowrap; }
        .pt-target { font-size: 14px; font-weight: 800; color: var(--angka); white-space: nowrap; }
        .pt-kayu { display: inline-block; margin: 1px 2px 1px 0; padding: 1px 6px; border: 1px solid var(--garis); border-radius: 5px; }
        .pt-kayu:hover, .pt-kayu:focus-visible { border-color: #f59e0b; color: #f59e0b; }
        .pt small { color: var(--redup); font-weight: 400; margin-left: 3px; }
        .pt-menu { position: relative; display: inline-block; }
        .pt-edit { display: inline-flex; padding: 4px; border-radius: 6px; color: var(--redup); cursor: pointer; }
        .pt-edit:hover, .pt-edit:focus-visible { color: #f59e0b; }
        .pt-pilihan { position: absolute; right: 0; top: 100%; z-index: 20; min-width: 140px; padding: 4px; text-align: left; background: var(--latar); border: 1px solid var(--garis); border-radius: 8px; box-shadow: 0 8px 20px rgb(0 0 0 / .3); }
        .pt-pilihan a, .pt-borongan { display: block; width: 100%; padding: 6px 8px; border-radius: 5px; text-align: left; white-space: nowrap; }
        .pt-borongan { font-weight: 700; border-bottom: 1px solid var(--garis); cursor: pointer; }
        .pt-pilihan a:hover, .pt-pilihan a:focus-visible, .pt-borongan:hover { background: var(--zebra); color: #f59e0b; }
        .pt-kosong { padding: 40px; text-align: center; color: var(--redup); }
    </style>

    <div class="pt">
        <div class="pt-bar">
            <input type="search" class="pt-input" wire:model.live.debounce.300ms="search" placeholder="Cari mesin, ukuran, jenis kayu..." aria-label="Cari target" style="width: 260px">

            @if ($this->grades->isNotEmpty())
                <span style="margin-left: auto; font-size: 12px; color: var(--redup)">Grade:</span>
                <button type="button" wire:click="pilihGrade('')" @class(['pt-btn', 'aktif' => $grade === ''])>Semua</button>
                @foreach ($this->grades as $g)
                    <button type="button" wire:key="grade-{{ $g }}" wire:click="pilihGrade(@js($g))" @class(['pt-btn', 'aktif' => $grade === $g])>{{ $g }}</button>
                @endforeach
            @endif
        </div>

        <nav class="pt-bar" style="margin-top: 8px" aria-label="Divisi" x-data="{ cari: '' }">
            <input type="search" class="pt-input" x-model="cari" placeholder="Cari divisi..." aria-label="Cari divisi" style="width: 150px">
            <button type="button" wire:click="pilihMesin('')" @class(['pt-btn', 'aktif' => $mesin_id == ''])>Semua</button>
            @foreach ($this->mesins as $m)
                <button type="button"
                    wire:key="mesin-{{ $m->id }}"
                    wire:click="pilihMesin({{ $m->id }})"
                    x-show="@js(mb_strtolower($m->nama_mesin)).includes(cari.toLowerCase())"
                    @class(['pt-btn', 'aktif' => $mesin_id == $m->id])>
                    {{ $m->nama_mesin }} <span style="font-weight: 400">{{ $m->total_target }}</span>
                </button>
            @endforeach
        </nav>

        @forelse ($this->targets as $mesin)
            <section class="pt-kartu" wire:key="kartu-{{ $mesin['nama'] }}">
                <h2 class="pt-judul">
                    {{ $mesin['nama'] }}
                    <span>{{ $mesin['total'] }} target, {{ $mesin['baris']->count() }} baris</span>
                </h2>
                <div class="pt-kolom">
                    @foreach ($mesin['baris']->chunk($mesin['baris']->count() > 12 ? (int) ceil($mesin['baris']->count() / 2) : 12) as $potongan)
                        <div class="pt-gulir">
                            <table>
                                <thead>
                                    <tr>
                                        <th>UKURAN</th>
                                        <th>GRADE</th>
                                        <th>JENIS KAYU</th>
                                        <th class="kanan">TARGET</th>
                                        <th class="kanan">ORG</th>
                                        <th class="kanan">JAM</th>
                                        <th class="kanan">AKSI</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($potongan as $b)
                                        <tr wire:key="baris-{{ $b['key'] }}">
                                            <td class="pt-ukuran">{{ $b['ukuran'] }}</td>
                                            <td class="pt-grade">
                                                {{ $b['grade'] ?: '-' }}
                                                @if ($b['shift']) <small>{{ $b['shift'] }}</small> @endif
                                            </td>
                                            <td>
                                                @foreach ($b['kayu'] as $k)
                                                    <a class="pt-kayu" href="{{ route('filament.admin.resources.targets.edit', ['record' => $k['id']]) }}" title="Ubah target {{ $k['nama'] }}">{{ $k['nama'] }}</a>
                                                @endforeach
                                                @if ($b['status'] === 'disetujui') <small>✓ disetujui</small> @endif
                                            </td>
                                            <td class="kanan">
                                                <span class="pt-target">{{ $b['target'] }}</span>
                                                @if ($b['tipe'] === 'lembar') <small>lbr</small> @endif
                                            </td>
                                            <td class="kanan">{{ $b['orang'] }}</td>
                                            <td class="kanan">{{ $b['jam'] }}</td>
                                            <td class="kanan">
                                                @if ($b['kayu']->count() === 1)
                                                    <a class="pt-edit" href="{{ route('filament.admin.resources.targets.edit', ['record' => $b['kayu'][0]['id']]) }}" title="Edit target" aria-label="Edit target">
                                                        <x-heroicon-m-pencil-square style="width: 16px; height: 16px" />
                                                    </a>
                                                @else
                                                    <div class="pt-menu" x-data="{ buka: false }" @click.outside="buka = false" @keydown.escape="buka = false">
                                                        <button type="button" class="pt-edit" @click="buka = !buka" :aria-expanded="buka" title="Edit target" aria-label="Edit target">
                                                            <x-heroicon-m-pencil-square style="width: 16px; height: 16px" />
                                                        </button>
                                                        <div class="pt-pilihan" x-show="buka" x-cloak>
                                                            <button type="button" class="pt-borongan" @click="buka = false" wire:click="mountAction('editBorongan', { ids: @js($b['kayu']->pluck('id')) })">Edit borongan</button>
                                                            @foreach ($b['kayu'] as $k)
                                                                <a href="{{ route('filament.admin.resources.targets.edit', ['record' => $k['id']]) }}">Edit {{ $k['nama'] }}</a>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="pt-kartu pt-kosong">Tidak ada target yang sesuai kriteria pencarian.</div>
        @endforelse
    </div>
</x-filament-panels::page>