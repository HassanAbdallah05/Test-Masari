@extends('layouts.auth')
@section('title', $admin ? __('Administrator log in') : __('Log in'))
@section('heading', $admin ? __('Administrator log in') : __('Log in'))

@section('form')
<form method="POST" action="{{ $admin ? route('admin.login') : route('login') }}" class="space-y-4" x-data="{ busy: false }" @submit="busy = true">
    @csrf
    <x-input name="email" type="email" :label="__('Email')" autocomplete="username" required autofocus />
    <x-input name="password" type="password" :label="__('Password')" autocomplete="current-password" required />
    <div class="flex items-center justify-between gap-3 text-sm">
        <label class="inline-flex min-h-11 items-center gap-2"><input type="checkbox" name="remember" value="1" class="h-4 w-4 accent-iris">{{ __('Keep me logged in') }}</label>
        @unless ($admin)<a href="{{ route('password.request') }}" class="link font-medium">{{ __('Forgot password') }}</a>@endunless
    </div>
    <button class="btn btn-primary w-full" :disabled="busy">{{ __('Log in') }}</button>
</form>
@endsection

@section('below')
    @unless ($admin)
        <a href="{{ route('register') }}" class="link font-semibold">{{ __('Create account') }}</a>
    @endunless
@endsection
