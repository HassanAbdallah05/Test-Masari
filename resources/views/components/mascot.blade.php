@props(['size' => 72, 'head' => false])
{{-- Masari's own mascot. Colours come from the site theme (see .mascot in app.css). Decorative: hidden from screen readers. --}}
<svg {{ $attributes->class('mascot') }} width="{{ (int) $size }}" height="{{ (int) ($head ? $size : $size * 1.25) }}" viewBox="{{ $head ? '10 -2 100 92' : '0 0 120 150' }}" aria-hidden="true" focusable="false">
    @unless ($head)
        <ellipse class="m-shadow" cx="60" cy="146" rx="22" ry="3.5"/>
        <g class="m-figure">
            <ellipse class="m-jet" cx="60" cy="140" rx="9" ry="7"/>
            <rect class="m-arm m-arm-l" x="24" y="95" width="13" height="30" rx="6.5"/>
            <rect class="m-arm m-arm-r" x="83" y="95" width="13" height="30" rx="6.5"/>
            <g class="m-body">
                <path class="m-fill" d="M37 92c0-5 46-5 46 0 4 26-6 46-23 48-17-2-27-22-23-48Z"/>
                <path class="m-shade" d="M60 140c17-2 27-22 23-48-2 22-10 38-23 48Z"/>
                <ellipse class="m-gloss" cx="50" cy="104" rx="7" ry="11" transform="rotate(14 50 104)"/>
                <circle class="m-heart" cx="62" cy="108" r="4.2"/>
            </g>
    @else
        <g class="m-figure">
    @endunless
            <g class="m-head">
                <rect class="m-deep" x="58" y="8" width="4" height="14" rx="2"/>
                <circle class="m-bulb" cx="60" cy="7" r="6"/>
                <rect class="m-deep" x="11" y="43" width="13" height="24" rx="6.5"/>
                <rect class="m-deep" x="96" y="43" width="13" height="24" rx="6.5"/>
                <rect class="m-fill" x="18" y="20" width="84" height="66" rx="28"/>
                <path class="m-shade" d="M102 48v10c0 15.500-12.500 28-28 28H46c-9 0-17-4.200-22.100-10.800C29 78.500 35.200 80 42 80h28c17.700 0 32-14.300 32-32Z"/>
                <ellipse class="m-gloss" cx="42" cy="30" rx="16" ry="5" transform="rotate(-16 42 30)"/>
                <rect class="m-face" x="29" y="31" width="62" height="44" rx="18"/>
                <g class="m-eyes">
                    <rect class="m-eye" x="42.500" y="43" width="9" height="16" rx="4.500"/>
                    <rect class="m-eye" x="68.500" y="43" width="9" height="16" rx="4.500"/>
                    <circle class="m-cheek" cx="37.500" cy="63" r="3.800"/>
                    <circle class="m-cheek" cx="82.500" cy="63" r="3.800"/>
                    <path class="m-mouth" d="M53.500 63.500q6.500 6 13 0"/>
                </g>
            </g>
        </g>
</svg>
