@props(['label', 'name', 'hint' => null])

<x-ui.field :$label :$name :$hint>
    <select
        id="{{ $name }}"
        name="{{ $name }}"
        aria-describedby="{{ $name }}-note"
        @error($name) aria-invalid="true" @enderror
        {{ $attributes->class('control h-11') }}
    >
        {{ $slot }}
    </select>
</x-ui.field>
