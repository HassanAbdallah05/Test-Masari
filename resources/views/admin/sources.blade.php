@extends('layouts.admin')
@section('title', __('Manage sources'))

@section('content')
<x-admin-head :title="__('Manage sources')">
    <a href="{{ route('admin.updates') }}" class="btn btn-white btn-sm">{{ __('Back to data updates') }}</a>
</x-admin-head>

<div class="space-y-3">
    @forelse ($sources as $source)
        <div class="card" x-data="{ editing: {{ (int) old('source_id') === $source->id ? 'true' : 'false' }} }">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-3" x-show="!editing">
                <div class="min-w-0 grow basis-64">
                    <p class="font-semibold">{{ $source->title }}</p>
                    <p class="text-sm text-muted">{{ $source->publisher }}</p>
                    <a href="{{ $source->public_url }}" target="_blank" rel="noopener" class="link block truncate text-sm" dir="ltr">{{ $source->public_url }}</a>
                </div>
                @if ($source->rules_count)<span class="badge badge-neutral">{{ __('Cited by an admission rule') }}</span>@endif
                <div class="flex gap-2">
                    <button type="button" @click="editing = true" class="btn btn-white btn-sm">{{ __('Edit') }}</button>
                    @unless ($source->rules_count)<x-delete-button :action="route('admin.sources.destroy', $source)" :name="$source->title" />@endunless
                </div>
            </div>
            <form method="POST" action="{{ route('admin.sources.update', $source) }}" x-cloak x-show="editing" class="space-y-4">
                @csrf @method('PUT')
                <input type="hidden" name="source_id" value="{{ $source->id }}">
                @include('admin._source-fields', ['source' => $source, 'prefix' => 'source-'.$source->id, 'old' => (int) old('source_id') === $source->id])
                <div class="flex flex-wrap gap-3">
                    <button class="btn btn-primary">{{ __('Save changes') }}</button>
                    <button type="button" @click="editing = false" class="btn btn-white">{{ __('Cancel') }}</button>
                </div>
            </form>
        </div>
    @empty
        <x-empty icon="file" :title="__('No sources yet')" />
    @endforelse
</div>

<form method="POST" action="{{ route('admin.sources.store') }}" class="card mt-6 space-y-4">
    @csrf
    <h2 class="text-lg font-semibold">{{ __('Add a source') }}</h2>
    @include('admin._source-fields', ['source' => null, 'prefix' => 'new-source', 'old' => ! old('source_id')])
    <button class="btn btn-primary"><x-icon name="plus" :size="16" />{{ __('Add source') }}</button>
</form>
@endsection
