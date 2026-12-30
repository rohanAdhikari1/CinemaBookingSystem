<?php

use App\Actions\Showtime\SaveShowtime;
use App\Enums\MovieStatus;
use App\Enums\SeatType;
use App\Enums\ShowtimeFormat;
use App\Enums\ShowtimeStatus;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\ShowtimePrice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::admin')] class extends Component
{
    public ?Showtime $showtime = null;

    public int|string|null $movie_id = null;

    public int|string|null $hall_id = null;

    public string $date = '';

    public string $time = '';

    public string $format = '2d';

    public ?string $language = null;

    public ?string $booking_opens_on = null;

    /** @var array<string, int|string|null> Rupees by seat type */
    public array $prices = [];

    public function mount(?Showtime $showtime = null): void
    {
        if (! $showtime?->exists) {
            $this->showtime = null;
            $this->hall_id = $this->halls->find(request()->integer('hall'))->id ?? $this->halls->first()?->id;
            $this->date = request()->string('day')->toString() ?: today()->toDateString();
            $this->time = request()->string('time')->toString();
            $this->time = $this->parsedTime()?->format('g:i A') ?? $this->time;
            $this->prices = $this->usualPrices();

            return;
        }

        abort_unless($showtime->status === ShowtimeStatus::Scheduled && $showtime->starts_at->isFuture(), 404);

        $this->fill($showtime->only(['movie_id', 'hall_id', 'language']));
        $this->date = $showtime->starts_at->toDateString();
        $this->time = $showtime->starts_at->format('g:i A');
        $this->format = $showtime->format->value;
        $this->booking_opens_on = $showtime->booking_opens_at->toDateString();
        $this->prices = $showtime->prices->mapWithKeys(fn (ShowtimePrice $price) => [$price->seat_type->value => intdiv($price->price, 100)])->all()
            + $this->usualPrices();
    }

    /**
     * @return Collection<int, Movie>
     */
    #[Computed]
    public function movies(): Collection
    {
        return Movie::query()
            ->where(fn (Builder $movies) => $movies->published()->orWhere('id', $this->showtime?->movie_id))
            ->orderBy('title')
            ->get();
    }

    /**
     * @return Collection<int, Hall>
     */
    #[Computed]
    public function halls(): Collection
    {
        return Hall::query()->where('is_active', true)->with('cinema:id,name')->orderBy('cinema_id')->orderBy('name')->get();
    }

    /**
     * The seat types in the chosen hall, which each need a price.
     *
     * @return array<int, SeatType>
     */
    #[Computed]
    public function seatTypes(): array
    {
        $used = $this->halls->find((int) $this->hall_id)?->seats()->distinct()->pluck('type');

        return array_values(array_filter(SeatType::cases(), fn (SeatType $type) => $used?->contains($type) ?? false));
    }

    #[Computed]
    public function isLocked(): bool
    {
        return $this->showtime?->bookings()->exists() ?? false;
    }

    /**
     * When the show starts, the movie finishes and the hall is free again. Null until the fields are filled in.
     *
     * @return array{starts: CarbonImmutable, finishes: CarbonImmutable, free: CarbonImmutable}|null
     */
    #[Computed]
    public function times(): ?array
    {
        $startsAt = $this->startsAt();
        $runningTime = $this->movies->find((int) $this->movie_id)?->duration_minutes;

        if ($startsAt === null || $runningTime === null) {
            return null;
        }

        return [
            'starts' => $startsAt,
            'finishes' => $startsAt->addMinutes($runningTime),
            'free' => app(SaveShowtime::class)->endsAt($startsAt, $runningTime),
        ];
    }

    /**
     * The other shows in the chosen hall on the chosen day.
     *
     * @return Collection<int, Showtime>|null
     */
    #[Computed]
    public function otherShows(): ?Collection
    {
        $day = $this->parsedDate();

        if ($day === null || blank($this->hall_id)) {
            return null;
        }

        return Showtime::query()
            ->overlapping((int) $this->hall_id, $day, $day->addDay())
            ->whereKeyNot($this->showtime?->id)
            ->with('movie:id,title')
            ->orderBy('starts_at')
            ->get();
    }

    public function updatedHallId(): void
    {
        $this->prices = $this->showtime === null
            ? $this->usualPrices()
            : $this->prices + $this->usualPrices();
    }

    public function updatedMovieId(): void
    {
        if (blank($this->language)) {
            $this->language = Showtime::query()->where('movie_id', (int) $this->movie_id)->latest('id')->value('language');
        }
    }

    public function save(SaveShowtime $saveShowtime): void
    {
        $this->language = blank($this->language) ? null : trim($this->language);
        $this->booking_opens_on = blank($this->booking_opens_on) ? null : trim($this->booking_opens_on);
        $this->date = trim($this->date);
        $priceRules = [];

        foreach ($this->seatTypes as $type) {
            $priceRules["prices.{$type->value}"] = ['required', 'integer', 'between:1,100000'];
        }

        $validated = $this->validate([
            'movie_id' => ['required', 'integer', Rule::in($this->movies->modelKeys())],
            'hall_id' => ['required', 'integer', Rule::in($this->halls->modelKeys())],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:+1 year'],
            'time' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->parsedTime() === null) {
                    $fail(__('Type the time like 6:30 PM.'));
                }
            }],
            'format' => ['required', Rule::enum(ShowtimeFormat::class)],
            'language' => ['nullable', 'string', 'max:50'],
            'booking_opens_on' => ['nullable', 'date_format:Y-m-d'],
            ...$priceRules,
        ], [
            'movie_id.required' => __('Choose a movie.'),
            'hall_id.required' => __('Choose a hall.'),
            'time.required' => __('Type the time like 6:30 PM.'),
            'date.after_or_equal' => __('This day has already passed.'),
            'date.before_or_equal' => __('Choose an AD date within the next year.'),
            'date_format' => __('Type the AD date like 2027-01-15.'),
            'prices.*.required' => __('Add a price.'),
            'prices.*.integer' => __('Use whole rupees.'),
            'prices.*.between' => __('Use a price from 1 to 100,000.'),
        ]);

        /** @var CarbonImmutable $startsAt */
        $startsAt = $this->startsAt();

        $saveShowtime->handle(
            $this->showtime ?? new Showtime,
            [
                'movie_id' => (int) $validated['movie_id'],
                'hall_id' => (int) $validated['hall_id'],
                'starts_at' => $startsAt,
                'format' => $validated['format'],
                'language' => $validated['language'],
            ],
            array_map(fn (int|string $rupees) => (int) $rupees * 100, $validated['prices'] ?? []),
            $this->booking_opens_on === null ? null : CarbonImmutable::parse($this->booking_opens_on)->startOfDay(),
        );

        session()->flash('status', __('“:movie” at :time was saved.', [
            'movie' => $this->movies->find((int) $this->movie_id)?->title,
            'time' => $startsAt->format('g:i A'),
        ]));
        $this->redirectRoute('admin.dashboard', ['day' => $startsAt->toDateString()]);
    }

    public function delete(): void
    {
        abort_if($this->showtime === null, 404);

        $isDeleted = DB::transaction(function (): bool {
            $showtime = Showtime::query()->whereKey($this->showtime->id)->lockForUpdate()->firstOrFail();

            return ! $showtime->bookings()->exists() && $showtime->delete();
        });

        if (! $isDeleted) {
            $this->addError('delete', __('This show has bookings, so it can’t be removed.'));

            return;
        }

        session()->flash('status', __('The show was removed.'));
        $this->redirectRoute('admin.dashboard', ['day' => $this->showtime->starts_at->toDateString()]);
    }

    public function render(): mixed
    {
        return $this->view()->title($this->showtime === null ? __('Add show') : __('Change show'));
    }

    private function parsedDate(): ?CarbonImmutable
    {
        return Validator::make(['date' => $this->date], ['date' => 'required|date_format:Y-m-d|after:-1 year|before_or_equal:+1 year'])->passes()
            ? CarbonImmutable::parse($this->date)->startOfDay()
            : null;
    }

    /**
     * Reads times such as 6:30 PM, 6 pm and 18:30.
     */
    private function parsedTime(): ?CarbonImmutable
    {
        if (! preg_match('/^(\d{1,2})(?::([0-5]\d))?\s*([ap]m)?$/i', trim($this->time), $parts)) {
            return null;
        }

        $hour = (int) $parts[1];
        $minutes = $parts[2] ?? '';
        $half = strtolower($parts[3] ?? '');

        if ($half === '' ? ($minutes === '' || $hour > 23) : ($hour < 1 || $hour > 12)) {
            return null;
        }

        if ($half !== '') {
            $hour = $hour % 12 + ($half === 'pm' ? 12 : 0);
        }

        return today()->setTime($hour, (int) $minutes);
    }

    private function startsAt(): ?CarbonImmutable
    {
        $time = $this->parsedTime();

        return $time === null ? null : $this->parsedDate()?->setTime($time->hour, $time->minute);
    }

    /**
     * The latest price of each seat type, from the chosen hall when it has one.
     *
     * @return array<string, int>
     */
    private function usualPrices(): array
    {
        $prices = [];

        foreach (SeatType::cases() as $type) {
            $price = ShowtimePrice::query()
                ->join('showtimes', 'showtimes.id', '=', 'showtime_prices.showtime_id')
                ->where('seat_type', $type)
                ->orderByRaw('showtimes.hall_id = ? desc', [(int) $this->hall_id])
                ->orderByDesc('showtime_prices.id')
                ->value('price');

            if ($price !== null) {
                $prices[$type->value] = intdiv($price, 100);
            }
        }

        return $prices;
    }
};
?>

