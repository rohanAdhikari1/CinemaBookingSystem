@props(['label', 'name', 'hint' => null])

<x-ui.field :$label :$name :$hint>
    <textarea
        id="{{ $name }}"
        name="{{ $name }}"
        aria-describedby="{{ $name }}-note"
        @error($name) aria-invalid="true" @enderror
        {{ $attributes->merge(['rows' => 5])->class('control py-2') }}
    ></textarea>
</x-ui.field>
