@props(['name', 'size' => 72, 'rotate' => 0, 'drag' => true, 'locked' => false])
{{-- Stickers from Stick It Up by Samiran De (MIT). Hover tilts the sticker, drag moves it. Decorative, so hidden from screen readers. --}}
@if (config('masari.stickers'))
<span {{ $attributes->class(['sticker', 'sticker-locked' => $locked]) }} aria-hidden="true"
    @unless ($locked) x-data="sticker({ rotate: {{ (int) $rotate }}, drag: {{ $drag ? 'true' : 'false' }} })" :style="{ transform: style }" :class="{ 'is-dragging': dragging, 'is-pop': pop }"
    @pointerdown="down($event)" @pointermove="move($event)" @pointerup="up($event)" @pointercancel="up($event)" @pointerleave="leave()" @dblclick="home()" @endunless
    style="width: {{ (int) $size }}px; height: {{ (int) $size }}px; transform: rotate({{ (int) $rotate }}deg)">
    <img src="{{ asset('stickers/'.$name.'.svg') }}" alt="" width="{{ (int) $size }}" height="{{ (int) $size }}" draggable="false">
</span>
@endif
