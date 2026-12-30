<?php

use App\Actions\Showtime\CopyDay;
use App\Enums\PaymentStatus;
use App\Enums\ShowtimeStatus;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Payment;
use App\Models\Showtime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::admin')] #[Title('Schedule')] class extends Component
{
    private const DAYS_SHOWN = 8;

    private const OPENING_HOUR = 9;

    private const CLOSING_HOUR = 23;

    /** Shorter breaks between shows are not offered for a new show. */
    private const SHORTEST_GAP_MINUTES = 45;

    /**
     * The chosen day as an AD date (Y-m-d). Empty means the next day that still has a show.
     */
    #[Url]
    public string $day = '';

    /** @var array<int, string> Days to repeat the chosen day's shows on (Y-m-d) */
    public array $copyTo = [];

    #[Computed]
    public function date(): CarbonImmutable
    {
        if (Validator::make(['day' => $this->day], ['day' => 'required|date_format:Y-m-d|after:-10 years|before_or_equal:+1 year'])->passes()) {
            return CarbonImmutable::parse($this->day)->startOfDay();
        }

        $nextShow = Showtime::query()
            ->where('status', ShowtimeStatus::Scheduled)
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->first();

        return $nextShow?->starts_at->startOfDay() ?? today();
    }

    /**
     * The run of days around the chosen one, counted from today.
     *
     * @return array<int, array{date: CarbonImmutable, shows: int}>
     */
    #[Computed]
    public function days(): array
    {
        $daysAway = today()->diffInDays($this->date);

        return $this->showsPerDay(today()->addDays((int) floor($daysAway / self::DAYS_SHOWN) * self::DAYS_SHOWN), self::DAYS_SHOWN);
    }

    /**
     * The days the chosen day can be copied to.
     *
     * @return array<int, array{date: CarbonImmutable, shows: int}>
     */
    #[Computed]
    public function copyDays(): array
    {
        return $this->showsPerDay($this->date->addDay()->max(today()), 7);
    }

    /**
     * @return array<int, array{date: CarbonImmutable, shows: int}>
     */
    private function showsPerDay(CarbonImmutable $from, int $days): array
    {
        $showsPerDay = Showtime::query()
            ->where('status', ShowtimeStatus::Scheduled)
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $from->addDays($days))
            ->pluck('starts_at')
            ->countBy(fn (CarbonImmutable $startsAt) => $startsAt->toDateString());

        return array_map(function (int $offset) use ($from, $showsPerDay): array {
            $date = $from->addDays($offset);

            return ['date' => $date, 'shows' => $showsPerDay->get($date->toDateString(), 0)];
        }, range(0, $days - 1));
    }

    /**
     * Every open hall with its shows for the chosen day.
     *
     * @return Collection<int, Hall>
     */
    #[Computed]
    public function halls(): Collection
    {
        return Hall::query()
            ->where('is_active', true)
            ->with([
                'cinema:id,name',
                'showtimes' => fn ($showtimes) => $showtimes
                    ->where('status', ShowtimeStatus::Scheduled)
                    ->where('starts_at', '>=', $this->date)
                    ->where('starts_at', '<', $this->date->addDay())
                    ->with('movie:id,title')
                    ->withCount(['seatReservations as sold_count' => fn (Builder $reservations) => $reservations->whereNull('expires_at')])
                    ->orderBy('starts_at'),
            ])
            ->withCount(['seats' => fn (Builder $seats) => $seats->where('is_active', true)])
            ->orderBy('cinema_id')
            ->orderBy('name')
            ->get();
    }

    /**
     * The hours the board covers, or null when the day has no shows and none can be added.
     *
     * @return array{start: CarbonImmutable, hours: int}|null
     */
    #[Computed]
    public function board(): ?array
    {
        $showtimes = $this->halls->flatMap->showtimes;

        if ($this->halls->isEmpty() || ($showtimes->isEmpty() && $this->date->isBefore(today()))) {
            return null;
        }

        $opening = $this->date->setTime(self::OPENING_HOUR, 0);
        $closing = $this->date->setTime(self::CLOSING_HOUR, 0);
        $start = $opening->min($showtimes->min('starts_at') ?? $opening)->startOfHour();

        return [
            'start' => $start,
            'hours' => (int) ceil($start->diffInMinutes($closing->max($showtimes->max('ends_at') ?? $closing)) / 60),
        ];
    }

    /**
     * The free stretches of a hall's day that are long enough for a show and still ahead.
     *
     * @return array<int, array{from: CarbonImmutable, until: CarbonImmutable}>
     */
    public function gaps(Hall $hall): array
    {
        $gaps = [];
        $freeFrom = $this->board['start']->max(now()->addMinute()->ceilMinutes(15));
        $dayEnd = $this->board['start']->addHours($this->board['hours'])->min($this->date->addDay());

        foreach ([...$hall->showtimes->map(fn (Showtime $showtime) => [$showtime->starts_at, $showtime->ends_at]), [$dayEnd, $dayEnd]] as [$startsAt, $endsAt]) {
            if ($freeFrom->diffInMinutes($startsAt) >= self::SHORTEST_GAP_MINUTES) {
                $gaps[] = ['from' => $freeFrom, 'until' => $startsAt];
            }

            $freeFrom = $freeFrom->max($endsAt);
        }

        return $gaps;
    }

    public function updatedDay(): void
    {
        $this->reset('copyTo');
        $this->resetValidation();
    }

    public function copy(CopyDay $copyDay): void
    {
        $allowed = array_map(fn (array $day) => $day['date']->toDateString(), $this->copyDays);

        $this->validate([
            'copyTo' => ['required', 'array'],
            'copyTo.*' => ['string', 'distinct', Rule::in($allowed)],
        ], [
            'copyTo.required' => __('Choose at least one day.'),
            'copyTo.*.in' => __('Choose one of the days shown.'),
        ]);

        $result = $copyDay->handle($this->date, array_map(CarbonImmutable::parse(...), array_values($this->copyTo)));

        $message = trans_choice('{0} No shows were copied.|{1} 1 show was copied.|[2,*] :count shows were copied.', $result['copied']);

        if ($result['skipped'] > 0) {
            $message .= ' '.trans_choice('{1} 1 was skipped because the hall is busy, the time has passed or the movie is not published.|[2,*] :count were skipped because the hall is busy, the time has passed or the movie is not published.', $result['skipped']);
        }

        session()->now('status', $message);
        $this->reset('copyTo');
        unset($this->days, $this->copyDays, $this->halls, $this->board);
        $this->dispatch('day-copied');
    }

    #[Computed]
    public function paymentsToday(): int
    {
        return (int) Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->where('paid_at', '>=', today())
            ->where('paid_at', '<', today()->addDay())
            ->sum('amount');
    }

    /**
     * @return Collection<int, Movie>
     */
    #[Computed]
    public function comingSoon(): Collection
    {
        return Movie::query()
            ->upcoming()
            ->withExists(['showtimes as is_on_sale' => fn (Builder $showtimes) => $showtimes->bookable()])
            ->orderByRaw('release_date is null')
            ->orderBy('release_date')
            ->limit(5)
            ->get();
    }

    /**
     * How far along the board a moment sits, as a percentage.
     */
    public function position(CarbonImmutable $moment): float
    {
        return round($this->board['start']->diffInMinutes($moment) / ($this->board['hours'] * 60) * 100, 2);
    }
};
?>

