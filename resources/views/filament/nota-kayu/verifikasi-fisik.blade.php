{{-- resources/views/filament/nota-kayu/verifikasi-fisik.blade.php --}}
<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:.5rem;">
    @foreach ($cards as $card)
        @php
            $ok = $card['ok'];
            $border = $ok ? 'rgba(128,128,128,.3)' : 'var(--danger-200, #fecaca)';
            $bg = $ok ? 'transparent' : 'var(--danger-50, #fef2f2)';
            $valueColor = $ok ? 'inherit' : 'var(--danger-700, #b91c1c)';
            $noteColor = $ok ? 'var(--success-600, #16a34a)' : 'var(--danger-600, #dc2626)';
        @endphp

        <div style="border:1px solid {{ $border }}; background:{{ $bg }}; border-radius:.5rem; padding:.4rem .75rem;">
            {{-- Baris 1: label di kiri, status di kanan --}}
            <div style="display:flex; align-items:center; justify-content:space-between; gap:.5rem;">
                <span style="font-size:.7rem; opacity:.7;">{{ $card['label'] }}</span>

                <span style="display:flex; align-items:center; gap:.25rem; font-size:.7rem; color:{{ $noteColor }};">
                    <x-filament::icon
                        :icon="$ok ? 'heroicon-m-check-circle' : 'heroicon-m-exclamation-triangle'"
                        style="width:.9rem; height:.9rem;"
                    />
                    <span>{{ $card['note'] }}</span>
                </span>
            </div>

            {{-- Baris 2: batang dan kubikasi sebaris --}}
            <div style="display:flex; align-items:baseline; gap:.3rem; color:{{ $valueColor }};">
                <span style="font-size:1.25rem; font-weight:700; line-height:1.4;">{{ $card['btg'] }}</span>
                <span style="font-size:.7rem; opacity:.7;">btg</span>

                @if ($card['kubikasi'])
                    <span style="margin-left:.6rem; font-size:.8rem; opacity:.85;">{{ $card['kubikasi'] }} m³</span>
                @endif
            </div>
        </div>
    @endforeach
</div>