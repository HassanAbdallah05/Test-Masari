@extends('layouts.admin')
@section('title', __('Scholarships'))

@section('content')
<x-admin-head :title="__('Scholarships')">
    <a href="{{ route('admin.scholarships.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus" :size="16" />{{ __('Add scholarship') }}</a>
</x-admin-head>

<div class="space-y-3">
    @forelse ($scholarships as $s)
        <div class="card flex flex-wrap items-center gap-x-4 gap-y-3">
            <div class="min-w-0 grow basis-56"><p class="font-semibold">{{ $s->t('title') }}</p><p class="text-sm text-muted">{{ $s->t('provider') }}</p></div>
            @if ($s->is_sample)<x-sample />@else<span class="badge badge-iris"><x-icon name="check" :size="14" />{{ __('Verified') }}</span>@endif
            <span class="badge badge-neutral">{{ $s->isClosed() ? __('Closed') : ($s->deadline ? $s->deadline->translatedFormat('j F Y') : __('No deadline listed')) }}</span>
            <div class="flex gap-2">
                <a href="{{ route('admin.scholarships.edit', $s) }}" class="btn btn-white btn-sm">{{ __('Edit') }}</a>
                <x-delete-button :action="route('admin.scholarships.destroy', $s)" :name="$s->t('title')" />
            </div>
        </div>
    @empty
        <x-empty icon="award" :title="__('No scholarships yet')" />
    @endforelse
</div>
@endsection
