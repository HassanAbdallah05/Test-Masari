@extends('layouts.app')
@section('title', __('Privacy and settings'))

@section('content')
<div class="wrap wrap-read pb-16">
    <x-page-head :title="__('Privacy and settings')" :back="route('profile.hub')" :backLabel="__('Profile')" />

    <div class="space-y-6">
        {{-- Personal information: read-only until the student chooses to edit. --}}
        <form method="POST" action="{{ route('settings.update') }}" class="card space-y-5" x-data="{ editing: {{ $errors->hasAny(['first_name', 'last_name', 'email']) ? 'true' : 'false' }} }">
            @csrf @method('PUT')
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">{{ __('Personal information') }}</h2>
                <button type="button" x-show="!editing" @click="editing = true" class="btn btn-white btn-sm">{{ __('Edit information') }}</button>
            </div>
            <fieldset :disabled="!editing" class="min-w-0 space-y-5 disabled:opacity-80">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="first_name" :label="__('First name')" :value="$user->first_name ?? $user->name" autocomplete="given-name" maxlength="100" required />
                    <x-input name="last_name" :label="__('Last name')" :value="$user->last_name" autocomplete="family-name" maxlength="100" required />
                </div>
                <x-input name="email" type="email" :label="__('Email')" :value="$user->email" autocomplete="email" autocapitalize="none" spellcheck="false" dir="ltr" maxlength="255" required />
            </fieldset>
            <div x-cloak x-show="editing" class="flex flex-wrap gap-3">
                <button class="btn btn-primary">{{ __('Save changes') }}</button>
                <a href="{{ route('settings') }}" class="btn btn-white">{{ __('Cancel') }}</a>
            </div>
        </form>

        <form method="POST" action="{{ route('settings.password') }}" class="card space-y-5" x-data="{ p: '', c: '' }">
            @csrf @method('PUT')
            <h2 class="text-lg font-semibold">{{ __('Password') }}</h2>
            <x-input name="current_password" type="password" :label="__('Current password')" autocomplete="current-password" required />
            <x-input name="password" type="password" :label="__('New password')" autocomplete="new-password" minlength="8" x-model="p" required>
        <p class="hint flex items-center gap-1.5" :class="p.length >= 8 && 'text-ok'"><span x-cloak x-show="p.length >= 8"><x-icon name="check" :size="14" /></span>{{ __('At least 8 characters.') }}</p>
    </x-input>
            <x-input name="password_confirmation" type="password" :label="__('Repeat password')" autocomplete="new-password" minlength="8" x-model="c" required>
        <p x-cloak x-show="c.length" class="hint flex items-center gap-1.5" :class="p === c ? 'text-ok' : 'text-warn'"><span x-show="p === c"><x-icon name="check" :size="14" /></span><span x-text="p === c ? @js(__('The passwords match.')) : @js(__('The passwords do not match yet.'))"></span></p>
    </x-input>
            <button class="btn btn-white">{{ __('Change password') }}</button>
        </form>

        <section class="card space-y-5" id="privacy">
            <h2 class="text-lg font-semibold">{{ __('Privacy') }}</h2>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="min-w-0 basis-72 grow">
                    <p class="font-medium">{{ __('Let Masari remember my interests from our chats.') }}</p>
                    <p class="mt-1 text-sm text-muted">{{ $user->profiling_enabled ? __('On. Masari saves interests it notices as suggestions for you to review.') : __('Off. Masari uses what you say only inside the chat and saves none of it.') }}</p>
                </div>
                <x-switch :action="route('preferences.profiling')" name="profiling_enabled" :on="$user->profiling_enabled" :label="__('Let Masari remember my interests from our chats.')" />
            </div>
            <a href="{{ route('data') }}" class="link inline-block text-sm font-semibold">{{ __('How Masari uses your data') }}</a>
        </section>

        {{-- Deleting the account: what goes, then the current password, then one more confirmation. --}}
        <section class="card" x-data="{ open: {{ $errors->has('current_password') && old('_delete') ? 'true' : 'false' }} }">
            <h2 class="text-lg font-semibold">{{ __('Delete account') }}</h2>
            <p class="mt-2 text-sm leading-6 text-deep">{{ __('This removes your account and everything in it: your profile, grades and test scores, interests, chats, recommendations, eligibility results and saved majors. It cannot be undone.') }}</p>
            <button type="button" x-show="!open" @click="open = true" class="btn btn-danger btn-sm mt-4">{{ __('Delete account') }}</button>
            <form method="POST" action="{{ route('settings.delete') }}" x-cloak x-show="open" class="mt-4 space-y-4"
                @submit="if (!confirm(@js(__('Delete your account and everything in it? This cannot be undone.')))) $event.preventDefault()">
                @csrf @method('DELETE')
                <input type="hidden" name="_delete" value="1">
                <div>
                    <label for="delete_password" class="label">{{ __('Current password') }}</label>
                    <input id="delete_password" name="current_password" type="password" autocomplete="current-password" class="field" required>
                    @if (old('_delete'))
                        @error('current_password')<p class="field-error">{{ $message }}</p>@enderror
                    @endif
                </div>
                <div class="flex flex-wrap gap-3">
                    <button class="btn btn-danger">{{ __('Delete my account') }}</button>
                    <button type="button" @click="open = false" class="btn btn-white">{{ __('Cancel') }}</button>
                </div>
            </form>
        </section>
    </div>
</div>
@endsection
