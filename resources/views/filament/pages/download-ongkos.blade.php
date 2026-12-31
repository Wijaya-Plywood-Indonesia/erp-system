<x-filament-panels::page>
    <x-filament::section heading="Periode">
        <div style="display:flex; gap:12px; flex-wrap:wrap;">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model="bulan">
                    @foreach ($this->getDaftarBulan() as $m => $nama)
                        <option value="{{ $m }}">{{ $nama }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>

            <x-filament::input.wrapper>
                <x-filament::input.select wire:model="tahun">
                    @foreach (range(now()->year - 3, now()->year) as $y)
                        <option value="{{ $y }}">{{ $y }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
    </x-filament::section>

    <x-filament::section heading="Download" description="Semua menu ongkos digabung dalam satu file Excel beserta sheet Rekap.">
        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:center;">
            <x-filament::button wire:click="unduh('wijaya')" wire:loading.attr="disabled" icon="heroicon-o-arrow-down-tray" color="success">
                Excel Wijaya
            </x-filament::button>
            <x-filament::button wire:click="unduh('wahana')" wire:loading.attr="disabled" icon="heroicon-o-arrow-down-tray" color="info">
                Excel Wahana
            </x-filament::button>
            <x-filament::button wire:click="unduhTembel" wire:loading.attr="disabled" icon="heroicon-o-arrow-down-tray" color="warning">
                Excel Tembel (Repair)
            </x-filament::button>
            <span wire:loading wire:target="unduh, unduhTembel" class="text-sm text-zinc-500">Sedang menyusun Excel, mohon tunggu…</span>
        </div>
    </x-filament::section>
</x-filament-panels::page>
