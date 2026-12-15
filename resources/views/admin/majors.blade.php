@extends('layouts.admin')
@section('title', __('Majors'))

@section('content')
<x-admin-head :title="__('Majors')">
    <a href="{{ route('admin.majors.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus" :size="16" />{{ __('Add major') }}</a>
</x-admin-head>

<x-admin-filter name="college" :label="__('College')" :all="__('All colleges')" :value="$college" :options="$colleges" />

<div class="space-y-3">
    @forelse ($majors as $m)
        <div class="card flex flex-wrap items-center gap-x-4 gap-y-3">
            <div class="min-w-0 grow basis-56"><p class="font-semibold">{{ $m->t('name') }}</p><p class="truncate text-sm text-muted">{{ $m->college->t('name') }}</p></div>
            <div class="flex flex-wrap gap-1.5">
                @if ($m->review_status !== 'approved')<span class="badge badge-warn">{{ __('Pending review') }}</span>@endif
                @if ($m->is_discontinued)<span class="badge badge-neutral">{{ __('Discontinued') }}</span>@endif
                <span class="badge badge-neutral">{{ trans_choice('{0} No careers|{1} :count career|[2,*] :count careers', $m->careers_count, ['count' => $m->careers_count]) }}</span>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('admin.majors.edit', $m->id) }}" class="btn btn-white btn-sm">{{ __('Edit') }}</a>
                <x-delete-button :action="route('admin.majors.destroy', $m->id)" :name="$m->t('name')" />
            </div>
        </div>
    @empty
        <x-empty icon="book" :title="__('No majors in this college')" />
    @endforelse
</div>
@endsection
