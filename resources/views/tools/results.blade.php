@extends('layouts.app')
@section('title', __('My eligibility results'))

@section('content')
<div class="wrap wrap-read pb-16">
    <x-page-head :title="__('My eligibility results')" :lead="__('The latest check for each major, from your actual scores.')" :back="route('calculator')" :backLabel="__('Calculator')">
        <x-slot:actions><a href="{{ route('calculator') }}" class="btn btn-primary">{{ __('Check another major') }}</a></x-slot:actions>
    </x-page-head>

    @if ($saved->isEmpty())
        <x-empty icon="calculator" :title="__('No saved results yet')">
            <x-slot:action><a href="{{ route('calculator') }}" class="btn btn-primary btn-sm">{{ __('Check my eligibility') }}</a></x-slot:action>
        </x-empty>
    @else
        <ul class="rows">
            @foreach ($saved as $row)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3.5 sm:px-5">
                    <a href="{{ route('calculator.result', $row->major) }}" class="min-w-0 grow basis-56 hover:text-iris">
                        <span class="block font-semibold">{{ $row->major->t('name') }}</span>
                        <span class="block text-sm text-muted">{{ $row->major->college->t('name') }} · {{ $row->saved_at->translatedFormat('j M Y') }}</span>
                    </a>
                    @if ($outdated[$row->id])<span class="badge badge-warn">{{ __('Out of date') }}</span>@endif
                    <x-status :status="$row->output_snapshot['status'] ?? 'not_checked'" />
                    <x-delete-button :action="route('calculator.result.forget', $row->major)" :name="$row->major->t('name')" />
                </li>
            @endforeach
        </ul>
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted">{{ __('Meeting the published conditions is not a guarantee of admission.') }}</p>
            <form method="POST" action="{{ route('calculator.results.forget') }}" x-data @submit="if (!confirm(@js(__('Delete all your saved eligibility results? This cannot be undone.')))) $event.preventDefault()">
                @csrf @method('DELETE')<button class="btn btn-white btn-sm text-bad">{{ __('Delete all') }}</button>
            </form>
        </div>
    @endif
</div>
@endsection
