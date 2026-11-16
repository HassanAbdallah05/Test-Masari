@extends('layouts.app')
@section('title', __('Saved majors'))

@section('content')
<div class="wrap">
    <x-page-head :title="__('Saved majors')" :back="route('dashboard')" :backLabel="__('Dashboard')">
        @if ($majors->count() > 1)
            <x-slot:actions><a href="{{ route('compare', ['ids' => $majors->take(3)->pluck('id')->join(',')]) }}" class="btn btn-white"><x-icon name="columns" :size="16" />{{ __('Compare saved majors') }}</a></x-slot:actions>
        @endif
    </x-page-head>

    @if ($majors->isEmpty())
        <x-empty icon="bookmark" sticker="heart" :title="__('No saved majors yet')">
            <x-slot:action><a href="{{ route('majors.index') }}" class="btn btn-primary btn-sm">{{ __('Explore majors') }}</a></x-slot:action>
        </x-empty>
    @else
        <div class="grid gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
            @foreach ($majors as $m)
                <div class="flex flex-col gap-2">
                    <x-major-card :major="$m" :saved="true" class="grow" />
                    <form method="POST" action="{{ route('majors.save', $m) }}">@csrf<button class="btn btn-quiet btn-sm text-muted"><x-icon name="x" :size="16" />{{ __('Remove from saved') }}</button></form>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
