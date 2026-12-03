@extends('layouts.base')
@php
$links = [
    ['admin.dashboard', 'admin.dashboard', __('Overview'), 'grid'],
    ['admin.colleges', 'admin.colleges*', __('Colleges'), 'building'],
    ['admin.majors', 'admin.majors*', __('Majors'), 'book'],
    ['admin.careers', 'admin.careers*', __('Careers'), 'briefcase'],
    ['admin.tags', 'admin.tags*', __('Interest tags'), 'compass'],
    ['admin.reports', 'admin.reports*', __('Reported replies'), 'help'],
    ['admin.updates', 'admin.updates*', __('Data updates'), 'upload'],
];
@endphp

@section('body')
<div class="min-h-dvh lg:grid lg:grid-cols-[248px_1fr]">
    <aside class="border-line bg-surface lg:sticky lg:top-0 lg:h-dvh lg:border-e">
        <div class="flex h-14 items-center justify-between gap-3 border-b border-line px-4 lg:h-16 lg:px-5">
            <div class="flex items-center gap-2"><x-logo /><span class="badge badge-iris"><x-icon name="shield" :size="14" />{{ __('Admin') }}</span></div>
            <div class="flex items-center gap-1.5 lg:hidden"><x-theme-picker /><x-lang-toggle /></div>
        </div>
        <nav aria-label="{{ __('Administration') }}" class="flex gap-1 overflow-x-auto p-2 lg:block lg:space-y-1 lg:p-3">
            @foreach ($links as [$route, $match, $label, $icon])
                @php $on = request()->routeIs($match); @endphp
                <a href="{{ route($route) }}" @if ($on) aria-current="page" @endif
                    class="flex h-11 shrink-0 items-center gap-3 rounded-card px-3 text-sm font-medium transition-colors {{ $on ? 'bg-lilac text-iris-deep' : 'text-deep hover:bg-canvas' }}">
                    <x-icon :name="$icon" :size="18" />{{ $label }}</a>
            @endforeach
        </nav>
        <div class="hidden border-t border-line p-3 lg:absolute lg:inset-x-0 lg:bottom-0 lg:block">
            <div class="flex items-center justify-between gap-2">
                <p class="min-w-0 truncate px-3 text-sm font-semibold">{{ auth()->user()->name }}</p>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-quiet btn-sm px-3"><x-icon name="logout" :size="16" />{{ __('Log out') }}</button></form>
            </div>
            <div class="mt-1 flex items-center gap-1">
                <x-theme-picker :up="true" />
                <x-lang-toggle />
            </div>
        </div>
    </aside>

    <main id="main" class="min-w-0 px-4 pb-16 sm:px-6 lg:px-10">
        <div class="mx-auto max-w-[1040px]">
            @if ($errors->any())
                <div class="mt-6 rounded-card border border-bad/30 bg-bad-bg p-4 text-sm text-bad" role="alert">
                    <ul class="space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif
            @yield('content')
            <form method="POST" action="{{ route('logout') }}" class="mt-10 lg:hidden">@csrf<button class="btn btn-white btn-sm"><x-icon name="logout" :size="16" />{{ __('Log out') }}</button></form>
        </div>
    </main>
</div>
@endsection
