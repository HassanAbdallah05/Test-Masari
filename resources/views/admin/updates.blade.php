@extends('layouts.admin')
@section('title', __('Data updates'))

@section('content')
<x-admin-head :title="__('Data updates')" />

<x-notice tone="plain" class="mb-5">{{ __('Sample entries. Nothing reaches students until approved.') }}</x-notice>

<div class="space-y-3">
    @forelse ($updates as $u)
        <a href="{{ route('admin.updates.show', $u) }}" class="card card-link flex flex-wrap items-center gap-x-4 gap-y-2">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-lilac text-iris"><x-icon name="upload" /></span>
            <span class="min-w-0 grow basis-56"><span class="block font-semibold">{{ $u->t('title') }}</span><span class="block text-sm text-muted">{{ $u->source }} · {{ $u->created_at->translatedFormat('j M Y') }}</span></span>
            <span class="text-sm text-muted">{{ trans_choice('{1} :count change|[2,*] :count changes', count($u->changes), ['count' => count($u->changes)]) }}</span>
            <x-review-status :status="$u->status" />
        </a>
    @empty
        <x-empty icon="upload" :title="__('No data updates yet.')" />
    @endforelse
</div>
@endsection
