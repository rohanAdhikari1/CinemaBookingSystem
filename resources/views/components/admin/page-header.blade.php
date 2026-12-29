@props(['title'])

<div {{ $attributes->class('flex flex-wrap items-end justify-between gap-x-8 gap-y-3') }}>
    <h1 class="font-sign text-4xl leading-none font-semibold text-balance">{{ $title }}</h1>

    {{ $slot }}
</div>
