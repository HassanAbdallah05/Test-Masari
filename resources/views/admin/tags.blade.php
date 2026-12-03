@extends('layouts.admin')
@section('title', __('Interest tags'))

@section('content')
<x-admin-head :title="__('Interest tags')" />

<x-notice tone="plain" class="mb-5">{{ __('Sample records. A tag counts in the ranking only when it is active and its link to a major is approved.') }}</x-notice>

<h2 class="font-semibold">{{ __('Tags') }}</h2>
<div class="table-wrap mt-3 overflow-x-auto">
    <table class="table">
        <thead><tr><th>{{ __('Tag') }}</th><th>{{ __('Status') }}</th><th>{{ __('Why it was added') }}</th><th>{{ __('Links') }}</th><th></th></tr></thead>
        <tbody>
            @foreach ($tags as $tag)
                <tr>
                    <td class="font-medium">{{ $tag->t('name') }}</td>
                    <td><span class="badge {{ ['active' => 'badge-ok', 'pending' => 'badge-warn', 'retired' => 'badge-neutral'][$tag->status] ?? 'badge-neutral' }}">{{ __(ucfirst($tag->status)) }}</span></td>
                    <td class="text-muted">{{ $tag->status === 'retired' ? $tag->retired_reason : $tag->added_reason }}</td>
                    <td>{{ $tag->links_count }}</td>
                    <td>
                        <form method="POST" action="{{ route('admin.tags.review', $tag) }}" class="flex flex-wrap items-center justify-end gap-2">
                            @csrf @method('PUT')
                            @if ($tag->status === 'active')
                                <label class="sr-only" for="reason-{{ $tag->id }}">{{ __('Reason for retiring') }}</label>
                                <input id="reason-{{ $tag->id }}" name="reason" class="field h-9 w-44" placeholder="{{ __('Reason for retiring') }}" required>
                                <button name="decision" value="retired" class="btn btn-white btn-sm">{{ __('Retire') }}</button>
                            @else
                                <button name="decision" value="active" class="btn btn-primary btn-sm">{{ __('Activate') }}</button>
                            @endif
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<h2 class="mt-10 font-semibold">{{ __('Links between majors and tags') }}</h2>
<div class="table-wrap mt-3 overflow-x-auto">
    <table class="table">
        <thead><tr><th>{{ __('Major') }}</th><th>{{ __('Tag') }}</th><th>{{ __('Supporting course') }}</th><th>{{ __('Source') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
        <tbody>
            @foreach ($links as $link)
                <tr>
                    <td class="font-medium">{{ $link->major->t('name') }}</td>
                    <td>{{ $link->tag->t('name') }}</td>
                    <td>{{ $link->course->t('name') }}</td>
                    <td class="max-w-xs text-muted">{{ $link->is_sample ? __('Sample record') : $link->source }}</td>
                    <td><x-review-status :status="$link->status" /></td>
                    <td>
                        <form method="POST" action="{{ route('admin.tags.link', $link) }}" class="flex flex-wrap items-center justify-end gap-2">
                            @csrf @method('PUT')
                            <label class="sr-only" for="cat-{{ $link->id }}">{{ __('Required or elective') }}</label>
                            <select id="cat-{{ $link->id }}" name="course_category" class="field h-9 w-32">
                                <option value="required" @selected($link->course_category === 'required')>{{ __('Required') }}</option>
                                <option value="elective" @selected($link->course_category === 'elective')>{{ __('Elective') }}</option>
                            </select>
                            @if ($link->status !== 'approved')<button name="decision" value="approved" class="btn btn-primary btn-sm">{{ __('Approve') }}</button>@endif
                            @if ($link->status !== 'rejected')<button name="decision" value="rejected" class="btn btn-white btn-sm">{{ __('Reject') }}</button>@endif
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
