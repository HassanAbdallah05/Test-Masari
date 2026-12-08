@extends('layouts.admin')
@section('title', __('Reported replies'))

@section('content')
<x-admin-head :title="__('Reported replies')" />

<x-admin-filter name="status" :label="__('Status')" :all="__('All statuses')" :value="$status" :options="['pending' => __('Awaiting review'), 'reviewed' => __('Reviewed')]" />

@forelse ($reports as $report)
    @php $question = $report->question(); @endphp
    <article class="card mb-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted">{{ __('Reported :date', ['date' => $report->reported_at->translatedFormat('j M Y, H:i')]) }}</p>
            <span class="badge {{ $report->report_status === 'pending' ? 'badge-warn' : 'badge-ok' }}">{{ $report->report_status === 'pending' ? __('Awaiting review') : __('Reviewed') }}</span>
        </div>
        <dl class="mt-4 space-y-3 text-sm">
            <div><dt class="font-semibold">{{ __('Question') }}</dt><dd class="mt-1 whitespace-pre-line text-deep" dir="auto">{{ $question?->content ?? __('Not yet available') }}</dd></div>
            <div><dt class="font-semibold">{{ __('Reported reply') }}</dt><dd class="mt-1 whitespace-pre-line rounded-control bg-canvas px-3 py-2.5 text-deep" dir="auto">{{ $report->content }}</dd></div>
        </dl>
        @if ($report->report_status === 'pending')
            <form method="POST" action="{{ route('admin.reports.review', $report) }}" class="mt-4">@csrf @method('PUT')<button class="btn btn-primary btn-sm">{{ __('Mark as reviewed') }}</button></form>
        @endif
    </article>
@empty
    <x-empty icon="check" :title="$status ? __('Nothing with this status') : __('No reported replies')" />
@endforelse
@endsection
