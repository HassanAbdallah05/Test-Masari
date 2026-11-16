@props(['icon' => 'info', 'title', 'sticker' => null])
<div {{ $attributes->class('rounded-card border border-dashed border-line bg-surface px-6 py-10 text-center') }}>
    @if ($sticker && config('masari.stickers'))
        <div class="mb-3 flex justify-center"><x-sticker :name="$sticker" :size="80" :rotate="-6" /></div>
    @else
        <span class="mx-auto mb-3 flex h-11 w-11 items-center justify-center rounded-full bg-lilac text-iris"><x-icon :name="$icon" /></span>
    @endif
    <p class="font-semibold">{{ $title }}</p>
    @if (trim($slot))<div class="mx-auto mt-1 max-w-md text-sm text-muted">{{ $slot }}</div>@endif
    @isset($action)<div class="mt-5 flex justify-center gap-2">{{ $action }}</div>@endisset
</div>
