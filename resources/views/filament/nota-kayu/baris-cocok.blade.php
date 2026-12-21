{{-- resources/views/filament/nota-kayu/baris-cocok.blade.php --}}
@if ($rows->isNotEmpty())
    <div x-data="{ open: false }" style="border-top:1px solid rgba(128,128,128,.2); padding:.75rem 1rem;">
        <button
            type="button"
            x-on:click="open = ! open"
            style="display:flex; align-items:center; gap:.5rem; font-size:.875rem; background:none; border:0; cursor:pointer; color:inherit; padding:0;"
        >
            <span x-bind:style="open ? 'transform:rotate(90deg)' : ''" style="display:inline-flex; transition:transform .15s;">
                <x-filament::icon icon="heroicon-m-chevron-right" style="width:1rem; height:1rem;" />
            </span>
            <span style="font-weight:600;">{{ $rows->count() }} baris cocok</span>
            <span style="opacity:.6;">Turusan 1 sama dengan Turusan 2</span>
        </button>

        <div x-show="open" x-cloak x-collapse style="overflow-x:auto; margin-top:.75rem;">
            <table style="width:100%; font-size:.875rem; border-collapse:collapse;">
                <thead>
                    <tr style="text-align:left; opacity:.6; font-size:.75rem;">
                        <th style="padding:.4rem .5rem;">Jenis kayu</th>
                        <th style="padding:.4rem .5rem;">Lahan</th>
                        <th style="padding:.4rem .5rem;">Panjang</th>
                        <th style="padding:.4rem .5rem;">Grade</th>
                        <th style="padding:.4rem .5rem;">Diameter</th>
                        <th style="padding:.4rem .5rem; text-align:right;">Turusan 1</th>
                        <th style="padding:.4rem .5rem; text-align:right;">Turusan 2</th>
                        <th style="padding:.4rem .5rem; text-align:right;">Selisih</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr style="border-top:1px solid rgba(128,128,128,.15);">
                            <td style="padding:.4rem .5rem;">{{ $row['jenis'] }}</td>
                            <td style="padding:.4rem .5rem;">{{ $row['lahan'] }}</td>
                            <td style="padding:.4rem .5rem;">{{ $row['panjang'] }}</td>
                            <td style="padding:.4rem .5rem;">
                                <x-filament::badge color="gray" size="sm">{{ $row['grade'] }}</x-filament::badge>
                            </td>
                            <td style="padding:.4rem .5rem;">{{ $row['diameter'] }} cm</td>
                            <td style="padding:.4rem .5rem; text-align:right;">{{ number_format($row['turusan1'], 0, ',', '.') }}</td>
                            <td style="padding:.4rem .5rem; text-align:right;">{{ number_format($row['turusan2'], 0, ',', '.') }}</td>
                            <td style="padding:.4rem .5rem; text-align:right; opacity:.6;">{{ $row['selisih'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif