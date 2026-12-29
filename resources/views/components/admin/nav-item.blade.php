@props(['label', 'icon', 'route' => null, 'active' => null])

@php
    $isCurrent = $route !== null && request()->routeIs($active ?? $route);
    $layout = 'flex h-10 items-center gap-3 rounded-xs px-2.5';
@endphp

@if ($route)
    <a
        href="{{ route($route) }}"
        title="{{ $label }}"
        @if ($isCurrent) aria-current="page" @endif
        @class([
            $layout,
            'bg-lightbox font-semibold text-[#1c1516]' => $isCurrent,
            'hover:bg-white/10' => ! $isCurrent,
        ])
    >
        <x-ui.icon :name="$icon" />
        <span class="truncate lg:group-data-collapsed/sidebar:sr-only">{{ $label }}</span>
    </a>
@else
    <span title="{{ __(':page is not ready yet', ['page' => $label]) }}" class="{{ $layout }} cursor-default text-white/55">
        <x-ui.icon :name="$icon" />
        <span class="truncate lg:group-data-collapsed/sidebar:sr-only">{{ $label }}</span>
        <span class="sr-only">{{ __('(not ready yet)') }}</span>
    </span>
@endif
