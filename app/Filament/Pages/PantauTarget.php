<?php

namespace App\Filament\Pages;

use App\Models\Mesin;
use App\Models\Target;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use UnitEnum;

class PantauTarget extends Page
{
    use HasPageShield;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';
    protected static string|UnitEnum|null $navigationGroup = 'Master';
    protected static ?string $title = 'Pantau Target';

    protected string $view = 'filament.pages.pantau-target';

    #[Url]
    public $mesin_id = '';

    #[Url]
    public $search = '';

    #[Url]
    public $grade = '';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label('Buat Target')
                ->url(route('filament.admin.resources.targets.create')),
        ];
    }

    /** Ubah beberapa target (beda jenis kayu) sekaligus. */
    public function editBoronganAction(): Action
    {
        return Action::make('editBorongan')
            ->modalHeading('Edit borongan')
            ->modalSubmitActionLabel('Simpan')
            ->fillForm(function (array $arguments): array {
                $t = Target::findOrFail($arguments['ids'][0]);

                return [
                    'ids' => $arguments['ids'],
                    'target' => (float) $t->target,
                    'orang' => $t->orang,
                    'jam' => $t->jam,
                    'gaji' => (float) $t->gaji,
                ];
            })
            ->schema(fn(array $arguments): array => [
                CheckboxList::make('ids')
                    ->label('Jenis kayu yang diubah')
                    ->options(
                        Target::with('jenisKayu')
                            ->whereKey($arguments['ids'] ?? [])
                            ->get()
                            ->mapWithKeys(fn(Target $t) => [$t->id => $t->jenisKayu?->nama_kayu ?? "Target #{$t->id}"])
                            ->all()
                    )
                    ->bulkToggleable()
                    ->columns(2)
                    ->required(),
                TextInput::make('target')->numeric()->minValue(0)->required(),
                TextInput::make('orang')->label('Jumlah orang')->integer()->minValue(1)->required(),
                TextInput::make('jam')->label('Jam kerja')->integer()->minValue(1)->required(),
                TextInput::make('gaji')->numeric()->minValue(0)->required(),
            ])
            ->action(function (array $data): void {
                $targets = Target::whereKey($data['ids'])->get();

                // Ikuti hak akses TargetPolicy kalau ada
                if (Gate::getPolicyFor(Target::class)) {
                    $targets->each(fn(Target $t) => Gate::authorize('update', $t));
                }

                // Semua tersimpan, atau tidak sama sekali
                DB::transaction(fn() => $targets->each->update([
                    'target' => $data['target'],
                    'orang' => $data['orang'],
                    'jam' => $data['jam'],
                    'gaji' => $data['gaji'],
                ]));

                Notification::make()
                    ->title($targets->count() . ' target diperbarui')
                    ->success()
                    ->send();
            });
    }

    public function pilihMesin($id): void
    {
        $this->mesin_id = (string) $id;
        $this->grade = '';
    }

    public function pilihGrade(string $grade): void
    {
        $this->grade = $grade;
    }

    /** Daftar mesin yang punya target, beserta jumlahnya. */
    public function getMesinsProperty(): Collection
    {
        $jumlah = Target::query()
            ->selectRaw('id_mesin, COUNT(*) as total')
            ->groupBy('id_mesin')
            ->pluck('total', 'id_mesin');

        return Mesin::query()
            ->whereIn('id', $jumlah->keys())
            ->orderBy('nama_mesin')
            ->get(['id', 'nama_mesin'])
            ->each(fn($m) => $m->total_target = $jumlah[$m->id]);
    }

    /** Grade yang tersedia pada mesin terpilih. */
    public function getGradesProperty(): Collection
    {
        return Target::query()
            ->when($this->mesin_id, fn($q) => $q->where('id_mesin', $this->mesin_id))
            ->whereNotNull('grade')
            ->distinct()
            ->pluck('grade')
            ->map(fn($g) => mb_strtoupper(trim($g)))
            ->filter(fn($g) => $g !== '')
            ->unique()
            ->sort()
            ->values();
    }

    public function getTargetsProperty(): Collection
    {
        return Target::query()
            ->with(['mesin', 'ukuranModel', 'jenisKayu'])
            ->when($this->mesin_id, fn($q) => $q->where('id_mesin', $this->mesin_id))
            ->when($this->grade !== '', fn($q) => $q->whereRaw('UPPER(TRIM(grade)) = ?', [$this->grade]))
            ->when($this->search, function ($q) {
                $search = $this->search;
                $q->where(function ($q2) use ($search) {
                    $q2->whereHas('mesin', fn($q3) => $q3->where('nama_mesin', 'like', "%{$search}%"))
                        ->orWhereHas('jenisKayu', fn($q3) => $q3->where('nama_kayu', 'like', "%{$search}%"))
                        ->orWhere('grade', 'like', "%{$search}%")
                        ->orWhereHas('ukuranModel', function ($q3) use ($search) {
                            $q3->where('panjang', 'like', "%{$search}%")
                                ->orWhere('lebar', 'like', "%{$search}%")
                                ->orWhere('tebal', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('id_mesin')
            ->get()
            ->groupBy('id_mesin')
            ->map(fn(Collection $items) => [
                'nama' => $items->first()->mesin?->nama_mesin ?? 'Tanpa Mesin',
                'total' => $items->count(),
                'baris' => $this->gabungkan($items),
            ])
            ->sortBy('nama')
            ->values();
    }

    /**
     * Gabungkan target yang semua angkanya sama, hanya beda jenis kayu.
     * Kalau ada satu saja nilai yang berbeda, barisnya tetap terpisah.
     */
    protected function gabungkan(Collection $items): Collection
    {
        return $items
            ->groupBy(fn(Target $t) => implode('|', [
                $t->id_ukuran,
                mb_strtoupper(trim((string) $t->grade)),
                $t->shift,
                $t->target,
                $t->orang,
                $t->jam,
                $t->gaji,
                $t->status,
                $t->tipe_target,
                $t->id_kategori_barang,
            ]))
            ->map(function (Collection $sama) {
                $t = $sama->first();
                $u = $t->ukuranModel;

                return [
                    'key' => $t->id,
                    'ukuran' => $u ? "{$u->panjang}×{$u->lebar}×{$u->tebal}" : '-',
                    'urut' => [$u?->panjang, $u?->lebar, $u?->tebal],
                    'grade' => mb_strtoupper(trim((string) $t->grade)),
                    'shift' => $t->shift,
                    'target' => rtrim(rtrim(number_format((float) $t->target, 4, ',', '.'), '0'), ','),
                    'orang' => $t->orang,
                    'jam' => $t->jam,
                    'status' => $t->status,
                    'tipe' => $t->tipe_target,
                    'kayu' => $sama->sortBy('id_jenis_kayu')->map(fn(Target $r) => [
                        'id' => $r->id,
                        'nama' => $r->jenisKayu?->nama_kayu ?? $r->jenisKayu?->kode_kayu ?? '-',
                    ])->values(),
                ];
            })
            ->sortBy(fn(array $b) => [...$b['urut'], $b['grade']])
            ->values();
    }
}