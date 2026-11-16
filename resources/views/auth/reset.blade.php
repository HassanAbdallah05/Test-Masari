@extends('layouts.auth')
@section('title', __('Choose a new password'))
@section('heading', __('Choose a new password'))

@section('form')
<form method="POST" action="{{ route('password.update') }}" class="space-y-4">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-input name="email" type="email" :label="__('Email')" :value="$email" autocomplete="email" required />
    <x-input name="password" type="password" :label="__('New password')" :hint="__('At least 8 characters.')" autocomplete="new-password" required />
    <x-input name="password_confirmation" type="password" :label="__('Repeat password')" autocomplete="new-password" required />
    <button class="btn btn-primary w-full">{{ __('Save new password') }}</button>
</form>
@endsection
