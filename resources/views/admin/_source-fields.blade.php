{{-- The three fields of a monitored source. $old says whether this is the form that was just submitted, so its values and errors show here only. --}}
@php $value = fn (string $field) => $old ? old($field, $source?->$field) : $source?->$field; @endphp
<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <label for="{{ $prefix }}-title" class="label">{{ __('Title') }}</label>
        <input id="{{ $prefix }}-title" name="title" class="field" maxlength="255" value="{{ $value('title') }}" required>
        @if ($old) @error('title')<p class="field-error">{{ $message }}</p>@enderror @endif
    </div>
    <div>
        <label for="{{ $prefix }}-publisher" class="label">{{ __('Publisher') }}</label>
        <input id="{{ $prefix }}-publisher" name="publisher" class="field" maxlength="255" value="{{ $value('publisher') }}" required>
        @if ($old) @error('publisher')<p class="field-error">{{ $message }}</p>@enderror @endif
    </div>
</div>
<div>
    <label for="{{ $prefix }}-url" class="label">{{ __('Web address') }}</label>
    <input id="{{ $prefix }}-url" name="public_url" type="url" class="field" dir="ltr" maxlength="2000" placeholder="https://" value="{{ $value('public_url') }}" required>
    @if ($old) @error('public_url')<p class="field-error">{{ $message }}</p>@enderror @endif
</div>
