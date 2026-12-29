@props(['label', 'name', 'hint' => null])

<x-ui.field :$label :$name :$hint>
    <input
        id="{{ $name }}"
        name="{{ $name }}"
        aria-describedby="{{ $name }}-note"
        @error($name) aria-invalid="true" @enderror
        {{ $attributes->merge(['type' => 'text'])->class('control h-11') }}
    >
</x-ui.field>
