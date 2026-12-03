@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'optional' => false])
{{-- One field: label on top, the input, then help or the error for this field. A password field warns when Caps Lock is on. --}}
<div @if ($type === 'password') x-data="{ caps: false }" @endif>
    <label for="{{ $name }}" class="label">{{ $label }}@if ($optional) <span class="font-normal text-muted">({{ __('optional') }})</span>@endif</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $type === 'password' ? '' : old($name, $value) }}"
        {{ $attributes->class(['field', 'border-bad' => $errors->has($name)]) }}
        @if ($type === 'password') @keyup="caps = $event.getModifierState ? $event.getModifierState('CapsLock') : false" @blur="caps = false" @endif
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
    @if ($type === 'password')<p x-cloak x-show="caps" class="hint font-medium text-warn" role="status">{{ __('Caps Lock is on.') }}</p>@endif
    @if ($hint)<p class="hint">{{ $hint }}</p>@endif
    {{ $slot }}
    @error($name)<p id="{{ $name }}-error" class="field-error">{{ $message }}</p>@enderror
</div>
