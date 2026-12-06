@props(['name', 'label', 'type' => 'text', 'value' => null])

{{-- Passwords are never refilled from old input. --}}
<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-slate-700">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
           value="{{ $type === 'password' ? '' : old($name, $value) }}"
           @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
           {{ $attributes->class([
               'mt-1 w-full rounded-md border px-3 py-2 text-sm focus:outline-none',
               'border-red-400 focus:border-red-500' => $errors->has($name),
               'border-slate-300 focus:border-sky-500' => ! $errors->has($name),
           ]) }}>
    @error($name)
        <p id="{{ $name }}-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