@php
    $movie = $this->movies->find((int) $movie_id);
    $showCinema = $this->halls->unique('cinema_id')->count() > 1;
    $clashes = fn ($show) => $this->times !== null && $show->starts_at->lt($this->times['free']) && $show->ends_at->gt($this->times['starts']);
    $schedule = route('admin.dashboard', array_filter(['day' => $date]));
@endphp

<div class="flex flex-col gap-6">
    <div>
        <a href="{{ $schedule }}" class="text-ink-soft underline-offset-2 hover:text-ink hover:underline">{{ __('Schedule') }}</a>
        <x-admin.page-header :title="$showtime ? __('Change show') : __('Add show')" class="mt-1" />
    </div>

    @if ($this->halls->isEmpty() || $this->movies->isEmpty())
        <p class="bg-board px-5 py-16 text-center text-ink-soft">
            @if ($this->halls->isEmpty())
                {{ __('Shows need an open hall.') }} <a href="{{ route('admin.halls.index') }}" class="font-semibold text-ink underline underline-offset-2">{{ __('Go to halls') }}</a>
            @else
                {{ __('Shows need a published movie.') }} <a href="{{ route('admin.movies.index') }}" class="font-semibold text-ink underline underline-offset-2">{{ __('Go to movies') }}</a>
            @endif
        </p>
    @else
        <form wire:submit="save" class="grid gap-x-10 gap-y-7 lg:grid-cols-[minmax(0,40rem)_minmax(0,20rem)]">
            <div class="flex min-w-0 flex-col gap-6">
                @if ($this->isLocked)
                    <p class="border-l-4 border-ink bg-lightbox px-4 py-2.5 text-[#1c1516]">{{ __('This show has bookings. You can change prices for new bookings, but nothing else.') }}</p>
                @endif

                <fieldset @disabled($this->isLocked) class="flex min-w-0 flex-col gap-6 disabled:opacity-60">
                    <x-ui.select wire:model.live="movie_id" name="movie_id" :label="__('Movie')" required :hint="$movie?->duration_minutes ? __('Runs for :minutes minutes', ['minutes' => $movie->duration_minutes]) : null">
                        <option value="">{{ __('Choose a movie') }}</option>
                        @foreach ($this->movies as $option)
                            <option value="{{ $option->id }}">{{ $option->title }}</option>
                        @endforeach
                    </x-ui.select>

                    @if ($movie && $movie->duration_minutes === null)
                        <p class="-mt-3 text-alert">
                            {{ __('This movie has no running time yet.') }}
                            <a href="{{ route('admin.movies.edit', $movie) }}" class="font-semibold underline underline-offset-2">{{ __('Add it') }}</a>
                        </p>
                    @endif

                    <div class="grid gap-6 sm:grid-cols-3">
                        <x-ui.select wire:model.live="hall_id" name="hall_id" :label="__('Hall')" required>
                            @foreach ($this->halls as $hall)
                                <option value="{{ $hall->id }}">{{ $showCinema ? $hall->cinema->name.', '.$hall->name : $hall->name }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-ui.input wire:model.live.blur="date" name="date" :label="__('Date (AD)')" placeholder="YYYY-MM-DD" autocomplete="off" required />
                        <x-ui.input wire:model.live.blur="time" name="time" :label="__('Starts at')" placeholder="6:30 PM" autocomplete="off" required />
                    </div>

                    <div class="grid gap-6 sm:grid-cols-3">
                        <x-ui.select wire:model="format" name="format" :label="__('Format')">
                            <option value="2d">2D</option>
                            <option value="3d">3D</option>
                        </x-ui.select>
                        <x-ui.input wire:model="language" name="language" :label="__('Language')" placeholder="{{ __('Nepali') }}" />
                        <x-ui.input wire:model="booking_opens_on" name="booking_opens_on" :label="__('Booking opens (AD)')" placeholder="YYYY-MM-DD" autocomplete="off" :hint="$showtime ? null : __('Leave empty for :days days before.', ['days' => App\Models\Setting::integer('advance_booking_days', 7)])" />
                    </div>
                </fieldset>

                <fieldset>
                    <legend class="font-medium">{{ __('Ticket prices in rupees') }}</legend>
                    <div class="mt-2 grid grid-cols-2 gap-x-6 gap-y-4 bg-board p-4 sm:grid-cols-4">
                        @foreach ($this->seatTypes as $type)
                            <div wire:key="price-{{ $type->value }}" class="flex flex-col gap-1">
                                <label for="prices.{{ $type->value }}" class="flex items-center gap-2">
                                    <span class="seat size-4" data-type="{{ $type->value }}"></span>
                                    {{ $type->label() }}
                                </label>
                                <input id="prices.{{ $type->value }}" type="text" inputmode="numeric" wire:model="prices.{{ $type->value }}" @error("prices.{$type->value}") aria-invalid="true" @enderror class="control h-11 tabular-nums">
                                @error("prices.{$type->value}") <p class="text-alert">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                </fieldset>
            </div>

            <aside aria-live="polite" class="min-w-0">
                @if ($this->times)
                    <div style="--paper: var(--paper-{{ $movie->id % 5 }}); --sold: 0%" class="ticket flex min-h-32">
                        <div class="flex min-w-0 grow flex-col justify-center px-4 py-3">
                            <p class="line-clamp-2 font-sign text-2xl leading-6 font-semibold">{{ $movie->title }}</p>
                            <p class="mt-1 tabular-nums">{{ __(':start to :end', ['start' => $this->times['starts']->format('g:i A'), 'end' => $this->times['finishes']->format('g:i A')]) }}</p>
                            <p class="text-sm tabular-nums">{{ __('Hall free from :time', ['time' => $this->times['free']->format('g:i A')]) }}</p>
                        </div>
                        <div class="flex w-15 shrink-0 flex-col items-center justify-center border-l-2 border-dotted border-black/45">
                            <span class="font-sign text-3xl leading-8 font-bold">@nepaliDate($this->times['starts'], 'j')</span>
                            <span class="text-xs">@nepaliDate($this->times['starts'], 'F')</span>
                        </div>
                    </div>
                    @if ($movie->release_date?->isAfter($this->times['starts']))
                        <p class="mt-2 text-alert">{{ __('This is before the movie’s release on :date.', ['date' => $movie->release_date->format('j F Y')]) }}</p>
                    @endif
                @endif

                @if ($this->otherShows !== null)
                    <h2 class="font-sign text-xl font-semibold not-first:mt-6">{{ __('Also in this hall that day') }}</h2>
                    <ul class="mt-1 border-t-2 border-ink">
                        @forelse ($this->otherShows as $show)
                            <li wire:key="other-{{ $show->id }}" @class(['border-b border-rail py-2', 'text-alert' => $clashes($show)])>
                                <span class="block font-semibold">{{ $show->movie->title }}</span>
                                <span class="tabular-nums">{{ $show->starts_at->format('g:i A') }} – {{ $show->ends_at->format('g:i A') }}</span>
                                @if ($clashes($show)) <span class="font-semibold">{{ __('Overlaps') }}</span> @endif
                            </li>
                        @empty
                            <li class="py-2 text-ink-soft">{{ __('No other shows.') }}</li>
                        @endforelse
                    </ul>
                @endif
            </aside>

            <div class="sticky bottom-0 -mx-4 flex flex-wrap items-center gap-3 border-t border-rail bg-floor px-4 py-4 sm:mx-0 sm:px-0 lg:col-span-2">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">{{ __('Save show') }}</span>
                    <span wire:loading wire:target="save">{{ __('Saving…') }}</span>
                </x-ui.button>
                <x-ui.button variant="secondary" :href="$schedule">{{ __('Cancel') }}</x-ui.button>

                @if ($showtime && ! $this->isLocked)
                    <x-ui.button variant="danger" class="ml-auto" wire:click="delete" wire:confirm="{{ __('Remove this show from the schedule?') }}">{{ __('Remove show') }}</x-ui.button>
                @endif

                @if ($errors->any())
                    <p role="alert" class="w-full text-alert">{{ $errors->first('delete') ?: __('Check the fields marked in red.') }}</p>
                @endif
            </div>
        </form>
    @endif
</div>
