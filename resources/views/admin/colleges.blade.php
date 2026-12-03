@extends('layouts.admin')
@section('title', __('Colleges'))

@section('content')
<div x-data="{ editing: null }">
    <x-admin-head :title="__('Colleges')" />

    @php
    $form = function ($college = null) {
        return view('admin._college-form', ['college' => $college])->render();
    };
    @endphp

    <div class="space-y-3">
        @foreach ($colleges as $c)
            <div class="card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0"><p class="font-semibold">{{ $c->name_en }} <span class="font-normal text-muted" lang="ar">· {{ $c->name_ar }}</span></p>
                        <p class="text-sm text-muted">{{ trans_choice('{0} No majors|{1} :count major|[2,*] :count majors', $c->majors_count, ['count' => $c->majors_count]) }}</p></div>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-white btn-sm" @click="editing = editing === {{ $c->id }} ? null : {{ $c->id }}">{{ __('Edit') }}</button>
                    </div>
                </div>
                <div x-cloak x-show="editing === {{ $c->id }}" x-collapse><div class="mt-5 border-t border-line pt-5">{!! $form($c) !!}</div></div>
            </div>
        @endforeach
    </div>
</div>
@endsection
