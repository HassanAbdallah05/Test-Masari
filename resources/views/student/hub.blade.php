@extends('layouts.app')
@section('title', __('Profile'))

@section('content')
@php
$links = [
    [route('settings'), 'user', __('Personal information'), $user->email, null],
    [route('profile'), 'book', __('Academic information'), $user->education_stage ? __(config('masari.stages.'.$user->education_stage)) : __('Not set'), null],
    [route('preferences'), 'sliders', __('My interests and preferences'), $pending ? trans_choice('{1} :count suggestion to review|[2,*] :count suggestions to review', $pending, ['count' => $pending]) : null, $pending ?: null],
    [route('recommendations.history'), 'compass', __('Recommendation history'), trans_choice('{0} Nothing saved yet|{1} :count saved|[2,*] :count saved', $runs, ['count' => $runs]), null],
    $user->education_stage === 'ku'
        ? [route('calculator.gpa').'#saved', 'calculator', __('Saved GPA results'), trans_choice('{0} Nothing saved yet|{1} :count saved|[2,*] :count saved', $results, ['count' => $results]), null]
        : [route('calculator.results'), 'calculator', __('My eligibility results'), trans_choice('{0} Nothing saved yet|{1} :count saved|[2,*] :count saved', $results, ['count' => $results]), null],
    [route('chat'), 'help', __('Chat history'), trans_choice('{0} Nothing saved yet|{1} :count saved|[2,*] :count saved', $chats, ['count' => $chats]), null],
    [route('settings').'#privacy', 'shield', __('Privacy and settings'), null, null],
];
@endphp
<div class="wrap wrap-read pb-16">
    <x-page-head :title="$user->name" :back="route('dashboard')" :backLabel="__('Dashboard')" />

    <ul class="rows">
        @foreach ($links as [$url, $icon, $title, $detail, $count])
            <li><a href="{{ $url }}" class="flex items-center gap-4 px-4 py-4 sm:px-5">
                <span class="flex shrink-0 text-iris"><x-icon :name="$icon" :size="22" /></span>
                <span class="min-w-0 grow"><span class="block font-semibold">{{ $title }}</span>@if ($detail)<span class="block truncate text-sm text-muted">{{ $detail }}</span>@endif</span>
                @if ($count)<span class="flex h-6 min-w-6 items-center justify-center rounded-full bg-iris px-1.5 text-xs font-semibold text-white">{{ $count }}</span>@endif
                <x-icon name="arrow" :size="18" class="shrink-0 text-muted" />
            </a></li>
        @endforeach
    </ul>

    <form method="POST" action="{{ route('logout') }}" class="mt-6">@csrf<button class="btn btn-white"><x-icon name="logout" :size="16" />{{ __('Log out') }}</button></form>
</div>
@endsection
