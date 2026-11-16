@extends('layouts.admin')
@section('title', __('Careers'))

@section('content')
<x-admin-head :title="__('Careers')">
    <a href="{{ route('admin.careers.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus" :size="16" />{{ __('Add career') }}</a>
</x-admin-head>

<div class="space-y-3">
    @foreach ($careers as $c)
        <div class="card flex flex-wrap items-center gap-x-4 gap-y-3">
            <div class="min-w-0 grow basis-56"><p class="font-semibold">{{ $c->t('title') }}</p><p class="text-sm text-muted">{{ $c->t('category') }}</p></div>
            <span class="badge badge-neutral">{{ trans_choice('{0} No majors|{1} :count major|[2,*] :count majors', $c->majors_count, ['count' => $c->majors_count]) }}</span>
            <div class="flex gap-2">
                <a href="{{ route('admin.careers.edit', $c->id) }}" class="btn btn-white btn-sm">{{ __('Edit') }}</a>
                <x-delete-button :action="route('admin.careers.destroy', $c->id)" :name="$c->t('title')" />
            </div>
        </div>
    @endforeach
</div>
@endsection
