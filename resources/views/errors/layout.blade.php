@extends('layouts.base')
@section('title', $title)
@section('body')
{{-- An error page says what happened in plain words and offers one way forward. --}}
<div class="flex min-h-dvh flex-col">
    <header class="wrap flex h-16 items-center"><x-logo /></header>
    <main id="main" class="wrap flex grow items-center justify-center pb-24">
        <div class="max-w-md text-center">
            <h1 class="h-page">{{ $title }}</h1>
            <p class="lead mt-3">{{ $message }}</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ url('/') }}" class="btn btn-primary">{{ __('Go to the home page') }}</a>
                @if ($retry ?? false)<a href="{{ url()->current() }}" class="btn btn-white">{{ __('Try again') }}</a>@endif
            </div>
        </div>
    </main>
</div>
@endsection
