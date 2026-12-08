@extends('layouts.admin')
@section('title', __('Data updates'))

@section('content')
<x-admin-head :title="__('Data updates')" />

{{-- The KU Update Agent: what it watches, when it last got through, and the button that runs it by hand. --}}
<section class="card mb-5" aria-labelledby="agent" x-data="{ busy: false }">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-lilac text-iris"><x-icon name="bot" :size="24" /></span>
        <div class="min-w-0 grow basis-56">
            <h2 id="agent" class="font-semibold">{{ __('KU Update Agent') }}</h2>
            <p class="text-sm text-muted">{{ __('Checks the official KU sources for changes.') }}</p>
        </div>
        <span x-show="!busy" class="badge {{ $unreached ? 'badge-warn' : 'badge-neutral' }}">{{ $unreached ? trans_choice('{1} :count source not reached|[2,*] :count sources not reached', $unreached, ['count' => $unreached]) : __('Idle') }}</span>
        <span x-cloak x-show="busy" class="badge badge-iris" role="status">{{ __('Checking sources…') }}</span>
    </div>
    <dl class="mt-5 grid gap-3 sm:grid-cols-3">
        <div class="rounded-card bg-canvas p-4"><dt class="text-sm text-muted">{{ __('Last successful check') }}</dt><dd class="mt-1 font-semibold">{{ $lastCheck ? $lastCheck->translatedFormat('j M Y, H:i') : __('Not yet available') }}</dd></div>
        <div class="rounded-card bg-canvas p-4"><dt class="text-sm text-muted">{{ __('Sources monitored') }}</dt><dd class="mt-1 font-semibold">{{ $sources->count() }}</dd></div>
        <div class="rounded-card bg-canvas p-4"><dt class="text-sm text-muted">{{ __('Changes awaiting approval') }}</dt><dd class="mt-1 font-semibold">@if ($pending)<a href="{{ route('admin.updates', ['status' => 'pending']) }}" class="link">{{ $pending }}</a>@else 0 @endif</dd></div>
    </dl>
    <details class="mt-4 text-sm">
        <summary class="cursor-pointer font-medium">{{ __('Official sources being monitored') }}</summary>
        <ul class="mt-3 space-y-3">
            @foreach ($sources as $source)
                <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                    <span class="min-w-0 grow basis-64"><a href="{{ $source->public_url }}" target="_blank" rel="noopener" class="link font-medium">{{ $source->title }}</a><span class="block text-muted">{{ $source->publisher }}</span></span>
                    <span class="text-muted">
                        @if ($source->last_checked_at === null){{ __('Not checked yet') }}
                        @elseif ($source->last_check_ok){{ __('Checked :date', ['date' => $source->last_checked_at->translatedFormat('j M Y, H:i')]) }}
                        @else<span class="text-warn">{{ __('Not reached on :date', ['date' => $source->last_checked_at->translatedFormat('j M Y, H:i')]) }}</span>@endif
                    </span>
                </li>
            @endforeach
        </ul>
    </details>
    <form method="POST" action="{{ route('admin.updates.run') }}" class="mt-5 flex flex-wrap gap-3" @submit="busy = true">@csrf
        <a href="{{ route('admin.sources') }}" class="btn btn-white order-last"><x-icon name="settings" :size="18" />{{ __('Manage sources') }}</a>
        <button class="btn btn-primary" :disabled="busy"><x-icon name="refresh" :size="18" /><span x-show="!busy">{{ __('Run KU Update Agent') }}</span><span x-cloak x-show="busy">{{ __('Checking sources…') }}</span></button>
    </form>
</section>

<x-notice tone="plain" class="mb-5">{{ __('Nothing reaches students until approved.') }}</x-notice>

<x-admin-filter name="status" :label="__('Status')" :all="__('All statuses')" :value="$status" :options="['pending' => __('Awaiting review'), 'approved' => __('Approved'), 'rejected' => __('Rejected')]" />

<div class="space-y-3">
    @forelse ($updates as $u)
        <a href="{{ route('admin.updates.show', $u) }}" class="card card-link flex flex-wrap items-center gap-x-4 gap-y-2">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-lilac text-iris"><x-icon name="upload" /></span>
            <span class="min-w-0 grow basis-56"><span class="block font-semibold">{{ $u->t('title') }}</span><span class="block text-sm text-muted">{{ __($u->source) }} · {{ $u->created_at->translatedFormat('j M Y') }}</span></span>
            <span class="text-sm text-muted">{{ trans_choice('{1} :count change|[2,*] :count changes', count($u->changes), ['count' => count($u->changes)]) }}</span>
            <x-review-status :status="$u->status" />
        </a>
    @empty
        <x-empty icon="upload" :title="$status ? __('Nothing with this status') : __('No data updates yet.')" />
    @endforelse
</div>
@endsection
