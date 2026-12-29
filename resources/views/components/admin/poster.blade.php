@props(['title', 'colour' => 0, 'src' => null])

<div {{ $attributes->class('relative aspect-2/3 overflow-hidden') }}>
    @if ($src)
        <img src="{{ $src }}" alt="" loading="lazy" class="size-full object-cover">
    @else
        <div style="background-color: var(--paper-{{ $colour }})" class="flex size-full flex-col justify-end p-3.5 text-[#1c1516]">
            <p class="line-clamp-5 font-sign text-3xl leading-7 font-bold wrap-break-word uppercase">{{ $title }}</p>
        </div>
    @endif
</div>
