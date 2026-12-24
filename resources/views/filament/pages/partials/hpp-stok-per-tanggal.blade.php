{{-- HPP stok per tanggal: semua ukuran (termasuk yang tidak dikerjakan di rentang tanggal ini dan yang stoknya habis), tampil di pop-up. Butuh variabel $hs --}}
<div class="bg-white dark:bg-gray-800 rounded-sm border {{ $hs['saran'] ? 'border-amber-300 dark:border-amber-700' : 'border-gray-200 dark:border-gray-700' }} shadow-sm mb-5 px-5 py-3 flex items-center gap-3 flex-wrap">
    <span class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">HPP stok per tanggal</span>
    <span class="text-[11px] {{ $hs['saran'] ? 'text-amber-600 dark:text-amber-400' : 'text-gray-400' }}">
        @if($hs['saran'])
            Tidak ada produksi ukuran ini di periode yang dipilih. Lihat HPP terakhirnya di sini.
        @else
            HPP average terakhir semua ukuran, termasuk yang tidak dikerjakan di rentang tanggal ini
        @endif
    </span>
    <button type="button" wire:click="toggleHppStok"
        class="ml-auto text-[10px] font-black uppercase tracking-wider px-3 py-1.5 rounded-sm border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700">
        Lihat semua
    </button>
</div>

@if($hs['aktif'])
    {{-- Tata letak pop-up memakai style langsung (bukan class Tailwind) supaya tidak bergantung pada build CSS --}}
    <div x-data="{ q: '' }"
         x-on:keydown.escape.window="$wire.set('tampilHppStok', false)"
         x-on:click.self="$wire.set('tampilHppStok', false)"
         style="position:fixed; top:0; right:0; bottom:0; left:0; z-index:9999; display:flex; align-items:center; justify-content:center; padding:16px; background:rgba(0,0,0,.5);">

        <div class="bg-white dark:bg-gray-800 rounded-sm shadow-2xl border border-gray-200 dark:border-gray-700"
             style="width:min(980px, 100%); max-height:80vh; display:flex; flex-direction:column; overflow:hidden;">

            <div class="bg-gray-50 dark:bg-gray-900 border-b border-gray-100 dark:border-gray-700"
                 style="flex:none; display:flex; align-items:center; gap:12px; flex-wrap:wrap; padding:12px 20px;">
                <div style="min-width:0;">
                    <div class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">HPP stok per tanggal</div>
                    <div class="text-[11px] text-gray-500 dark:text-gray-400">
                        Posisi per <b>{{ $hs['tanggal'] }}</b> · {{ count($hs['baris']) }} produk (semua, termasuk stok habis)
                    </div>
                </div>
                <input type="text" x-model="q" placeholder="Cari ukuran / KW / jenis..."
                    class="text-xs bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-300 rounded-sm px-3 py-1.5 outline-none"
                    style="margin-left:auto; width:220px;">
                <button type="button" wire:click="toggleHppStok"
                    class="text-[11px] font-black uppercase tracking-wider px-3 py-1.5 rounded-sm border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700">
                    Tutup &times;
                </button>
            </div>

            @if(count($hs['baris']))
                <div style="flex:1 1 auto; min-height:0; overflow:auto;">
                    <table class="w-full text-xs">
                        <thead class="bg-white dark:bg-gray-800" style="position:sticky; top:0; z-index:1;">
                            <tr class="text-[10px] font-black uppercase tracking-widest text-gray-400 border-b border-gray-100 dark:border-gray-700">
                                <th class="px-5 py-2 text-left">Jenis</th>
                                <th class="px-5 py-2 text-left">Ukuran</th>
                                <th class="px-5 py-2 text-left">KW</th>
                                <th class="px-5 py-2 text-right">Stok (m³)</th>
                                <th class="px-5 py-2 text-right">Stok (lbr)</th>
                                <th class="px-5 py-2 text-right bg-amber-50 dark:bg-amber-900/20">HPP average per m³</th>
                                <th class="px-5 py-2 text-right">Transaksi terakhir</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach($hs['baris'] as $b)
                                <tr x-show="q === '' || $el.textContent.toLowerCase().includes(q.toLowerCase())"
                                    x-on:click="$wire.pilihUkuran('{{ $b['jenis_id'] }}', '{{ $b['panjang'] }}', '{{ $b['lebar'] }}', '{{ $b['tebal'] }}'); $wire.set('tampilHppStok', false)"
                                    class="hover:bg-gray-50 dark:hover:bg-gray-900/40 tabular-nums {{ $b['stok_lbr'] <= 0 ? 'opacity-60' : '' }}"
                                    style="cursor:pointer;">
                                    <td class="px-5 py-2 font-bold text-gray-800 dark:text-gray-200">{{ $b['jenis'] }}</td>
                                    <td class="px-5 py-2 text-gray-600 dark:text-gray-300">{{ $b['ukuran'] }}</td>
                                    <td class="px-5 py-2 text-gray-600 dark:text-gray-300">{{ $b['kw'] }}</td>
                                    <td class="px-5 py-2 text-right text-gray-500">{{ number_format($b['stok_m3'], 2, ',', '.') }}</td>
                                    <td class="px-5 py-2 text-right text-gray-500">
                                        {{ number_format($b['stok_lbr'], 0, ',', '.') }}
                                        @if($b['stok_lbr'] <= 0) <span class="text-[9px] font-black uppercase text-gray-400">habis</span> @endif
                                    </td>
                                    <td class="px-5 py-2 text-right font-black text-amber-700 dark:text-amber-400 bg-amber-50/40 dark:bg-amber-900/10">
                                        {{ number_format($b['hpp'], 0, ',', '.') }}
                                    </td>
                                    <td class="px-5 py-2 text-right text-gray-500">{{ $b['terakhir'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="text-[10px] text-gray-400 border-t border-gray-100 dark:border-gray-700"
                     style="flex:none; padding:8px 20px;">
                    HPP average = rata-rata nilai stok setelah transaksi terakhir produk itu. Produk yang stoknya habis tetap menampilkan HPP terakhirnya; angka 0 berarti transaksi terakhirnya belum berHPP.
                    Klik satu baris untuk melihat log ukuran itu (jendela ini akan menutup). Esc atau klik area gelap juga menutup.
                </div>
            @else
                <div class="text-sm text-gray-400" style="padding:32px 20px;">Belum ada transaksi sampai tanggal ini untuk filter tersebut.</div>
            @endif
        </div>
    </div>
@endif
