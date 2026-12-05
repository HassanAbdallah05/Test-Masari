@extends('layouts.app')
@section('title', __('Settings'))

@section('content')
<div class="wrap wrap-read pb-16">
    <x-page-head :title="__('Settings')" :back="route('profile.hub')" :backLabel="__('Profile')" />

    <div class="space-y-6">
        @include('settings._account', ['action' => route('settings.update'), 'cancel' => route('settings')])
        @include('settings._password', ['action' => route('settings.password')])
        @include('settings._appearance')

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
