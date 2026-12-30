<?php

use App\Enums\MovieStatus;
use App\Models\Movie;
use App\Models\Showtime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    #[Locked]
    public Movie $movie;

    public function mount(Movie $movie): void
    {
        abort_unless($movie->status === MovieStatus::Published, 404);
    }

    /**
     * Shows that have not started, by day (Y-m-d).
     *
     * @return array<string, Collection<int, Showtime>>
     */
    #[Computed]
    public function showsByDay(): array
    {
        return $this->movie->showtimes()
            ->ahead()
            ->forDisplay()
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn (Showtime $showtime) => $showtime->starts_at->toDateString())
            ->all();
    }

    public function render(): mixed
    {
        return $this->view()
            ->title($this->movie->title)
            ->layoutData(['description' => Str::limit($this->movie->synopsis ?? '', 155)]);
    }
};
?>

@php
    $shows = collect($this->showsByDay)->flatten();
    $showCinema = $shows->unique('hall.cinema_id')->count() > 1;
    $facts = collect([$movie->genres->pluck('name')->join(', '), $movie->runningTime(), $movie->certificate])->filter();
@endphp

<div>
    <section class="curtain py-9 text-white sm:py-14">
        <div class="mx-auto flex max-w-6xl gap-x-6 gap-y-6 px-4 sm:px-6 max-sm:flex-col sm:items-end sm:gap-x-11">
            <x-admin.poster :title="$movie->title" :colour="$movie->id % 5" :src="$movie->posterUrl()" class="poster-case w-44 shrink-0 sm:w-64" />

            <div class="min-w-0">
                @if ($movie->release_date === null)
                    <p class="text-lg">{{ __('Coming soon') }}</p>
                @elseif ($movie->release_date->isFuture())
                    <p class="text-lg">{{ __('In cinemas from') }} @nepaliDate($movie->release_date, 'j F Y')</p>
                @endif

                <h1 class="font-sign text-5xl leading-[0.95] font-bold text-balance wrap-break-word sm:text-7xl">{{ $movie->title }}</h1>
                @if ($movie->title_ne)
                    <p lang="ne" class="mt-2 font-sign text-3xl leading-tight font-medium">{{ $movie->title_ne }}</p>
                @endif

                <ul class="mt-4 flex flex-wrap gap-x-5 gap-y-1 text-lg">
                    @foreach ($facts as $fact)
                        <li>{{ $fact }}</li>
                    @endforeach
                </ul>

                @if ($movie->trailer_url)
                    <a href="{{ $movie->trailer_url }}" target="_blank" rel="noopener noreferrer" class="mt-5 inline-flex h-11 items-center gap-2 border border-white px-5 font-semibold hover:bg-white hover:text-velvet-deep focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                        {{ __('Watch trailer') }}
                        <x-ui.icon name="external" class="size-4.5" />
                    </a>
                @endif
            </div>
        </div>
    </section>

    <div class="mx-auto grid max-w-6xl gap-x-12 gap-y-10 px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-[1fr_20rem]">
        <section wire:poll.60s class="min-w-0">
            <h2 class="font-sign text-4xl leading-none font-semibold">{{ __('Show times') }}</h2>

            <div class="mt-4 border-t-2 border-ink">
                @forelse ($this->showsByDay as $date => $dayShows)
                    @php($startsAt = $dayShows->first()->starts_at)
                    <div wire:key="day-{{ $date }}" class="grid gap-x-6 gap-y-2.5 border-b border-rail py-4 sm:grid-cols-[8rem_1fr]">
                        <h3 title="{{ $startsAt->format('l, j F Y') }}" class="sm:pt-3">
                            <span class="block font-sign text-2xl leading-6 font-semibold">@nepaliDate($startsAt, 'j F')</span>
                            <span class="text-ink-soft">{{ $startsAt->isToday() ? __('Today') : ($startsAt->isTomorrow() ? __('Tomorrow') : '') }}@if (! $startsAt->isToday() && ! $startsAt->isTomorrow())@nepaliDate($startsAt, 'l')@endif</span>
                        </h3>
                        <div class="flex flex-wrap gap-3">
                            @foreach ($dayShows as $showtime)
                                <x-site.show-time wire:key="show-{{ $showtime->id }}" :$showtime :$showCinema />
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-ink-soft">{{ __('No shows are planned yet. Please check again soon.') }}</p>
                @endforelse
            </div>
        </section>

        @if ($movie->synopsis)
            <section class="max-lg:order-first">
                <h2 class="font-sign text-2xl leading-none font-semibold">{{ __('Story') }}</h2>
                <p class="mt-3 max-w-prose whitespace-pre-line">{{ $movie->synopsis }}</p>
            </section>
        @endif
    </div>
</div>
