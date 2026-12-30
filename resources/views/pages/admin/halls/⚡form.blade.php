<?php

use App\Actions\Hall\SaveHall;
use App\Enums\SeatType;
use App\Models\Cinema;
use App\Models\Hall;
use App\Models\Seat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::admin')] class extends Component
{
    private const MAX_ROWS = 40;

    private const MAX_SEATS_PER_ROW = 40;

    /** In half-seat steps. */
    private const MAX_WIDTH = 240;

    public ?Hall $hall = null;

    public string $name = '';

    public int|string|null $cinema_id = null;

    public bool $is_active = true;

    public function mount(?Hall $hall = null): void
    {
        if (! $hall?->exists) {
            $this->hall = null;
            $this->cinema_id = $this->cinemas->first()?->id;

            return;
        }

        $this->fill($hall->only(['name', 'cinema_id', 'is_active']));
    }

    /**
     * @return Collection<int, Cinema>
     */
    #[Computed]
    public function cinemas(): Collection
    {
        return Cinema::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function isLocked(): bool
    {
        return $this->hall?->hasTicketsForUpcomingShows() ?? false;
    }

    /**
     * The saved seats row by row, from the screen back. Empty for a new hall.
     *
     * @return list<array{section: string|null, seats: list<array{id: int, x: int, type: string, active: bool}>}>
     */
    public function rows(): array
    {
        return $this->hall?->seats()->orderBy('grid_y')->orderBy('grid_x')->get()
            ->groupBy('grid_y')
            ->map(fn (Collection $row) => [
                'section' => $row->first()->section,
                'seats' => $row->map(fn (Seat $seat) => [
                    'id' => $seat->id,
                    'x' => $seat->grid_x,
                    'type' => $seat->type->value,
                    'active' => $seat->is_active,
                ])->values()->all(),
            ])->values()->all() ?? [];
    }

    /**
     * @param  array<int, mixed>  $rows
     */
    public function save(array $rows, SaveHall $saveHall): bool
    {
        $this->name = trim($this->name);

        $attributes = $this->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('halls', 'name')->where('cinema_id', $this->cinema_id)->ignore($this->hall)],
            'cinema_id' => ['required', 'integer', Rule::exists('cinemas', 'id')],
            'is_active' => ['boolean'],
        ], [
            'name.unique' => __('There is already a hall with this name.'),
            'cinema_id.required' => __('Add a cinema before adding halls.'),
        ]);

        $plan = $this->validatedPlan($rows);

        if (! $this->is_active && $this->hall?->showtimes()->ahead()->exists()) {
            $this->addError('is_active', __('This hall has shows coming up. Move or cancel them before closing it.'));

            return false;
        }

        $hall = $saveHall->handle($this->hall ?? new Hall, [
            'cinema_id' => (int) $attributes['cinema_id'],
            'name' => $attributes['name'],
            'is_active' => $attributes['is_active'],
        ], $plan);

        session()->flash('status', __('“:name” was saved.', ['name' => $hall->name]));
        $this->redirectRoute('admin.halls.index');

        return true;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return list<array{section: string|null, seats: list<array{id: int|null, x: int, type: string, active: bool}>}>
     */
    private function validatedPlan(array $rows): array
    {
        $plan = Validator::make(['seats' => $rows], [
            'seats' => ['required', 'array', 'list', 'max:'.self::MAX_ROWS],
            'seats.*' => ['array:section,seats'],
            'seats.*.section' => ['nullable', 'string', 'max:50'],
            'seats.*.seats' => ['required', 'array', 'list', 'max:'.self::MAX_SEATS_PER_ROW],
            'seats.*.seats.*' => ['array:id,x,type,active'],
            'seats.*.seats.*.id' => ['nullable', 'integer'],
            'seats.*.seats.*.x' => ['required', 'integer', 'between:1,'.self::MAX_WIDTH],
            'seats.*.seats.*.type' => ['required', Rule::enum(SeatType::class)],
            'seats.*.seats.*.active' => ['required', 'boolean'],
        ], [
            'seats.required' => __('Add at least one seat.'),
            'seats.*.section.max' => __('Use a shorter section name, up to 50 letters.'),
            'seats.*.seats.*.x.between' => __('The hall is too wide. Move the rows closer together.'),
        ])->validate()['seats'];

        return array_map(function (array $row): array {
            $nextFree = 1;

            foreach (collect($row['seats'])->sortBy('x') as $seat) {
                if ($seat['x'] < $nextFree) {
                    throw ValidationException::withMessages(['seats' => __('Two seats overlap. Reload the page and try again.')]);
                }

                $nextFree = $seat['x'] + SeatType::from($seat['type'])->width();
            }

            return [
                'section' => $row['section'] ?? null,
                'seats' => array_map(fn (array $seat) => ['id' => $seat['id'] ?? null, ...$seat], $row['seats']),
            ];
        }, $plan);
    }

    public function delete(): void
    {
        abort_if($this->hall === null, 404);

        if ($this->hall->showtimes()->exists()) {
            $this->addError('delete', __('This hall has shows, so it can’t be deleted. Close it instead.'));

            return;
        }

        DB::transaction(function (): void {
            $this->hall->seats()->delete();
            $this->hall->delete();
        });

        session()->flash('status', __('“:name” was deleted.', ['name' => $this->hall->name]));
        $this->redirectRoute('admin.halls.index');
    }

    public function render(): mixed
    {
        return $this->view()->title($this->hall->name ?? __('Add hall'));
    }
};
?>

