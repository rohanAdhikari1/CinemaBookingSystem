@props(['label', 'name', 'hint' => null])

<div {{ $attributes->class('flex flex-col gap-1') }}>
    <label for="{{ $name }}" class="font-medium">{{ $label }}</label>

    {{ $slot }}

    @error($name)
        <p id="{{ $name }}-note" class="text-alert">{{ $message }}</p>
    @elseif ($hint)
        <p id="{{ $name }}-note" class="text-sm text-ink-soft">{{ $hint }}</p>
    @enderror
</div>
