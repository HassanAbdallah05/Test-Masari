@props(['name' => null, 'size' => 64])
{{-- A companion drawn as a 12 by 12 grid of squares. Each letter in a row is a colour from that pet's palette; a dot is empty.
     With no name given, it draws the pet the signed-in student picked, or Robo. Decorative: hidden from screen readers. --}}
@php
$grids = [
    'robo' => ['......y.....', '......d.....', '..dddddddd..', '.dbbbbbbbbd.', '.dbwwbbwwbd.', '.dbwkbbkwbd.', '.dbbbbbbbbd.', '.dbbkkkkbbd.', '..dddddddd..', '..dbbllbbd..', '..dbbbbbbd..', '...dd..dd...'],
    'owl' => ['............', '.dd.dddd.dd.', '.doddddddod.', '.dooooooood.', '.dcccoocccd.', '.dcwkcckwcd.', '.dcccyycccd.', '.doccyyccod.', '.dooccccood.', '.dooccccood.', '..dddddddd..', '...yy..yy...'],
    'sprout' => ['..gg....gg..', '...ggg.ggg..', '.....gsg....', '......s.....', '..dddddddd..', '.dccccccccd.', '.dckcccckcd.', '.dcpccccpcd.', '.dcccddcccd.', '..dddddddd..', '...dcggcd...', '...dd..dd...'],
    'cat' => ['.d........d.', '.dd......dd.', '.doddddddod.', '.dooooooood.', '.dokooookod.', '.doooppoood.', '.dowwwwwwod.', '.doowwwwood.', '..dddddddd..', '...doood..d.', '...doood.dd.', '...dd.dddd..']];
$palettes = [
    'robo' => ['d' => '#1e2a5a', 'b' => '#7c8cf8', 'w' => '#ffffff', 'k' => '#1e2a5a', 'y' => '#2dd4bf', 'l' => '#c7d2fe'],
    'owl' => ['d' => '#6b3410', 'o' => '#f08a2e', 'c' => '#fde7c2', 'w' => '#ffffff', 'k' => '#3b1d08', 'y' => '#f5b83d'],
    'sprout' => ['d' => '#5b4a2c', 'c' => '#f3e9c6', 'g' => '#8bc34a', 's' => '#7a5a2e', 'k' => '#3b2f1a', 'p' => '#f4a6a6'],
    'cat' => ['d' => '#4a3421', 'o' => '#f2a65a', 'w' => '#fff4e0', 'k' => '#2b1c10', 'p' => '#f28ca0']];
$pet = isset($grids[$name]) ? $name : (isset($grids[auth()->user()?->companion_pet]) ? auth()->user()->companion_pet : 'robo');
@endphp
@if (! config('masari.companion.choose_pet') && $name === null)
    {{-- Picking a companion is switched off, so this is the normal Masari robot. --}}
    <x-mascot head :size="$size + 6" {{ $attributes }} />
@else
<svg {{ $attributes->class('pet') }} width="{{ (int) $size }}" height="{{ (int) $size }}" viewBox="0 0 12 12" shape-rendering="crispEdges" aria-hidden="true" focusable="false">
    @foreach ($grids[$pet] as $y => $row)
        @foreach (str_split($row) as $x => $cell)
            @if ($cell !== '.')<rect x="{{ $x }}" y="{{ $y }}" width="1" height="1" fill="{{ $palettes[$pet][$cell] }}"/>@endif
        @endforeach
    @endforeach
</svg>
@endif
