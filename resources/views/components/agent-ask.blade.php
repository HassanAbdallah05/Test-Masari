@props(['as' => 'div', 'hint' => null])
{{-- A question put by the Masari agent: its face beside a speech bubble. Use as="legend" inside a fieldset. --}}
<{{ $as }} {{ $attributes->class('block w-full') }}>
    <span class="agent-ask">
        <span class="agent-face" aria-hidden="true"><x-pet :size="28" /></span>
        <span class="agent-bubble">
            @if ($hint)<span class="block text-sm font-medium text-muted">{{ $hint }}</span>@endif
            {{ $slot }}
        </span>
    </span>
</{{ $as }}>
