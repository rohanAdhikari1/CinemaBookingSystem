<?php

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
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::admin')] #[Title('Schedule')] class extends Component
{
    private const DAYS_SHOWN = 8;

    /**
     * The chosen day as an AD date (Y-m-d). Empty means the next day that still has a show.
     */
    #[Url]
    public string $day = '';

    #[Computed]
    public function date(): CarbonImmutable
    {
        if (Validator::make(['day' => $this->day], ['day' => 'required|date_format:Y-m-d'])->passes()) {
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
     * @return array<int, array{date: CarbonImmutable, shows: int}>
     */
    #[Computed]
    public function days(): array
    {
        $showsPerDay = Showtime::query()
            ->where('status', ShowtimeStatus::Scheduled)
            ->where('starts_at', '>=', today())
            ->where('starts_at', '<', today()->addDays(self::DAYS_SHOWN))
            ->pluck('starts_at')
            ->countBy(fn (CarbonImmutable $startsAt) => $startsAt->toDateString());

        return array_map(function (int $offset) use ($showsPerDay): array {
            $date = today()->addDays($offset);

            return ['date' => $date, 'shows' => $showsPerDay->get($date->toDateString(), 0)];
        }, range(0, self::DAYS_SHOWN - 1));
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
     * The hours the board covers, or null when the day has no shows.
     *
     * @return array{start: CarbonImmutable, hours: int}|null
     */
    #[Computed]
    public function board(): ?array
    {
        $showtimes = $this->halls->flatMap->showtimes;

        if ($showtimes->isEmpty()) {
            return null;
        }

        $start = $showtimes->min('starts_at')->startOfHour();

        return [
            'start' => $start,
            'hours' => (int) ceil($start->diffInMinutes($showtimes->max('ends_at')) / 60),
        ];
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

    <div role="group" aria-label="{{ __('Choose a day') }}" class="-mx-4 flex overflow-x-auto px-4 sm:mx-0 sm:px-0">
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
                            <p class="text-ink-soft lg:grid lg:h-full lg:place-items-center">{{ __('No shows in this hall.') }}</p>
                        @endforelse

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
