@extends('layouts.app')
@section('title', __('Dashboard'))

@section('content')
@php
$stageLabel = $profile->stage ? __(config('masari.stages.'.$profile->stage)) : __('Not set');
$val = fn ($v) => $v !== null ? rtrim(rtrim(number_format($v, 2), '0'), '.').'%' : '—';
@endphp
<div class="wrap">
    <x-page-head :title="__('Welcome, :name', ['name' => $user->name])" />

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- The student's own profile, large enough to read at a glance --}}
        <section class="card sm:p-8 lg:col-span-3" aria-labelledby="d-profile">
            <div class="flex items-center justify-between gap-3">
                <h2 id="d-profile" class="text-xl font-semibold">{{ __('My academic profile') }}</h2>
                <a href="{{ route('profile') }}" class="btn btn-white btn-sm">{{ __('Edit') }}</a>
            </div>
            <dl class="mt-6 grid gap-3 sm:grid-cols-2 {{ ! $isKu && $canSit ? 'lg:grid-cols-5' : 'lg:grid-cols-3' }}">
                @foreach (array_merge([
                    [__('Academic stage'), $stageLabel],
                ], $isKu ? [
                    [__('College'), $profile->currentMajor?->college->t('name') ?? __('Not set')],
                    [__('Current major'), $profile->currentMajor?->t('name') ?? __('Not set')],
                ] : [
                    [__('Academic stream'), $profile->stream ? __(config('masari.streams.'.$profile->stream)) : __('Not decided yet')],
                    [__('High-school percentage'), $val($record->school_percentage)],
                ], $canSit ? [
                    [__('English aptitude test'), $val($record->apt_english)],
                    [__('Mathematics aptitude test'), $val($record->apt_math)],
                ] : []) as [$k, $v])
                    <div class="rounded-card bg-canvas p-4"><dt class="text-sm text-muted">{{ $k }}</dt><dd class="mt-1 text-xl leading-7 font-semibold">{{ $v }}</dd></div>
                @endforeach
            </dl>
            @if (! empty($profile->favorite_subjects) || ! empty($profile->interests))
                <div class="mt-5 flex flex-wrap gap-2">
                    @foreach ($profile->favorite_subjects ?? [] as $subject)<span class="badge badge-neutral px-3 py-1.5 text-sm">{{ __($subject) }}</span>@endforeach
                    @foreach ($profile->interests ?? [] as $interest)<span class="badge badge-iris px-3 py-1.5 text-sm">{{ __($interest) }}</span>@endforeach
                </div>
            @endif
        </section>

        {{-- What the student can open and where each one stands --}}
        <section class="lg:col-span-3" aria-label="{{ __('Your options') }}">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:gap-4">
                @foreach ($options as $o)
                    <a href="{{ $o['url'] }}" class="feature group">
                        <span class="feature-icon"><x-icon :name="$o['icon']" :size="24" /></span>
                        <span class="min-w-0 grow">
                            <span class="block text-base leading-6 font-semibold">{{ $o['title'] }}</span>
                            <span class="mt-0.5 flex items-center gap-1.5 text-sm {{ $o['done'] ? 'text-ok' : 'text-muted' }}">@if ($o['done'])<x-icon name="check" :size="14" />@endif<span class="truncate">{{ $o['status'] }}</span></span>
                        </span>
                        <span class="feature-go" aria-hidden="true"><x-icon name="arrow" :size="16" /></span>
                    </a>
                @endforeach
            </div>
        </section>

        @if (config('masari.stickers'))
        {{-- Sticker board --}}
        @php $earned = collect($steps)->where('done', true)->count(); @endphp
        <section class="card lg:col-span-3" aria-labelledby="d-stickers">
            <div class="flex items-center justify-between gap-3">
                <h2 id="d-stickers" class="font-semibold">{{ __('My stickers') }} <span class="font-normal text-muted">{{ $earned }} / {{ count($steps) }}</span></h2>
                <span class="text-sm text-muted">{{ __('One per finished step. Drag them around.') }}</span>
            </div>
            <ul class="mt-5 grid gap-3 {{ count($steps) > 6 ? 'grid-cols-4 sm:grid-cols-8' : 'grid-cols-3 sm:grid-cols-6' }}">
                @foreach ($steps as $i => $s)
                    <li class="flex flex-col items-center gap-2 text-center" title="{{ $s['label'] }}">
                        <span class="flex h-20 w-full items-center justify-center rounded-card {{ $s['done'] ? 'bg-lilac' : 'border border-dashed border-line' }}">
                            <x-sticker :name="$s['sticker']" :size="60" :rotate="$i % 2 ? 6 : -6" :locked="! $s['done']" />
                        </span>
                        <span class="sr-only">{{ $s['label'] }}: {{ $s['done'] ? __('Done') : __('To do') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
        @endif

        {{-- The student's own PDF files --}}
        <section class="card lg:col-span-3" aria-labelledby="d-files">
            <div class="flex items-center justify-between gap-3">
                <h2 id="d-files" class="font-semibold">{{ __('My files') }}</h2>
                <form method="POST" action="{{ route('files.store') }}" enctype="multipart/form-data" x-data>
                    @csrf
                    <input type="file" name="file" accept="application/pdf" class="sr-only" x-ref="file" @change="$el.form.submit()">
                    <button type="button" @click="$refs.file.click()" class="btn btn-white btn-sm"><x-icon name="plus" :size="16" />{{ __('Add a PDF') }}</button>
                </form>
            </div>
            @error('file')<p class="field-error mt-2">{{ $message }}</p>@enderror
            @foreach ($user->documents as $doc)
                <div class="mt-3 flex items-center gap-3 rounded-control bg-canvas px-3 py-2.5 text-sm first:mt-4">
                    <x-icon name="file" :size="18" class="shrink-0 text-iris" />
                    <a href="{{ route('files.show', $doc) }}" target="_blank" rel="noopener" class="min-w-0 grow truncate font-medium hover:text-iris">{{ $doc->name }}</a>
                    <span class="shrink-0 text-muted">{{ number_format($doc->size / 1048576, 1) }} MB</span>
                    <x-delete-button :action="route('files.destroy', $doc)" :name="$doc->name" />
                </div>
            @endforeach
        </section>

        @if ($activity->isNotEmpty())
        {{-- Recent activity --}}
        <section class="card lg:col-span-2" aria-labelledby="d-activity">
            <h2 id="d-activity" class="font-semibold">{{ __('Recent activity') }}</h2>
            @foreach ($activity as $a)
                <a href="{{ $a['url'] }}" class="mt-3 flex items-start gap-3 text-sm first:mt-4 hover:text-iris"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-iris"></span><span><span class="block font-medium">{{ $a['text'] }}</span><span class="text-xs text-muted">{{ $a['at']->diffForHumans() }}</span></span></a>
            @endforeach
        </section>
        @endif
    </div>
</div>
@endsection
