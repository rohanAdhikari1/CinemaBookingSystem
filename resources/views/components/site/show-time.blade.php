@props(['showtime', 'href' => null, 'showCinema' => false])

@php
    $seatsLeft = $showtime->hall->seats_count - $showtime->taken_count;
    $prices = $showtime->prices->pluck('price')->map(fn (int $price) => number_format(intdiv($price, 100)));
    $isOpen = $showtime->booking_opens_at->isPast() && $showtime->booking_closes_at->isFuture() && $seatsLeft > 0;
    $place = collect([
        $showCinema ? $showtime->hall->cinema->name : null,
        $showtime->hall->name,
        $showtime->format === App\Enums\ShowtimeFormat::ThreeD ? '3D' : null,
        $showtime->language,
    ])->filter()->join(', ');
@endphp

{{-- A show as a ticket, with the time on the stub. Needs hall.seats_count and taken_count. --}}
<article
    style="--paper: var(--paper-{{ $showtime->movie_id % 5 }}); --sold: 0%; --counterfoil: 5.75rem"
    {{ $attributes->class(['ticket relative flex min-h-19 w-full sm:w-70', 'opacity-60' => ! $isOpen]) }}
>
    <div class="flex min-w-0 grow flex-col justify-center px-3.5 py-2">
        <p class="truncate leading-5 font-semibold">{{ $place }}</p>
        <p class="text-sm leading-5 tabular-nums">
            @if ($showtime->booking_opens_at->isFuture())
                {{ __('Booking opens') }} @nepaliDate($showtime->booking_opens_at, 'j F')
            @elseif ($showtime->booking_closes_at->isPast())
                {{ __('Booking closed') }}
            @elseif ($seatsLeft <= 0)
                {{ __('Sold out') }}
            @elseif ($prices->isNotEmpty())
                {{ __('Rs.') }} {{ $showtime->prices->min('price') === $showtime->prices->max('price') ? $prices->first() : number_format(intdiv($showtime->prices->min('price'), 100)).' – '.number_format(intdiv($showtime->prices->max('price'), 100)) }}
            @endif
        </p>
        @if ($isOpen && $seatsLeft <= 20)
            <p class="text-sm leading-5 font-semibold">{{ trans_choice(':count seat left|:count seats left', $seatsLeft) }}</p>
        @endif
    </div>

    <p class="order-last flex w-(--counterfoil) shrink-0 flex-col items-center justify-center border-l-2 border-dotted border-black/45 font-sign leading-none font-bold tabular-nums">
        <time datetime="{{ $showtime->starts_at->toIso8601String() }}" class="flex flex-col items-center">
            <span class="text-3xl leading-7">{{ $showtime->starts_at->format('g:i') }}</span>
            <span class="text-base leading-4">{{ $showtime->starts_at->format('A') }}</span>
        </time>
        @if ($href)
            <a href="{{ $href }}" class="after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:outline-3 focus-visible:after:-outline-offset-3 focus-visible:after:outline-[#1c1516]"><span class="sr-only">{{ __('See :movie', ['movie' => $showtime->movie->title]) }}</span></a>
        @endif
    </p>
</article>
