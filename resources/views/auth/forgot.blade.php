@extends('layouts.auth')
@section('title', __('Forgot password'))
@section('heading', __('Reset your password'))
@section('lead', __('Enter your account email and we will send a reset link.'))

@section('form')
<form method="POST" action="{{ route('password.email') }}" class="space-y-4">
    @csrf
    <x-input name="email" type="email" :label="__('Email')" autocomplete="email" required autofocus />
    <button class="btn btn-primary w-full">{{ __('Send reset link') }}</button>
</form>
@endsection

@section('below')<a href="{{ route('login') }}" class="link font-medium">{{ __('Back to log in') }}</a>@endsection