@php
    $sold = $this->halls->flatMap->showtimes->sum('sold_count');
    $capacity = $this->halls->sum(fn ($hall) => $hall->seats_count * $hall->showtimes->count());
    $showCinema = $this->halls->unique('cinema_id')->count() > 1;
@endphp

<div wire:poll.60s class="flex flex-col gap-7">
    <x-admin.page-header>
        <x-slot:title>
            @nepaliDate($this->date, 'l, j F')
            @if ($this->date->isToday())
                <span class="text-ink-soft">{{ __('today') }}</span>
            @elseif ($this->date->isTomorrow())
                <span class="text-ink-soft">{{ __('tomorrow') }}</span>
            @endif
        </x-slot:title>

        <dl class="flex flex-wrap gap-x-7 gap-y-1">
            <div class="flex items-baseline gap-2">
                <dt class="text-ink-soft">{{ __('Seats sold') }}</dt>
                <dd class="font-semibold tabular-nums">{{ $sold }} / {{ $capacity }}</dd>
            </div>
            <div class="flex items-baseline gap-2">
                <dt class="text-ink-soft">{{ __('Payments received today') }}</dt>
                <dd class="font-semibold tabular-nums">@nepaliCurrency(intdiv($this->paymentsToday, 100), 'Rs.', false, true, 'en')</dd>
            </div>
        </dl>
    </x-admin.page-header>

    <x-admin.status />

    <div role="group" aria-label="{{ __('Choose a day') }}" class="-mx-4 flex overflow-x-auto px-4 sm:mx-0 sm:px-0">
        <button type="button" wire:click="$set('day', '{{ $this->days[0]['date']->subDays(count($this->days))->toDateString() }}')" aria-label="{{ __('Earlier days') }}" title="{{ __('Earlier days') }}" class="grid w-11 shrink-0 place-items-center border-b-4 border-rail hover:bg-board focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ink"><x-ui.icon name="chevron-down" class="size-5 rotate-90" /></button>
        @foreach ($this->days as $day)
            @php($isChosen = $day['date']->isSameDay($this->date))
            <button
                type="button"
                wire:key="day-{{ $day['date']->toDateString() }}"
                wire:click="$set('day', '{{ $day['date']->toDateString() }}')"
                aria-pressed="{{ $isChosen ? 'true' : 'false' }}"
                title="{{ $day['date']->format('l, j F Y') }}"
                @class([
                    'flex min-w-20 grow flex-col items-center border-b-4 px-2 pt-2 pb-1.5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ink',
                    'border-ink bg-board' => $isChosen,
                    'border-rail hover:bg-board' => ! $isChosen,
                ])
            >
                <span class="text-sm leading-5">@nepaliDate($day['date'], 'D')</span>
                <span class="font-sign text-3xl leading-8 font-semibold tabular-nums">@nepaliDate($day['date'], 'j')</span>
                <span class="text-xs leading-4 text-ink-soft">{{ $day['shows'] > 0 ? trans_choice(':count show|:count shows', $day['shows']) : __('No shows') }}</span>
            </button>
        @endforeach
        <button type="button" wire:click="$set('day', '{{ $this->days[0]['date']->addDays(count($this->days))->toDateString() }}')" aria-label="{{ __('Later days') }}" title="{{ __('Later days') }}" class="grid w-11 shrink-0 place-items-center border-b-4 border-rail hover:bg-board focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ink"><x-ui.icon name="chevron-down" class="size-5 -rotate-90" /></button>
    </div>

    <div x-data="{ copying: false }" x-on:day-copied.window="copying = false" class="-my-2 flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
            @if (! $this->date->isBefore(today()))
                <x-ui.button :href="route('admin.shows.create', ['day' => $this->date->toDateString()])">{{ __('Add show') }}</x-ui.button>
            @endif
            @if ($this->halls->flatMap->showtimes->isNotEmpty())
                <button type="button" x-on:click="copying = ! copying" x-bind:aria-expanded="copying" class="h-11 font-semibold underline underline-offset-2">{{ __('Copy this day') }}</button>
            @endif
        </div>

        <form wire:submit="copy" x-cloak x-show="copying" class="bg-board p-4 sm:p-5">
            <fieldset>
                <legend class="font-medium">{{ __('Repeat these shows, with the same times and prices, on') }}</legend>
                <div class="mt-2.5 flex flex-wrap gap-2">
                    @foreach ($this->copyDays as $target)
                        <label wire:key="copy-{{ $target['date']->toDateString() }}" class="flex cursor-pointer flex-col items-center border border-ink-soft px-3.5 py-1.5 has-checked:border-ink has-checked:bg-ink has-checked:text-board has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ink">
                            <input type="checkbox" wire:model="copyTo" value="{{ $target['date']->toDateString() }}" class="sr-only">
                            <span class="font-semibold">@nepaliDate($target['date'], 'D, j F')</span>
                            <span class="text-xs">{{ $target['shows'] > 0 ? trans_choice(':count show|:count shows', $target['shows']) : __('No shows') }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @if ($errors->hasAny(['copyTo', 'copyTo.*'])) <p role="alert" class="mt-2 text-alert">{{ $errors->first('copyTo') ?: $errors->first('copyTo.*') }}</p> @endif
            <div class="mt-4 flex items-center gap-3">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="copy">{{ __('Copy shows') }}</x-ui.button>
                <x-ui.button variant="secondary" x-on:click="copying = false">{{ __('Cancel') }}</x-ui.button>
            </div>
        </form>
    </div>

    <section aria-label="{{ __('Shows by hall') }}" wire:loading.class="opacity-60" wire:target="$set" class="bg-board">
        @if ($this->board === null)
            <p class="px-5 py-16 text-center text-ink-soft">{{ __('No shows are scheduled for this day.') }}</p>
        @else
            <div class="relative hidden h-9 border-b border-rail lg:ml-28 lg:block" aria-hidden="true">
                @for ($hour = 0; $hour < $this->board['hours']; $hour++)
                    <span class="absolute bottom-1.5 border-l border-rail pl-1.5 text-sm leading-4 text-ink-soft tabular-nums" style="left: {{ $hour / $this->board['hours'] * 100 }}%">
                        {{ $this->board['start']->addHours($hour)->format('g A') }}
                    </span>
                @endfor
            </div>

            @foreach ($this->halls as $hall)
                <div wire:key="hall-{{ $hall->id }}" class="border-b border-rail last:border-b-0 max-lg:px-4 max-lg:py-4 lg:flex">
                    <h2 class="font-sign text-xl leading-6 font-semibold lg:flex lg:w-28 lg:shrink-0 lg:flex-col lg:justify-center lg:px-4">
                        {{ $hall->name }}
                        @if ($showCinema)
                            <span class="font-admin text-sm font-normal text-ink-soft">{{ $hall->cinema->name }}</span>
                        @endif
                    </h2>

                    <div class="relative max-lg:mt-2 max-lg:flex max-lg:flex-col max-lg:gap-2 lg:h-26 lg:grow">
                        @forelse ($hall->showtimes as $showtime)
                            <x-admin.show-ticket
                                wire:key="showtime-{{ $showtime->id }}"
                                :$showtime
                                :capacity="$hall->seats_count"
                                :from="$this->position($showtime->starts_at)"
                                :length="$this->position($showtime->ends_at) - $this->position($showtime->starts_at)"
                                class="lg:absolute lg:top-3 lg:left-(--from) lg:w-(--length)"
                            />
                        @empty
                            <p @class(['text-ink-soft lg:grid lg:h-full lg:place-items-center', 'lg:hidden' => $this->gaps($hall) !== []])>{{ __('No shows in this hall.') }}</p>
                        @endforelse

                        @foreach ($this->gaps($hall) as $gap)
                            <x-admin.free-slot
                                wire:key="gap-{{ $hall->id }}-{{ $gap['from']->timestamp }}-{{ $gap['until']->timestamp }}"
                                :$hall
                                :from="$gap['from']"
                                :until="$gap['until']"
                                style="left: {{ $this->position($gap['from']) }}%; width: {{ $this->position($gap['until']) - $this->position($gap['from']) }}%"
                            />
                        @endforeach

                        @if (now()->between($this->board['start'], $this->board['start']->addHours($this->board['hours'])))
                            <div class="absolute inset-y-0 hidden w-0.5 bg-alert lg:block" style="left: {{ $this->position(now()) }}%"></div>
                        @endif
                    </div>
                </div>
            @endforeach
        @endif
    </section>

    @if ($this->comingSoon->isNotEmpty())
        <section>
            <h2 class="font-sign text-2xl leading-none font-semibold">{{ __('Coming soon') }}</h2>

            <ul class="mt-3 border-t-2 border-ink">
                @foreach ($this->comingSoon as $movie)
                    <li wire:key="movie-{{ $movie->id }}" class="flex flex-wrap items-baseline gap-x-6 gap-y-0.5 border-b border-rail py-2.5">
                        <span class="w-28 shrink-0 tabular-nums" title="{{ $movie->release_date?->format('l, j F Y') }}">
                            @if ($movie->release_date)
                                @nepaliDate($movie->release_date, 'j F')
                            @else
                                <span class="text-ink-soft">{{ __('No date yet') }}</span>
                            @endif
                        </span>
                        <span class="min-w-40 grow font-semibold">{{ $movie->title }}</span>
                        <span @class(['text-ink-soft' => ! $movie->is_on_sale, 'font-medium' => $movie->is_on_sale])>
                            {{ $movie->is_on_sale ? __('Advance booking open') : __('Not on sale yet') }}
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
