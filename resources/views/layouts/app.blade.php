@extends('layouts.base')
@php
$user = auth()->user();
$isStudent = $user && ! $user->isAdmin();
$nav = [
    ['home', 'home', __('Home'), 'home'],
    ['majors.index', 'majors.*', __('Majors'), 'book'],
    ['careers.index', 'careers.*', __('Careers'), 'briefcase'],
    ['calculator', 'calculator*', __('Calculator'), 'calculator'],
    ['recommendations', 'recommendations*', __('Recommendations'), 'compass'],
];
$account = [
    ['dashboard', __('Dashboard'), 'grid'],
    ['profile.hub', __('Profile'), 'user'],
    ['saved', __('Saved majors'), 'bookmark'],
    ['settings', __('Settings'), 'settings'],
];
@endphp

@section('body')
<div x-data="{ sheet: false }" @keydown.escape.window="sheet = false" class="flex min-h-dvh flex-col pb-[76px] lg:pb-0">
    {{-- Top bar --}}
    <header class="sticky top-0 z-40 border-b border-line bg-surface print:hidden">
        <div class="wrap flex h-14 items-center gap-2 lg:h-16">
            <x-logo class="me-2 lg:me-6" />
            <nav class="hidden items-center gap-0.5 lg:flex" aria-label="{{ __('Main') }}">
                @foreach ($nav as [$route, $match, $label])
                    <a href="{{ route($route) }}" class="nav-link" @if (request()->routeIs($match)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <div class="ms-auto flex items-center gap-1.5">
                {{-- Guests choose theme and language here; once logged in, both are in Settings. --}}
                @guest<x-theme-picker /><x-lang-toggle />@endguest
                @if ($isStudent)
                    <a href="{{ route('dashboard') }}" class="btn btn-white btn-sm hidden lg:inline-flex" @if (request()->routeIs('dashboard')) aria-current="page" @endif><x-icon name="grid" :size="16" />{{ __('Dashboard') }}</a>
                    <div class="relative hidden lg:block" x-data="{ open: false }" @click.outside="open = false">
                        <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="menu" aria-label="{{ __('Account menu') }}"
                            class="flex h-9 w-9 items-center justify-center rounded-full bg-ink text-sm font-semibold text-surface">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</button>
                        <div x-cloak x-show="open" x-transition.origin.top.duration.150ms role="menu" class="absolute end-0 mt-2 w-60 max-w-[calc(100vw-2rem)] rounded-card border-2 border-edge bg-surface p-1.5 shadow-md">
                            <p class="truncate px-3 pt-2 text-sm font-semibold">{{ $user->name }}</p>
                            <p class="truncate px-3 pb-2 text-xs text-muted">{{ $user->email }}</p>
                            @foreach (array_slice($account, 1) as [$route, $label, $icon])
                                <a role="menuitem" href="{{ route($route) }}" class="block rounded-control px-3 py-2 text-sm hover:bg-canvas">{{ $label }}</a>
                            @endforeach
                            <form method="POST" action="{{ route('logout') }}" class="mt-1 border-t border-line pt-1">@csrf
                                <button role="menuitem" class="block w-full rounded-control px-3 py-2 text-start text-sm hover:bg-canvas">{{ __('Log out') }}</button>
                            </form>
                        </div>
                    </div>
                @elseif ($user)
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-white btn-sm">{{ __('Admin') }}</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-quiet btn-sm hidden sm:inline-flex">{{ __('Log in') }}</a>
                    <a href="{{ route('register') }}" class="btn btn-primary btn-sm hidden sm:inline-flex">{{ __('Get started') }}</a>
                @endif
            </div>
        </div>
    </header>

    <main id="main" class="grow">@yield('content')</main>

    {{-- Shown on a page opened from a link in the chat, until the student goes back or closes it. --}}
    @auth
    <div x-data="backToChat" x-cloak x-show="url" x-transition.opacity class="back-chat print:hidden">
        <a :href="url"><x-icon name="arrow" :size="16" class="rotate-180 rtl:rotate-0 rtl:scale-x-100" />{{ __('Back to chat') }}</a>
        <button type="button" @click="close()" aria-label="{{ __('Close') }}"><x-icon name="x" :size="14" /></button>
    </div>
    @endauth

    {{-- The chat fills the screen like a chat app, so it has no footer under it. --}}
    @unless (request()->routeIs('chat', 'chat.open'))
    <footer class="mt-16 border-t border-line sm:mt-20 print:hidden">
        <div class="wrap grid gap-10 py-12 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1fr]">
            <div class="max-w-xs">
                <x-logo />
            </div>
            <div>
                <p class="text-sm font-semibold">{{ __('Explore') }}</p>
                <ul class="mt-3 space-y-2 text-sm text-muted">
                    <li><a class="hover:text-iris" href="{{ route('majors.index') }}">{{ __('Majors') }}</a></li>
                    <li><a class="hover:text-iris" href="{{ route('careers.index') }}">{{ __('Careers') }}</a></li>
                </ul>
            </div>
            <div>
                <p class="text-sm font-semibold">{{ __('Your path') }}</p>
                <ul class="mt-3 space-y-2 text-sm text-muted">
                    <li><a class="hover:text-iris" href="{{ route('calculator') }}">{{ __('Calculator') }}</a></li>
                    <li><a class="hover:text-iris" href="{{ route('questionnaire') }}">{{ __('Interest questionnaire') }}</a></li>
                    <li><a class="hover:text-iris" href="{{ route('recommendations') }}">{{ __('Recommendations') }}</a></li>
                </ul>
            </div>
            <div>
                <p class="text-sm font-semibold">{{ __('About') }}</p>
                <ul class="mt-3 space-y-2 text-sm text-muted">
                    <li><a class="hover:text-iris" href="{{ route('about') }}">{{ __('How Masari works') }}</a></li>
                    <li><a class="hover:text-iris" href="{{ route('data') }}">{{ __('How Masari uses your data') }}</a></li>
                    <li x-data x-cloak x-show="!$store.install.installed">
                        <button type="button" @click="$store.install.run()" :aria-expanded="$store.install.help" class="hover:text-iris">{{ __('Install Masari') }}</button>
                        <p x-show="$store.install.help" class="mt-1 max-w-60 text-xs leading-5">{{ __('Open your browser menu and choose Install app or Add to Home Screen.') }}</p>
                    </li>
                </ul>
            </div>
        </div>
        @if (config('masari.stickers'))
        <div class="wrap border-t border-line py-5 text-xs leading-5 text-muted">
            <a href="https://github.com/Sam721166/stick-it-up" class="hover:text-iris" target="_blank" rel="noopener">{{ __('Stickers by Stick It Up (MIT).') }}</a>
        </div>
        @endif
    </footer>
    @endunless

    {{-- Mobile bottom navigation --}}
    <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] lg:hidden print:hidden" aria-label="{{ __('Main') }}">
        <ul class="mx-auto grid max-w-lg grid-cols-5">
            @php
            $tabs = [
                ['home', 'home', __('Home'), 'home'],
                ['majors.index', 'majors.*', __('Majors'), 'book'],
                ['careers.index', 'careers.*', __('Careers'), 'briefcase'],
                $isStudent ? ['dashboard', 'dashboard', __('Dashboard'), 'grid'] : ['login', 'login', __('Log in'), 'user'],
            ];
            @endphp
            @foreach ($tabs as [$route, $match, $label, $icon])
                @php $on = request()->routeIs($match); @endphp
                <li><a href="{{ route($route) }}" @if ($on) aria-current="page" @endif
                    class="flex h-[60px] flex-col items-center justify-center gap-1 text-[11px] font-medium transition-colors {{ $on ? 'text-iris' : 'text-muted' }}">
                    <x-icon :name="$icon" :size="22" /><span>{{ $label }}</span></a></li>
            @endforeach
            <li><button type="button" @click="sheet = true" :aria-expanded="sheet" aria-controls="more-sheet"
                class="flex h-[60px] w-full flex-col items-center justify-center gap-1 text-[11px] font-medium text-muted">
                <x-icon name="menu" :size="22" /><span>{{ __('More') }}</span></button></li>
        </ul>
    </nav>

    {{-- "More" sheet with secondary destinations --}}
    <div x-cloak x-show="sheet" class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="{{ __('More') }}" id="more-sheet">
        <div x-show="sheet" x-transition.opacity @click="sheet = false" class="absolute inset-0 bg-black/50"></div>
        <div x-show="sheet" x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-full" x-transition:leave="transition duration-150 ease-in" x-transition:leave-end="translate-y-full"
            class="absolute inset-x-0 bottom-0 max-h-[85dvh] overflow-y-auto rounded-t-card bg-surface p-4 pb-[calc(1rem+env(safe-area-inset-bottom))]">
            <div class="mb-2 flex items-center justify-between">
                <p class="px-2 font-semibold">{{ __('More') }}</p>
                <button type="button" @click="sheet = false" class="flex h-11 w-11 items-center justify-center rounded-full hover:bg-canvas" aria-label="{{ __('Close') }}"><x-icon name="x" /></button>
            </div>
            <ul class="grid grid-cols-2 gap-2">
                @foreach (array_slice($nav, 3) as [$route, $match, $label, $icon])
                    <li><a href="{{ route($route) }}" class="flex min-h-14 items-center gap-3 rounded-card border-2 border-edge px-3 text-sm font-medium">{{ $label }}</a></li>
                @endforeach
                @if ($isStudent)
                    @foreach (array_slice($account, 1) as [$route, $label, $icon])
                        <li><a href="{{ route($route) }}" class="flex min-h-14 items-center gap-3 rounded-card border-2 border-edge px-3 text-sm font-medium">{{ $label }}</a></li>
                    @endforeach
                @endif
                <li><a href="{{ route('about') }}" class="flex min-h-14 items-center gap-3 rounded-card border-2 border-edge px-3 text-sm font-medium">{{ __('How Masari works') }}</a></li>
                <li x-cloak x-show="!$store.install.installed"><button type="button" @click="$store.install.run()" class="flex min-h-14 w-full items-center gap-3 rounded-card border-2 border-edge px-3 text-start text-sm font-medium">{{ __('Install Masari') }}</button>
                    <p x-show="$store.install.help" class="mt-2 px-1 text-xs leading-5 text-muted">{{ __('Open your browser menu and choose Install app or Add to Home Screen.') }}</p></li>
            </ul>
            <div class="mt-4 flex items-center justify-between gap-2 border-t border-line pt-4">
                @guest<x-lang-toggle />@endguest
                @if ($user)
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-white btn-sm"><x-icon name="logout" :size="16" />{{ __('Log out') }}</button></form>
                @else
                    <a href="{{ route('register') }}" class="btn btn-primary btn-sm">{{ __('Get started') }}</a>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
