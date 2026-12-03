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
    <x-input name="email" type="email" :label="__('Email')" autocomplete="email" autocapitalize="none" spellcheck="false" dir="ltr" maxlength="255" required />
    @unless ($open)
        <x-input name="password" type="password" :label="__('Password')" autocomplete="new-password" required />
        <x-input name="password_confirmation" type="password" :label="__('Repeat password')" autocomplete="new-password" required />
    @endunless
    <div class="space-y-3">
        <div>
            <label class="flex items-start gap-2.5 text-sm leading-5"><input type="checkbox" name="terms" value="1" class="mt-0.5 h-4 w-4 shrink-0 accent-iris" required @checked(old('terms'))>
                <span>{{ __('I accept the') }} <a href="{{ route('data') }}" target="_blank" rel="noopener" class="link font-semibold">{{ __('Terms and Privacy Policy') }}</a></span></label>
            @error('terms')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-start gap-2.5 text-sm leading-5"><input type="checkbox" name="profiling" value="1" class="mt-0.5 h-4 w-4 shrink-0 accent-iris" @checked(old('profiling'))>
            <span>{{ __('Let Masari remember my interests from our chats.') }} <span class="text-muted">{{ __('Optional. You can change this in settings.') }}</span></span></label>
    </div>
    <div class="flex justify-center pt-1"><button class="btn btn-primary min-w-48" :disabled="busy">{{ __('Get started') }}</button></div>
</form>
@endsection

@section('below')
    <a href="{{ route('login') }}" class="link font-semibold">{{ __('Log in') }}</a> · <a href="{{ route('data') }}" class="link">{{ __('How Masari uses your data') }}</a>
@endsection
