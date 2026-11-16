@extends('layouts.auth')
@php $open = config('masari.open_access'); @endphp
@section('title', __('Create account'))
@section('heading', __('Create account'))

@section('form')
<form method="POST" action="{{ route('register') }}" class="space-y-4" x-data="{ busy: false }" @submit="busy = true">
    @csrf
    <div class="grid gap-4 sm:grid-cols-2">
        <x-input name="first_name" :label="__('First name')" autocomplete="given-name" maxlength="40" required autofocus />
        <x-input name="last_name" :label="__('Last name')" autocomplete="family-name" maxlength="40" required />
    </div>
    <x-input name="username" :label="__('Username')" :hint="__('You log in with this. Letters and numbers, no spaces.')" autocomplete="username" autocapitalize="none" spellcheck="false" dir="ltr" minlength="3" maxlength="30" required />
    @unless ($open)
        <x-input name="email" type="email" :label="__('Email')" autocomplete="email" required />
        <x-input name="password" type="password" :label="__('Password')" autocomplete="new-password" required />
        <x-input name="password_confirmation" type="password" :label="__('Repeat password')" autocomplete="new-password" required />
        <div>
            <label class="flex items-start gap-2.5 text-sm leading-5"><input type="checkbox" name="privacy" value="1" class="mt-0.5 h-4 w-4 accent-iris" required @checked(old('privacy'))>
                <span>{{ __('I understand Masari stores the academic information I enter and gives guidance only.') }}</span></label>
            @error('privacy')<p class="field-error">{{ $message }}</p>@enderror
        </div>
    @endunless
    <div class="flex justify-center pt-1"><button class="btn btn-primary min-w-48" :disabled="busy">{{ __('Get started') }}</button></div>
</form>
@endsection

@section('below')
    <a href="{{ route('login') }}" class="link font-semibold">{{ __('Log in') }}</a> · <a href="{{ route('about') }}#privacy" class="link">{{ __('Privacy') }}</a>
@endsection
