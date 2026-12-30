<?php

use App\Models\Movie;
use App\Models\Showtime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    private const DAYS_SHOWN = 8;

    /**
     * The chosen day as an AD date (Y-m-d). Empty means the next day with a show.
     */
    #[Url]
    public string $day = '';

    /**
     * @return Collection<int, Movie>
     */
    #[Computed]
    public function nowShowing(): Collection
    {
        return Movie::query()->nowShowing()->with('genres')->latest('release_date')->get();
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
            ->get();
    }

    /**
     * The next days that have a show, from the earliest.
     *
     * @return array<int, CarbonImmutable>
     */
    #[Computed]
    public function days(): array
    {
        return Showtime::query()
            ->ahead()
            ->whereHas('movie', fn (Builder $movies) => $movies->published())
            ->selectRaw('distinct starts_at::date as show_date')
            ->orderBy('show_date')
            ->limit(self::DAYS_SHOWN)
            ->pluck('show_date')
            ->map(fn (string $date) => CarbonImmutable::parse($date))
            ->all();
    }

    #[Computed]
    public function date(): ?CarbonImmutable
    {
        return array_find($this->days, fn (CarbonImmutable $date) => $date->toDateString() === $this->day) ?? $this->days[0] ?? null;
    }

    /**
     * The chosen day's shows that have not started, by movie.
     *
     * @return array<int, Collection<int, Showtime>>
     */
    #[Computed]
    public function showsByMovie(): array
    {
        if ($this->date === null) {
            return [];
        }

        return Showtime::query()
            ->ahead()
            ->forDisplay()
            ->whereHas('movie', fn (Builder $movies) => $movies->published())
            ->where('starts_at', '>=', $this->date)
            ->where('starts_at', '<', $this->date->addDay())
            ->with('movie')
            ->orderBy('starts_at')
            ->get()
            ->groupBy('movie_id')
            ->all();
    }

    public function render(): mixed
    {
        return $this->view()->layoutData(['description' => __('Movies, show times and tickets at :cinema.', ['cinema' => config('app.name')])]);
    }
};
?>

@php
    $showCinema = collect($this->showsByMovie)->flatten()->unique('hall.cinema_id')->count() > 1;
@endphp

