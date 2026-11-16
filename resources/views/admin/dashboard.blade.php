@extends('layouts.admin')
@section('title', __('Administration'))

@section('content')
<x-admin-head :title="__('Overview')" />

<div class="grid grid-cols-2 gap-4 lg:grid-cols-3">
    @foreach ($stats as $i => $s)
        <a href="{{ route($s['route']) }}" class="card card-link">
            <p class="text-sm text-muted">{{ $s['label'] }}</p>
            <p class="mt-2 text-[32px] leading-10 font-semibold {{ $i >= 3 && $s['value'] ? 'text-warn' : '' }}">{{ $s['value'] }}</p>
        </a>
    @endforeach
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="card">
        <div class="flex items-center justify-between"><h2 class="font-semibold">{{ __('Data update activity') }}</h2><a href="{{ route('admin.updates') }}" class="link text-sm font-semibold">{{ __('See all') }}</a></div>
        <ul class="mt-3 divide-y divide-line">
            @forelse ($updates as $u)
                <li><a href="{{ route('admin.updates.show', $u) }}" class="flex items-center justify-between gap-3 py-3 text-sm hover:text-iris">
                    <span class="min-w-0"><span class="block truncate font-medium">{{ $u->t('title') }}</span><span class="text-xs text-muted">{{ $u->created_at->translatedFormat('j M Y') }} · {{ $u->source }}</span></span><x-review-status :status="$u->status" class="shrink-0" /></a></li>
            @empty
                <li class="py-3 text-sm text-muted">{{ __('No data updates yet.') }}</li>
            @endforelse
        </ul>
    </section>
    <section class="card">
        <div class="flex items-center justify-between"><h2 class="font-semibold">{{ __('Mappings awaiting review') }}</h2><a href="{{ route('admin.riasec') }}" class="link text-sm font-semibold">{{ __('Review') }}</a></div>
        <ul class="mt-3 divide-y divide-line">
            @forelse ($mappings as $m)
                <li class="flex items-center justify-between gap-3 py-3 text-sm"><span class="font-medium">{{ $m->major->t('name') }}</span><span class="text-xs text-muted">{{ collect($m->weights())->sortDesc()->keys()->take(3)->join(' · ') }}</span></li>
            @empty
                <li class="py-3 text-sm text-muted">{{ __('Every mapping has been reviewed.') }}</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
