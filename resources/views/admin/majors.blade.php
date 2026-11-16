@extends('layouts.admin')
@section('title', __('Majors'))

@section('content')
<x-admin-head :title="__('Majors')">
    <a href="{{ route('admin.majors.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus" :size="16" />{{ __('Add major') }}</a>
</x-admin-head>

<div class="space-y-3">
    @foreach ($majors as $m)
        <div class="card flex flex-wrap items-center gap-x-4 gap-y-3">
            <div class="min-w-0 grow basis-56"><p class="font-semibold">{{ $m->t('name') }}</p><p class="truncate text-sm text-muted">{{ $m->college->t('name') }}</p></div>
            <div class="flex flex-wrap gap-1.5">
                <span class="badge {{ $m->is_sample ? 'badge-warn' : 'badge-ok' }}">{{ $m->is_sample ? __('Sample record') : __('Verified') }}</span>
                <span class="badge {{ $m->rule ? ($m->rule->is_demo ? 'badge-warn' : 'badge-ok') : 'badge-neutral' }}">{{ $m->rule ? ($m->rule->is_demo ? __('Demonstration rule') : __('Verified rule')) : __('No rule') }}</span>
                <span class="badge badge-neutral">{{ trans_choice('{0} No careers|{1} :count career|[2,*] :count careers', $m->careers_count, ['count' => $m->careers_count]) }}</span>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('admin.majors.edit', $m->id) }}" class="btn btn-white btn-sm">{{ __('Edit') }}</a>
                <x-delete-button :action="route('admin.majors.destroy', $m->id)" :name="$m->t('name')" />
            </div>
        </div>
    @endforeach
</div>
@endsection
