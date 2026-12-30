@props(['seats'])

@php
    $columns = max(1, (int) $seats->max(fn ($seat) => $seat->grid_x + $seat->type->width() - 1));
    $rows = max(1, (int) $seats->max('grid_y'));
    // Each new section starts a little further back.
    $sectionOf = $seats->pluck('section', 'grid_y')->sortKeys();
    $extra = [];
    $previous = $sectionOf->first();
    $space = 0;
    foreach ($sectionOf as $row => $section) {
        $space += $section === $previous ? 0 : 8;
        $previous = $section;
        $extra[$row] = $space;
    }
@endphp

<svg viewBox="0 0 {{ $columns * 5 }} {{ $rows * 10 + $space + 8 }}" aria-hidden="true" {{ $attributes }}>
    <path d="M {{ $columns * 0.75 }} 3 Q {{ $columns * 2.5 }} 0 {{ $columns * 4.25 }} 3" fill="none" stroke="currentColor" stroke-width="1.5" />
    @foreach ($seats as $seat)
        <rect
            x="{{ ($seat->grid_x - 1) * 5 + 1 }}"
            y="{{ ($seat->grid_y - 1) * 10 + $extra[$seat->grid_y] + 9 }}"
            width="{{ $seat->type->width() * 5 - 2 }}"
            height="8"
            rx="2"
            @if ($seat->is_active) fill="{{ $seat->type->colour() }}" @else fill="none" stroke="currentColor" @endif
        />
    @endforeach
</svg>
