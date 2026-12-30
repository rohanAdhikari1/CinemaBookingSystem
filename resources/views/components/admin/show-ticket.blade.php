@props(['showtime', 'capacity', 'from', 'length'])

@php
    $isOver = $showtime->ends_at->isPast();
    $soldPercent = $capacity > 0 ? min(100, $showtime->sold_count / $capacity * 100) : 0;
@endphp

<article
    style="--paper: var(--paper-{{ $showtime->movie_id % 5 }}); --sold: {{ round($soldPercent, 1) }}%; --from: {{ $from }}%; --length: {{ $length }}%"
    {{ $attributes->class(['ticket relative flex h-20 min-w-0 lg:max-2xl:[--counterfoil:2.625rem]', 'opacity-55' => $isOver]) }}
>
    <div class="flex min-w-0 grow flex-col justify-center pr-3 pl-3.5 lg:max-2xl:pr-1 lg:max-2xl:pl-2.5">
        <h3 class="line-clamp-2 font-sign text-lg leading-5 font-semibold lg:max-2xl:text-base lg:max-2xl:leading-4.5" title="{{ $showtime->movie->title }}">
            @if ($showtime->starts_at->isFuture())
                <a href="{{ route('admin.shows.edit', $showtime) }}" class="after:absolute after:inset-0 hover:underline focus-visible:outline-none focus-visible:after:outline-3 focus-visible:after:-outline-offset-3 focus-visible:after:outline-[#1c1516]">{{ $showtime->movie->title }}</a>
            @else
                {{ $showtime->movie->title }}
            @endif
        </h3>
        <p class="truncate text-sm leading-5 tabular-nums">
            {{ $showtime->starts_at->format('g:i A') }}@if ($showtime->format === App\Enums\ShowtimeFormat::ThreeD), 3D @endif
        </p>
    </div>

    <div class="flex w-(--counterfoil) shrink-0 flex-col items-center justify-center border-l-2 border-dotted border-black/45">
        <span class="font-sign text-2xl leading-6 font-bold tabular-nums">{{ $showtime->sold_count }}</span>
        <span class="text-xs leading-4 tabular-nums">{{ __('of :seats', ['seats' => $capacity]) }}</span>
    </div>
</article>
