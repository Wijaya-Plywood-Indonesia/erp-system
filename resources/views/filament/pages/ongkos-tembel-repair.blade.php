<x-filament-panels::page>
    <x-filament::section heading="Periode">
        <div style="display:flex; gap:12px; flex-wrap:wrap;">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="bulan">
                    @foreach (range(1, 12) as $m)
                        <option value="{{ $m }}">{{ \Carbon\Carbon::create(2000, $m, 1)->locale('id')->translatedFormat('F') }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="tahun">
                    @foreach (range(now()->year - 3, now()->year) as $y)
                        <option value="{{ $y }}">{{ $y }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
    </x-filament::section>

    @php
        $n = fn ($v, $d = 0) => $v === null ? '-' : number_format($v, $d, ',', '.');
        $sel = 'border:1px solid rgba(128,128,128,.4); padding:4px 8px; text-align:center; white-space:nowrap;';
    @endphp

    @forelse ($blok as $b)
        <x-filament::section :heading="'ONGKOS TEMBEL '.$b['p'].'x'.$b['l'].'x'.$b['t'].' '.$b['jenis'].' kw '.strtoupper($b['kw'])">
            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; font-size:12px;">
                    <tr>
                        @foreach (['Tanggal', 'byk', 'm3', 'TTL PKJ', 'HARGA', 'TTL SOLASI', 'harga SOLASI', 'solasi/m3', 'solasi/lbr', 'ONGKOS PER M3', 'ONGKOS PER M3+SOLASI', 'ongkos pkj/hasil', 'per lbr+solasi', 'Ket'] as $judul)
                            <th style="{{ $sel }}">{{ $judul }}</th>
                        @endforeach
                    </tr>
                    @foreach ($b['hari'] as $tgl => $h)
                        <tr>
                            <td style="{{ $sel }}">{{ \Carbon\Carbon::parse($tgl)->format('d-M') }}</td>
                            <td style="{{ $sel }}">{{ $n($h['byk']) }}</td>
                            <td style="{{ $sel }}">{{ $n($h['m3'], 4) }}</td>
                            <td style="{{ $sel }}">{{ (float) $h['pkj'] }}</td>
                            <td style="{{ $sel }}">{{ $n($h['upah']) }}</td>
                            <td style="{{ $sel }}">{{ $n($h['roll'], 2) }}</td>
                            @foreach (['harga_solasi', 'solasi_m3', 'solasi_lbr', 'per_m3', 'per_m3_solasi', 'per_lbr', 'per_lbr_solasi'] as $k)
                                <td style="{{ $sel }}">{{ $n($h[$k]) }}</td>
                            @endforeach
                            <td style="{{ $sel }} text-align:left;">{{ $h['ket'] }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </x-filament::section>
    @empty
        <x-filament::section>Tidak ada data tembel pada bulan ini.</x-filament::section>
    @endforelse
</x-filament-panels::page>
