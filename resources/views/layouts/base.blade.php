<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="masari-user" content="{{ auth()->id() }}">
    <meta name="theme-color" content="#0F172A">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/images/icon-192.png">
    <title>@hasSection('title')@yield('title') · @endif{{ __('Masari') }}</title>
    <meta name="description" content="{{ __('Explore Kuwait University majors, understand your admission options, and discover academic paths that match your interests and strengths.') }}">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%230F172A'/%3E%3Csvg x='13' y='11' width='38' height='41' viewBox='0 0 478 516'%3E%3Cpolygon points='239,8 102,275 132,326 239,240' fill='%2300B4F5'/%3E%3Cpolygon points='239,8 377,275 347,326 239,240' fill='%232EC1D0'/%3E%3Cpolygon points='86,313 133,374 8,474' fill='%231272CC'/%3E%3Cpolygon points='393,313 346,374 470,474' fill='%23FFFFFF'/%3E%3Cpolygon points='239,286 156,351 239,508' fill='%230B5CB5'/%3E%3Cpolygon points='239,286 322,351 239,508' fill='%238FDDFF'/%3E%3C/svg%3E%3C/svg%3E">
    <script>try { var t = localStorage.getItem('masari.theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'night' : ''); if (t) document.documentElement.dataset.theme = t; } catch (e) {}</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh">
    <a href="#main" class="btn btn-primary fixed start-4 top-3 z-[60] -translate-y-20 focus:translate-y-0">{{ __('Skip to content') }}</a>
    @yield('body')

    {{-- Confirmation messages --}}
    @if (session('status'))
        <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4500)" x-show="show" x-transition.opacity.duration.300ms
            class="fixed inset-x-4 bottom-24 z-50 mx-auto flex max-w-md items-center gap-3 rounded-card bg-band px-4 py-3 text-sm text-white shadow-md lg:bottom-6 print:hidden" role="status">
            <x-icon name="check" :size="18" class="text-[#5eead4]" />
            <span class="grow">{{ session('status') }}</span>
            @if (session('status_link'))<a href="{{ session('status_link')['url'] }}" class="shrink-0 font-semibold underline underline-offset-4">{{ session('status_link')['label'] }}</a>@endif
            <button type="button" @click="show = false" class="rounded-full p-1 hover:bg-white/10" aria-label="{{ __('Dismiss') }}"><x-icon name="x" :size="16" /></button>
        </div>
    @endif
</body>
</html>
