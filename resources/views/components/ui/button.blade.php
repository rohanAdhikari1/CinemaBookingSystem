@props(['type' => 'button', 'variant' => 'primary', 'href' => null])

@php
    $classes = Arr::toCssClasses([
        'inline-flex h-11 items-center justify-center gap-2 rounded-xs px-5 font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink disabled:cursor-not-allowed disabled:opacity-60',
        'bg-velvet text-white hover:bg-velvet-deep' => $variant === 'primary',
        'border border-ink bg-board text-ink hover:bg-floor' => $variant === 'secondary',
        'border border-alert text-alert hover:bg-alert/10' => $variant === 'danger',
    ]);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
