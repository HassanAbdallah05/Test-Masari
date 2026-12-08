@extends('layouts.admin')
@section('title', __('Settings'))

@section('content')
<x-admin-head :title="__('Settings')" />

<div class="max-w-[800px] space-y-6">
    @include('settings._account', ['title' => __('My account'), 'action' => route('admin.settings.update'), 'cancel' => route('admin.settings')])
    @include('settings._password', ['title' => __('Security'), 'action' => route('admin.settings.password')])

    {{-- Two-factor authentication: off, being set up, or on. --}}
    <section id="two-factor" class="card scroll-mt-6 space-y-5">
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-lg font-semibold">{{ __('Two-factor authentication') }}</h2>
            <span class="badge {{ $twoFactorOn ? 'badge-ok' : 'badge-neutral' }}">{{ $twoFactorOn ? __('On') : __('Off') }}</span>
        </div>

        @if ($twoFactorOn)
            <p class="text-sm leading-6 text-deep">{{ __('Logging in asks for your password and then a code from your authenticator app.') }}</p>
            @if (session('recovery_codes'))
                <div class="rounded-card border-2 border-edge bg-canvas p-4">
                    <p class="font-semibold">{{ __('Recovery codes') }}</p>
                    <p class="mt-1 text-sm text-muted">{{ __('Save these somewhere safe now. They are shown only once, and each one works a single time if you lose your app.') }}</p>
                    <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm sm:grid-cols-4" dir="ltr">
                        @foreach (session('recovery_codes') as $code)<li class="rounded-control bg-surface px-2 py-1.5 text-center">{{ $code }}</li>@endforeach
                    </ul>
                </div>
            @else
                <p class="text-sm text-muted">{{ trans_choice('{0} No recovery codes left.|{1} :count recovery code left.|[2,*] :count recovery codes left.', $codesLeft, ['count' => $codesLeft]) }}</p>
            @endif
            <div class="flex flex-wrap items-start gap-3" x-data="{ off: {{ $errors->has('two_factor_password') ? 'true' : 'false' }} }">
                <form method="POST" action="{{ route('admin.two-factor.codes') }}" x-show="!off"
                    @submit="if (!confirm(@js(__('Create new recovery codes? The old ones will stop working.')))) $event.preventDefault()">@csrf
                    <button class="btn btn-white">{{ __('New recovery codes') }}</button>
                </form>
                <button type="button" x-show="!off" @click="off = true" class="btn btn-danger">{{ __('Turn off') }}</button>
                <form method="POST" action="{{ route('admin.two-factor.stop') }}" x-cloak x-show="off" class="w-full space-y-4">
                    @csrf @method('DELETE')
                    <x-input name="two_factor_password" type="password" :label="__('Current password')" autocomplete="current-password" required />
                    <div class="flex flex-wrap gap-3">
                        <button class="btn btn-danger">{{ __('Turn off two-factor authentication') }}</button>
                        <button type="button" @click="off = false" class="btn btn-white">{{ __('Cancel') }}</button>
                    </div>
                </form>
            </div>
        @elseif ($setupKey)
            <ol class="list-decimal space-y-4 ps-5 text-sm leading-6 text-deep">
                <li>{{ __('Open your authenticator app and add an account with this setup key.') }}
                    <p class="mt-2 rounded-control bg-canvas px-3 py-2.5 font-mono text-base tracking-wider break-all" dir="ltr">{{ trim(chunk_split($setupKey, 4, ' ')) }}</p>
                    <a href="{{ $setupUri }}" class="link mt-2 inline-block font-medium">{{ __('Open in an authenticator app on this device') }}</a>
                </li>
                <li>{{ __('Enter the six-digit code the app shows.') }}
                    <form method="POST" action="{{ route('admin.two-factor.confirm') }}" class="mt-2 flex flex-wrap items-start gap-3">
                        @csrf @method('PUT')
                        <div class="w-40"><x-input name="code" :label="__('Code')" inputmode="numeric" autocomplete="one-time-code" maxlength="7" dir="ltr" required /></div>
                        <button class="btn btn-primary mt-[1.75rem]">{{ __('Turn on') }}</button>
                    </form>
                </li>
            </ol>
            <form method="POST" action="{{ route('admin.two-factor.stop') }}">@csrf @method('DELETE')<button class="btn btn-white btn-sm">{{ __('Cancel set-up') }}</button></form>
        @else
            <p class="text-sm leading-6 text-deep">{{ __('Add a second step to logging in: a code from an authenticator app on your phone.') }}</p>
            <form method="POST" action="{{ route('admin.two-factor.start') }}">@csrf<button class="btn btn-primary">{{ __('Set up two-factor authentication') }}</button></form>
        @endif
    </section>

    @include('settings._appearance')
</div>
@endsection
