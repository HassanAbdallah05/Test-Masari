@extends('layouts.base')
@section('body')
<div class="flex min-h-dvh flex-col">
    <header class="wrap flex h-16 items-center justify-between"><x-logo /><div class="flex items-center gap-1.5"><x-theme-picker /><x-lang-toggle /></div></header>
    <main id="main" class="wrap flex grow items-start justify-center pt-6 pb-16 sm:items-center sm:pt-0">
        <div class="relative w-full max-w-[440px]">
            <a href="{{ route('home') }}" class="link mb-4 inline-flex items-center gap-1.5 text-sm font-medium"><x-icon name="arrow" :size="16" class="rotate-180 rtl:rotate-0 rtl:scale-x-100" />{{ __('Back to home') }}</a>
            <x-sticker name="pip-coffee" :size="76" :rotate="8" class="absolute -top-10 end-6 z-10" />
            <div class="card p-6 shadow-md sm:p-8">
                <h1 class="text-2xl leading-8 font-semibold">@yield('heading')</h1>
                @hasSection('lead')<p class="mt-2 text-muted">@yield('lead')</p>@endif
                @if (session('status'))<div class="mt-5 rounded-card bg-ok-bg px-4 py-3 text-sm font-medium text-ok" role="status">{{ session('status') }}</div>@endif
                <div class="mt-6">@yield('form')</div>
            </div>
            <div class="mt-5 text-center text-sm text-muted">@yield('below')</div>
        </div>
    </main>
</div>
@endsection
