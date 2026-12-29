@props(['name', 'label', 'options', 'value' => null, 'empty' => 'Semua', 'hint' => null])

{{-- $options maps values to labels. Compared as strings: old() gives back a
     string where the model may hold an integer. --}}
<x-form.field :$name :$label :$hint>
    <select id="{{ $name }}" name="{{ $name }}"
            @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
            {{ $attributes->class(['mt-1.5 h-12 w-full rounded-xl border bg-white px-3 text-base', $errors->has($name) ? 'border-red-600' : 'border-edge']) }}>
        <option value="">{{ $empty }}</option>
        @foreach ($options as $key => $text)
            <option value="{{ $key }}" @selected((string) old($name, $value) === (string) $key)>{{ $text }}</option>
        @endforeach
    </select>
</x-form.field>
