@extends('layouts.auth')
@php $open = config('masari.open_access') && ! $admin; @endphp
@section('title', $admin ? __('Administrator log in') : __('Log in'))
@section('heading', $admin ? __('Administrator log in') : __('Log in'))

@section('form')
<form method="POST" action="{{ $admin ? route('admin.login') : route('login') }}" class="space-y-4" x-data="{ busy: false }" @submit="busy = true">
    @csrf
    @if ($admin && config('masari.open_access'))
        <p class="rounded-card bg-warn-bg px-4 py-3 text-sm text-warn">{{ __('Password check is off for now. Anyone can open the admin area.') }}</p>
    @elseif ($open)
        <x-input name="email" type="email" :label="__('Email')" autocomplete="username" autocapitalize="none" spellcheck="false" dir="ltr" required autofocus />
    @else
        <x-input name="email" type="email" :label="__('Email')" autocomplete="username" required autofocus />
        <x-input name="password" type="password" :label="__('Password')" autocomplete="current-password" required />
        <div class="flex items-center justify-between gap-3 text-sm">
            <label class="inline-flex min-h-11 items-center gap-2"><input type="checkbox" name="remember" value="1" class="h-4 w-4 accent-iris">{{ __('Keep me logged in') }}</label>
            @unless ($admin)<a href="{{ route('password.request') }}" class="link font-medium">{{ __('Forgot password') }}</a>@endunless
        </div>
    @endif
    <button class="btn btn-primary w-full" :disabled="busy">{{ $admin && config('masari.open_access') ? __('Open the admin area') : __('Log in') }}</button>
</form>
@endsection

@section('below')
    @if ($admin)
        <a href="{{ route('home') }}" class="link font-medium">{{ __('Back to the student site') }}</a>
    @else
        <a href="{{ route('register') }}" class="link font-semibold">{{ __('Create account') }}</a> · <a href="{{ route('admin.login') }}" class="link">{{ __('Admin area') }}</a>
    @endif
@endsection