<div
    x-data="hallEditor({ rows: @js($this->rows()), locked: @js($this->isLocked), widths: @js(collect(App\Enums\SeatType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->width()])) })"
    x-on:pointerup.window="painting = false"
    x-on:beforeunload.window="dirty && $event.preventDefault()"
    class="flex flex-col gap-6"
>
    @vite('resources/js/hall-editor.js')

    <div>
        <a href="{{ route('admin.halls.index') }}" class="text-ink-soft underline-offset-2 hover:text-ink hover:underline">{{ __('Halls') }}</a>
        <x-admin.page-header :title="$hall?->name ?? __('Add hall')" class="mt-1" />
    </div>

    <form x-on:submit.prevent="save" class="flex flex-col gap-6">
        <div class="flex flex-wrap items-start gap-x-8 gap-y-5">
            <x-ui.input wire:model="name" name="name" :label="__('Name')" placeholder="{{ __('Hall 1') }}" required class="sm:w-64" />

            @if ($this->cinemas->count() > 1)
                <x-ui.select wire:model="cinema_id" name="cinema_id" :label="__('Cinema')">
                    @foreach ($this->cinemas as $cinema)
                        <option value="{{ $cinema->id }}">{{ $cinema->name }}</option>
                    @endforeach
                </x-ui.select>
            @endif

            <div class="sm:pt-9">
                <label class="flex items-center gap-2.5">
                    <input type="checkbox" wire:model="is_active" class="size-4.5 accent-velvet">
                    {{ __('Open for shows') }}
                </label>
                @error('is_active') <p class="mt-1 text-alert">{{ $message }}</p> @enderror
                @error('cinema_id') <p class="mt-1 text-alert">{{ $message }}</p> @enderror
            </div>
        </div>

        @if ($this->isLocked)
            <p class="border-l-4 border-ink bg-lightbox px-4 py-2.5 text-[#1c1516]">
                {{ __('Tickets are sold for upcoming shows. You can change seat types and mark broken seats, but not add or remove seats.') }}
            </p>
        @endif

        <section wire:ignore aria-label="{{ __('Seating plan') }}" class="bg-board">
            @if (! $hall)
                <div class="flex flex-wrap items-center gap-x-5 gap-y-1 border-b border-rail px-4 py-2 sm:px-5">
                    <span class="text-ink-soft">{{ __('Start from') }}</span>
                    @foreach (['straight' => __('Straight rows'), 'fan' => __('Wider at the back'), 'balcony' => __('With a balcony')] as $shape => $label)
                        <button type="button" x-on:click="useShape('{{ $shape }}')" class="h-11 font-semibold underline underline-offset-2">{{ $label }}</button>
                    @endforeach
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-x-6 gap-y-2 border-b border-rail px-4 py-3 sm:px-5">
                <div role="group" aria-label="{{ __('Choose what to place') }}" class="flex flex-wrap gap-1.5">
                    @foreach ([...collect(App\Enums\SeatType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()]), 'broken' => __('Broken'), 'gap' => __('Aisle')] as $tool => $label)
                        <button
                            type="button"
                            x-on:click="tool = '{{ $tool }}'"
                            x-bind:aria-pressed="tool === '{{ $tool }}'"
                            @if ($tool === 'gap') x-bind:disabled="locked" @endif
                            class="flex h-11 items-center gap-2 border border-transparent px-2.5 focus-visible:outline-2 focus-visible:outline-ink disabled:opacity-40 aria-pressed:border-ink aria-pressed:font-semibold"
                        >
                            <span class="seat h-5 w-5 data-[type=recliner]:w-7 data-[type=sofa]:w-9" data-type="{{ $tool }}"></span>
                            {{ $label }}
                        </button>
                    @endforeach
                </div>

                <button type="button" x-on:click="undo" x-bind:disabled="! history.length" class="h-11 font-semibold underline underline-offset-2 disabled:no-underline disabled:opacity-40">{{ __('Undo') }}</button>
            </div>

            <div class="flex min-h-15 flex-wrap items-center gap-x-5 gap-y-1 border-b border-rail px-4 py-2 sm:px-5">
                <p x-show="! row" class="text-ink-soft">{{ __('Click or drag across seats to paint them. Click a row letter to change that row.') }}</p>

                <template x-if="row">
                    <div class="contents">
                        <h2 class="font-sign text-2xl leading-none font-semibold" x-text="`{{ __('Row') }} ${rowLabel}`"></h2>

                        <div x-show="! locked" class="flex items-center">
                            <button type="button" x-on:click="removeSeat" aria-label="{{ __('Remove the last seat') }}" class="size-11 border border-ink-soft text-xl leading-none hover:bg-floor">&minus;</button>
                            <span class="min-w-22 px-2 text-center tabular-nums" x-text="`${row.cells.filter((cell) => cell.type).length} {{ __('seats') }}`"></span>
                            <button type="button" x-on:click="addSeat" aria-label="{{ __('Add a seat') }}" class="size-11 border border-ink-soft text-xl leading-none hover:bg-floor">+</button>
                        </div>

                        <div class="flex items-center">
                            <button type="button" x-on:click="move(-1)" aria-label="{{ __('Move half a seat left') }}" title="{{ __('Move half a seat left') }}" class="grid size-11 place-items-center border border-ink-soft hover:bg-floor"><x-ui.icon name="chevron-down" class="size-5 rotate-90" /></button>
                            @foreach (['left' => __('Left'), 'centre' => __('Centre'), 'right' => __('Right')] as $side => $label)
                                <button type="button" x-on:click="align('{{ $side }}')" class="h-11 border-y border-ink-soft px-2.5 hover:bg-floor">{{ $label }}</button>
                            @endforeach
                            <button type="button" x-on:click="move(1)" aria-label="{{ __('Move half a seat right') }}" title="{{ __('Move half a seat right') }}" class="grid size-11 place-items-center border border-ink-soft hover:bg-floor"><x-ui.icon name="chevron-down" class="size-5 -rotate-90" /></button>
                        </div>

                        <button type="button" x-on:click="fillRow" class="h-11 font-semibold underline underline-offset-2">{{ __('Paint whole row') }}</button>
                        <button type="button" x-show="! locked" x-on:click="copyRow(selected.s, selected.r)" class="h-11 font-semibold underline underline-offset-2">{{ __('Copy row') }}</button>
                        <button type="button" x-show="! locked" x-on:click="removeRow" class="h-11 font-semibold text-alert underline underline-offset-2">{{ __('Remove row') }}</button>
                    </div>
                </template>
            </div>

            <div class="overflow-x-auto px-4 py-5 sm:px-5">
                <div class="mx-auto w-max select-none">
                    <div class="mb-5 ml-10 text-center text-sm text-ink-soft">
                        <div class="mx-auto h-3 w-4/5 rounded-[50%] border-t-4 border-ink"></div>
                        {{ __('Screen') }}
                    </div>

                    <template x-for="(section, s) in sections" x-bind:key="s">
                        <div class="not-first:mt-6">
                            <input
                                type="text"
                                x-show="sections.length > 1 || section.name"
                                x-model="section.name"
                                x-on:change="dirty = true"
                                maxlength="50"
                                aria-label="{{ __('Section name') }}"
                                class="mb-2 ml-10 block w-60 border-b border-rail bg-transparent font-sign text-xl font-semibold focus:border-ink focus:outline-none"
                            >

                            <template x-for="(line, r) in section.rows" x-bind:key="r">
                                <div class="mb-1 flex" x-bind:class="row === line && 'bg-floor'">
                                    <button
                                        type="button"
                                        x-on:click="select(s, r)"
                                        x-bind:aria-pressed="row === line"
                                        x-bind:aria-label="`{{ __('Change row') }} ${label(s, r) || r + 1}`"
                                        x-text="label(s, r) || '·'"
                                        class="mr-1 h-8 w-9 shrink-0 font-semibold hover:bg-floor aria-pressed:bg-ink aria-pressed:text-board"
                                    ></button>
                                    <div class="flex" x-bind:style="{ marginLeft: `${offset(line) * 1.125}rem` }">
                                        <template x-for="(cell, c) in line.cells" x-bind:key="c">
                                            <button
                                                type="button"
                                                x-on:pointerdown="startStroke($event, cell)"
                                                x-on:pointerenter="continueStroke(cell)"
                                                x-on:click="press($event, cell)"
                                                x-bind:data-type="look(cell)"
                                                x-bind:aria-label="describe(s, r, c)"
                                                x-bind:style="{ width: `${cellWidth(cell) * 1.125 - 0.25}rem` }"
                                                x-text="cell.type ? number(line, c) : ''"
                                                class="seat mr-1 h-8 shrink-0 text-xs font-medium tabular-nums hover:outline-2 hover:outline-ink focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ink"
                                            ></button>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            <button type="button" x-show="! locked" x-on:click="copyRow(s, section.rows.length - 1)" class="mt-1 ml-10 h-10 font-semibold underline underline-offset-2">{{ __('Add row') }}</button>
                        </div>
                    </template>

                    <button type="button" x-show="! locked" x-on:click="addSection" class="mt-2 ml-10 h-10 font-semibold underline underline-offset-2">{{ __('Add a balcony or section') }}</button>
                </div>
            </div>

            <dl class="flex flex-wrap gap-x-7 gap-y-1 border-t border-rail px-4 py-3 sm:px-5">
                @foreach (['sale' => __('Seats for sale'), ...collect(App\Enums\SeatType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()]), 'broken' => __('Broken')] as $type => $label)
                    <div @class(['flex gap-2', 'text-ink-soft' => $type !== 'sale', 'font-semibold' => $type === 'sale'])>
                        <dt>{{ $label }}</dt>
                        <dd x-text="totals.{{ $type }}" class="tabular-nums"></dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <div class="sticky bottom-0 -mx-4 flex flex-wrap items-center gap-3 border-t border-rail bg-floor px-4 py-4 sm:mx-0 sm:px-0">
            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ __('Save hall') }}</span>
                <span wire:loading wire:target="save">{{ __('Saving…') }}</span>
            </x-ui.button>
            <x-ui.button variant="secondary" :href="route('admin.halls.index')">{{ __('Cancel') }}</x-ui.button>

            @if ($hall)
                <x-ui.button variant="danger" class="ml-auto" wire:click="delete" wire:confirm="{{ __('Delete “:name” and its seating plan? This can’t be undone.', ['name' => $hall->name]) }}">{{ __('Delete') }}</x-ui.button>
            @endif

            @if ($errors->any())
                <p role="alert" class="w-full text-alert">{{ $errors->first('delete') ?: ($errors->first('seats') ?: __('Check the fields marked in red.')) }}</p>
            @endif
        </div>
    </form>
</div>
