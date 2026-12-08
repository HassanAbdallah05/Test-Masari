@props(['size' => 32])
{{-- The Masari mark on its navy tile, redrawn as a vector from the supplied logo. --}}
<svg {{ $attributes->class('logo-mark shrink-0') }} width="{{ (int) $size }}" height="{{ (int) $size }}" viewBox="0 0 64 64" aria-hidden="true">
    <rect width="64" height="64" rx="16" fill="#0F172A"/>
    <svg x="13" y="11" width="38" height="41" viewBox="0 0 478 516" class="logo-shapes"><polygon points="239,8 102,275 132,326 239,240" fill="#00B4F5"/><polygon points="239,8 377,275 347,326 239,240" fill="#2EC1D0"/><polygon points="86,313 133,374 8,474" fill="#1272CC"/><polygon points="393,313 346,374 470,474" fill="#FFFFFF"/><polygon points="239,286 156,351 239,508" fill="#0B5CB5"/><polygon points="239,286 322,351 239,508" fill="#8FDDFF"/></svg>
</svg>
