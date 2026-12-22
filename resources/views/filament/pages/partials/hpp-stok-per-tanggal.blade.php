{{-- HPP stok per tanggal: semua ukuran, termasuk yang tidak dikerjakan di rentang tanggal ini. Butuh variabel $hs --}}
<div class="bg-white dark:bg-gray-800 rounded-sm border border-gray-200 dark:border-gray-700 overflow-hidden shadow-sm mb-5">
    <div class="px-5 py-3 flex items-center gap-3 flex-wrap bg-gray-50 dark:bg-gray-900">
        <span class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">HPP stok per tanggal</span>
        <span class="text-[11px] text-gray-400">HPP average terakhir tiap ukuran, termasuk yang tidak dikerjakan di rentang tanggal ini</span>
        @if(! $hs['aktif'] || $hs['manual'])
            <button type="button" wire:click="toggleHppStok"
                class="ml-auto text-[10px] font-black uppercase tracking-wider px-3 py-1 rounded-sm border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800">
                {{ $hs['manual'] ? 'Sembunyikan' : 'Tampilkan' }}
            </button>
        @endif
    </div>

    @if($hs['aktif'])
        <div class="px-5 py-2 text-[11px] text-gray-500 dark:text-gray-400 border-t border-gray-100 dark:border-gray-700">
            Posisi per <b>{{ $hs['tanggal'] }}</b> (akhir rentang tanggal yang dipilih). Pakai filter jenis kayu, ukuran, dan KW di atas untuk mempersempit.
        </div>
        @if(count($hs['baris']))
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="text-[10px] font-black uppercase tracking-widest text-gray-400 border-y border-gray-100 dark:border-gray-700">
                            <th class="px-5 py-2 text-left">Jenis</th>
                            <th class="px-5 py-2 text-left">Ukuran</th>
                            <th class="px-5 py-2 text-left">KW</th>
                            <th class="px-5 py-2 text-right">Stok (m³)</th>
                            <th class="px-5 py-2 text-right">Stok (lbr)</th>
                            <th class="px-5 py-2 text-right bg-amber-50/50 dark:bg-amber-900/10">HPP average per m³</th>
                            <th class="px-5 py-2 text-right">Transaksi terakhir</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach($hs['baris'] as $b)
                            <tr wire:click="pilihUkuran('{{ $b['jenis_id'] }}', '{{ $b['panjang'] }}', '{{ $b['lebar'] }}', '{{ $b['tebal'] }}')"
                                class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-900/40 tabular-nums {{ $b['stok_lbr'] <= 0 ? 'opacity-60' : '' }}">
                                <td class="px-5 py-2 font-bold text-gray-800 dark:text-gray-200">{{ $b['jenis'] }}</td>
                                <td class="px-5 py-2 text-gray-600 dark:text-gray-300">{{ $b['ukuran'] }}</td>
                                <td class="px-5 py-2 text-gray-600 dark:text-gray-300">{{ $b['kw'] }}</td>
                                <td class="px-5 py-2 text-right text-gray-500">{{ number_format($b['stok_m3'], 2, ',', '.') }}</td>
                                <td class="px-5 py-2 text-right text-gray-500">
                                    {{ number_format($b['stok_lbr'], 0, ',', '.') }}
                                    @if($b['stok_lbr'] <= 0) <span class="text-[9px] font-black uppercase text-gray-400">habis</span> @endif
                                </td>
                                <td class="px-5 py-2 text-right font-black text-amber-700 dark:text-amber-400 bg-amber-50/30 dark:bg-amber-900/5">
                                    {{ number_format($b['hpp'], 0, ',', '.') }}
                                </td>
                                <td class="px-5 py-2 text-right text-gray-500">{{ $b['terakhir'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-2 text-[10px] text-gray-400 border-t border-gray-100 dark:border-gray-700">
                HPP average = rata-rata nilai stok setelah transaksi terakhir produk itu. Produk yang stoknya habis tetap menampilkan HPP terakhirnya; angka 0 berarti transaksi terakhirnya belum berHPP. Klik satu baris untuk melihat log ukuran itu.
            </div>
        @else
            <div class="px-5 py-5 text-sm text-gray-400">Belum ada transaksi veneer jadi sampai tanggal ini untuk filter tersebut.</div>
        @endif
    @endif
</div>
