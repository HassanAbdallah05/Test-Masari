@props(['label' => null])
<span {{ $attributes->class('badge badge-warn') }}><x-icon name="clock" :size="14" />{{ $label ?? __('Planned feature') }}</span>
