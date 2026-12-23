@props(['name', 'label', 'value' => null, 'hint' => null])

<x-form.field :$name :$label :$hint>
    <textarea id="{{ $name }}" name="{{ $name }}"
              @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
              {{ $attributes->class(['mt-1.5 w-full rounded-xl border bg-white px-3 py-2.5 text-base', $errors->has($name) ? 'border-red-600' : 'border-edge']) }}>{{ old($name, $value) }}</textarea>
</x-form.field>
