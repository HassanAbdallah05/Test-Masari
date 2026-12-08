@props(['title', 'lead' => null])
<div class="flex flex-wrap items-end justify-between gap-4 pt-8 pb-6">
    <div><h1 class="text-2xl leading-8 font-semibold">{{ $title }}</h1>@if ($lead)<p class="mt-1 max-w-2xl text-muted">{{ $lead }}</p>@endif</div>
    @if (trim($slot))<div class="flex gap-2">{{ $slot }}</div>@endif
</div>
