@props(['title', 'colour' => 0, 'src' => null])

<div {{ $attributes->class('@container relative aspect-2/3 overflow-hidden') }}>
    @if ($src)
        <img src="{{ $src }}" alt="" loading="lazy" class="size-full object-cover">
    @else
        <div style="background-color: var(--paper-{{ $colour }})" class="flex size-full flex-col justify-end p-3.5 text-[#1c1516]">
            <p class="line-clamp-5 font-sign text-[min(1.875rem,14cqw)] leading-[0.95] font-bold wrap-break-word uppercase">{{ $title }}</p>
        </div>
    @endif
</div>
