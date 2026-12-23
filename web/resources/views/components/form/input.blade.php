@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null])

{{-- Passwords are never refilled from old input. --}}
<x-form.field :$name :$label :$hint>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
           value="{{ $type === 'password' ? '' : old($name, $value) }}"
           @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
           {{ $attributes->class(['mt-1.5 h-12 w-full rounded-xl border bg-white px-3 text-base', $errors->has($name) ? 'border-red-600' : 'border-edge']) }}>
</x-form.field>
