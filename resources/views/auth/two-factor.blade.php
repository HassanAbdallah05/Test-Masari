@extends('layouts.auth')
@section('title', __('Two-factor authentication'))
@section('heading', __('Two-factor authentication'))
@section('lead', __('Enter the code from your authenticator app, or one of your recovery codes.'))

@section('form')
<form method="POST" action="{{ route('two-factor') }}" class="space-y-4" x-data="{ busy: false }" @submit="busy = true">
    @csrf
    <x-input name="code" :label="__('Code')" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" maxlength="20" dir="ltr" required autofocus />
    <button class="btn btn-primary w-full" :disabled="busy">{{ __('Log in') }}</button>
</form>
@endsection

@section('below')
    <a href="{{ route('login') }}" class="link font-semibold">{{ __('Back to log in') }}</a>
@endsection
