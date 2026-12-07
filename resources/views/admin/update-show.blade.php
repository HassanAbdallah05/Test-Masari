@extends('layouts.admin')
@section('title', $update->t('title'))

@section('content')
<x-admin-head :title="$update->t('title')">
    <a href="{{ route('admin.updates') }}" class="btn btn-white btn-sm">{{ __('Back to data updates') }}</a>
</x-admin-head>

<section class="card">
    <dl class="grid gap-4 text-sm sm:grid-cols-4">
        <div><dt class="text-muted">{{ __('Status') }}</dt><dd class="mt-1"><x-review-status :status="$update->status" /></dd></div>
        <div><dt class="text-muted">{{ __('Source') }}</dt><dd class="mt-1 font-medium">{{ __($update->source) }}</dd></div>
        <div><dt class="text-muted">{{ __('Source file') }}</dt><dd class="mt-1 font-medium break-all" dir="ltr">{{ $update->file_ref ?: '—' }}</dd></div>
        <div><dt class="text-muted">{{ __('Received') }}</dt><dd class="mt-1 font-medium">{{ $update->created_at->translatedFormat('j M Y, H:i') }}</dd></div>
    </dl>
</section>

<h2 class="mt-8 mb-3 font-semibold">{{ __('Proposed changes') }}</h2>
<div class="space-y-3">
    @foreach ($update->changes as $c)
        <div class="card">
            <p class="font-semibold">{{ __($c['entity']) }} <span class="font-normal text-muted">· {{ __($c['field']) }}</span></p>
            <div class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                {{-- Strong colours and a thick edge so the two sides still read apart on a projector. --}}
                <div class="change-box change-old"><span class="change-label"><x-icon name="x" :size="16" />{{ __('Current') }}</span>{{ __($c['old']) }}</div>
                <div class="change-box change-new"><span class="change-label"><x-icon name="check" :size="16" />{{ __('Proposed') }}</span>{{ __($c['new']) }}</div>
            </div>
        </div>
    @endforeach
</div>

@if ($update->status === 'pending')
    <form method="POST" action="{{ route('admin.updates.review', $update) }}" class="card mt-6">
        @csrf @method('PUT')
        <h2 class="font-semibold">{{ __('Decision') }}</h2>
        <div class="mt-4 flex flex-wrap gap-2">
            <button name="decision" value="approved" class="btn btn-primary btn-sm"><x-icon name="check" :size="16" />{{ __('Approve update') }}</button>
            <button name="decision" value="rejected" class="btn btn-danger btn-sm">{{ __('Reject update') }}</button>
        </div>
    </form>
@else
    <p class="hint mt-6">{{ __('Last reviewed :date by :name', ['date' => $update->reviewed_at?->translatedFormat('j M Y') ?? '—', 'name' => $update->reviewer?->name ?? '—']) }}</p>
@endif
@endsection
