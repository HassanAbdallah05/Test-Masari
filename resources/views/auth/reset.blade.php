@extends('layouts.auth')
@section('title', __('Choose a new password'))
@section('heading', __('Choose a new password'))

@section('form')
<form method="POST" action="{{ route('password.update') }}" class="space-y-4" x-data="{ p: '', c: '' }">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-input name="email" type="email" :label="__('Email')" :value="$email" autocomplete="email" required />
    <x-input name="password" type="password" :label="__('New password')" autocomplete="new-password" minlength="8" x-model="p" required>
        <p class="hint flex items-center gap-1.5" :class="p.length >= 8 && 'text-ok'"><span x-cloak x-show="p.length >= 8"><x-icon name="check" :size="14" /></span>{{ __('At least 8 characters.') }}</p>
    </x-input>
    <x-input name="password_confirmation" type="password" :label="__('Repeat password')" autocomplete="new-password" minlength="8" x-model="c" required>
        <p x-cloak x-show="c.length" class="hint flex items-center gap-1.5" :class="p === c ? 'text-ok' : 'text-warn'"><span x-show="p === c"><x-icon name="check" :size="14" /></span><span x-text="p === c ? @js(__('The passwords match.')) : @js(__('The passwords do not match yet.'))"></span></p>
    </x-input>
    <button class="btn btn-primary w-full">{{ __('Save new password') }}</button>
</form>
@endsection
