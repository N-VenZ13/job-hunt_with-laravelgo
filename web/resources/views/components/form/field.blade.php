@props(['name', 'label', 'hint' => null])

{{-- What every field shares: its label, a hint and the validation error. --}}
<div>
    <label for="{{ $name }}" class="block font-semibold">{{ $label }}</label>
    {{ $slot }}
    @error($name)
        <p id="{{ $name }}-error" class="mt-1.5 text-red-700">{{ $message }}</p>
    @enderror
    @if ($hint)
        <p class="mt-1.5 text-[0.9375rem] text-mute">{{ $hint }}</p>
    @endif
</div>