<div>
    <section class="curtain px-4 pt-7 pb-6 sm:px-6 sm:pt-12 sm:pb-16">
        <div class="mx-auto max-w-6xl">
            <h1 class="mx-auto w-fit border-6 border-[#2a2223] bg-lightbox px-7 pt-3 pb-1 text-center font-sign text-4xl leading-none font-bold tracking-wide text-[#a3131f] uppercase shadow-[0_0_70px_rgb(255_236_170/0.28)] sm:px-14 sm:text-6xl">
                {{ $this->nowShowing->isEmpty() ? config('app.name') : __('Now showing') }}
            </h1>

            @if ($this->nowShowing->isEmpty())
                <p class="mt-8 text-center text-lg text-white">{{ __('New shows are on their way. See what’s coming below.') }}</p>
            @else
                <ul class="mt-4 flex gap-x-5 gap-y-8 max-sm:-mx-4 max-sm:snap-x max-sm:scroll-px-4 max-sm:overflow-x-auto max-sm:px-4 max-sm:pt-5 max-sm:pb-3 sm:mt-12 sm:flex-wrap sm:justify-center sm:gap-x-9">
                    @foreach ($this->nowShowing as $movie)
                        <li wire:key="now-{{ $movie->id }}" class="w-38 shrink-0 snap-start sm:w-56">
                            <a href="{{ route('movies.show', $movie) }}" class="block text-white focus-visible:outline-2 focus-visible:outline-offset-6 focus-visible:outline-white">
                                <x-admin.poster :title="$movie->title" :colour="$movie->id % 5" :src="$movie->posterUrl()" class="poster-case" />
                                <h2 class="mt-3.5 font-sign text-2xl leading-6 font-semibold">{{ $movie->title }}</h2>
                                <p class="mt-1 text-sm text-white/80">{{ collect([$movie->runningTime(), $movie->certificate])->filter()->join(', ') }}</p>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <div class="mx-auto flex max-w-6xl flex-col gap-14 px-4 py-10 sm:px-6 sm:py-14">
        <section id="times" class="scroll-mt-6">
            <h2 class="font-sign text-4xl leading-none font-semibold">{{ __('Show times') }}</h2>

            @if ($this->date === null)
                <p class="mt-4 border-t-2 border-ink py-6 text-ink-soft">{{ __('No shows are planned yet. Please check again soon.') }}</p>
            @else
                <div role="group" aria-label="{{ __('Choose a day') }}" class="-mx-4 mt-5 flex overflow-x-auto px-4 sm:mx-0 sm:px-0">
                    @foreach ($this->days as $date)
                        @php($isChosen = $date->isSameDay($this->date))
                        <button
                            type="button"
                            wire:key="day-{{ $date->toDateString() }}"
                            wire:click="$set('day', '{{ $date->toDateString() }}')"
                            aria-pressed="{{ $isChosen ? 'true' : 'false' }}"
                            title="{{ $date->format('l, j F Y') }}"
                            @class([
                                'flex min-w-20 max-w-32 grow flex-col items-center border-b-4 px-2 pt-2 pb-1.5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ink',
                                'border-ink bg-board' => $isChosen,
                                'border-rail hover:bg-board' => ! $isChosen,
                            ])
                        >
                            <span class="text-sm leading-5">{{ $date->isToday() ? __('Today') : '' }}@if (! $date->isToday())@nepaliDate($date, 'D')@endif</span>
                            <span class="font-sign text-3xl leading-8 font-semibold tabular-nums">@nepaliDate($date, 'j')</span>
                            <span class="text-xs leading-4 text-ink-soft">@nepaliDate($date, 'F')</span>
                        </button>
                    @endforeach
                </div>

                <div wire:loading.class="opacity-60" wire:target="$set" class="bg-board">
                    @foreach ($this->showsByMovie as $movieId => $shows)
                        <div wire:key="shows-{{ $movieId }}" class="grid gap-x-8 gap-y-3 border-b border-rail p-4 last:border-b-0 sm:p-5 lg:grid-cols-[14rem_1fr]">
                            <div>
                                <h3 class="font-sign text-2xl leading-6 font-semibold">
                                    <a href="{{ route('movies.show', $shows->first()->movie) }}" class="underline-offset-4 hover:underline">{{ $shows->first()->movie->title }}</a>
                                </h3>
                                <p class="mt-1 text-sm text-ink-soft">{{ collect([$shows->first()->movie->runningTime(), $shows->first()->movie->certificate])->filter()->join(', ') }}</p>
                            </div>
                            <div class="flex flex-wrap gap-3">
                                @foreach ($shows as $showtime)
                                    <x-site.show-time wire:key="show-{{ $showtime->id }}" :$showtime :$showCinema :href="route('movies.show', $showtime->movie)" />
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        @if ($this->comingSoon->isNotEmpty())
            <section id="coming-soon" class="scroll-mt-6">
                <h2 class="font-sign text-4xl leading-none font-semibold">{{ __('Coming soon') }}</h2>

                <ul class="mt-5 grid grid-cols-2 gap-x-5 gap-y-8 border-t-2 border-ink pt-6 sm:grid-cols-3 lg:grid-cols-5">
                    @foreach ($this->comingSoon as $movie)
                        <li wire:key="soon-{{ $movie->id }}">
                            <a href="{{ route('movies.show', $movie) }}" class="group block focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ink">
                                <x-admin.poster :title="$movie->title" :colour="$movie->id % 5" :src="$movie->posterUrl()" />
                                <p class="mt-3 font-semibold">
                                    @if ($movie->release_date)
                                        @nepaliDate($movie->release_date, 'j F')
                                    @else
                                        {{ __('Date to be announced') }}
                                    @endif
                                </p>
                                <h3 class="font-sign text-xl leading-6 font-semibold underline-offset-4 group-hover:underline">{{ $movie->title }}</h3>
                                @if ($movie->is_on_sale)
                                    <p class="text-sm">{{ __('Advance booking open') }}</p>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</div>
