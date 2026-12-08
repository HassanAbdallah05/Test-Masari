@props(['action', 'name', 'on' => false, 'label'])
{{-- A setting that takes effect straight away: a switch, coloured only when it is on. --}}
<form method="POST" action="{{ $action }}" {{ $attributes->class('shrink-0') }}>
    @csrf @method('PUT')
    <input type="hidden" name="{{ $name }}" value="{{ $on ? 0 : 1 }}">
    <button role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $label }}" class="switch {{ $on ? 'is-on' : '' }}"><span></span></button>
</form>
