@extends('layouts.app')
@section('title', __('Settings'))

@section('content')
<div class="wrap max-w-[760px]">
    <x-page-head :title="__('Settings')" :back="route('dashboard')" :backLabel="__('Dashboard')" />

    <div class="space-y-6">
        <form method="POST" action="{{ route('settings.update') }}" class="card space-y-5">
            @csrf @method('PUT')
            <h2 class="text-lg font-semibold">{{ __('Account') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="first_name" :label="__('First name')" :value="$user->first_name ?? $user->name" autocomplete="given-name" maxlength="40" required />
                <x-input name="last_name" :label="__('Last name')" :value="$user->last_name" autocomplete="family-name" maxlength="40" required />
            </div>
            <div><p class="label">{{ __('Username') }}</p><p class="field flex items-center bg-canvas text-muted" dir="ltr">{{ $user->username ?? $user->email }}</p></div>
            <fieldset>
                <legend class="label">{{ __('Interface language') }}</legend>
                <div class="flex gap-2">
                    <label class="chip"><input type="radio" name="locale" value="en" @checked(old('locale', $user->locale) === 'en')><span lang="en">English</span></label>
                    <label class="chip"><input type="radio" name="locale" value="ar" @checked(old('locale', $user->locale) === 'ar')><span lang="ar">العربية</span></label>
                </div>
            </fieldset>
            <button class="btn btn-primary">{{ __('Save settings') }}</button>
        </form>

        @unless (config('masari.open_access'))
        <form method="POST" action="{{ route('settings.password') }}" class="card space-y-5">
            @csrf @method('PUT')
            <h2 class="text-lg font-semibold">{{ __('Password') }}</h2>
            <x-input name="current_password" type="password" :label="__('Current password')" autocomplete="current-password" required />
            <x-input name="password" type="password" :label="__('New password')" :hint="__('At least 8 characters.')" autocomplete="new-password" required />
            <x-input name="password_confirmation" type="password" :label="__('Repeat password')" autocomplete="new-password" required />
            <button class="btn btn-white">{{ __('Change password') }}</button>
        </form>
        @endunless

        <section class="card">
            <h2 class="text-lg font-semibold">{{ __('Privacy') }}</h2>
            <p class="mt-2 text-sm leading-6 text-muted">{{ __('Your data stays with your account.') }}</p>
            <a href="{{ route('about') }}#privacy" class="link mt-3 inline-block text-sm font-semibold">{{ __('Read the privacy notice') }}</a>
        </section>

        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-white"><x-icon name="logout" :size="16" />{{ __('Log out') }}</button></form>
    </div>
</div>
@endsection
