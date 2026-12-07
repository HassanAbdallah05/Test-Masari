@extends('layouts.admin')
@section('title', __('Interest tags'))

@section('content')
<x-admin-head :title="__('Interest tags')" />

<x-notice tone="plain" class="mb-5">{{ __('A tag counts in the ranking only when it is active and its link to a major is approved.') }}</x-notice>

<h2 id="tags" class="scroll-mt-6 font-semibold">{{ __('Tags') }}</h2>
<div class="table-wrap mt-3 overflow-x-auto">
    <table class="table">
        <thead><tr><th>{{ __('Tag') }}</th><th>{{ __('Status') }}</th><th>{{ __('Why it was added') }}</th><th>{{ __('Links') }}</th><th></th></tr></thead>
        <tbody>
            @foreach ($tags as $tag)
                <tr>
                    <td class="font-medium">{{ $tag->t('name') }}</td>
                    <td><span class="badge {{ ['active' => 'badge-ok', 'pending' => 'badge-warn', 'retired' => 'badge-neutral'][$tag->status] ?? 'badge-neutral' }}">{{ __(ucfirst($tag->status)) }}</span></td>
                    {{-- The reason only matters for a tag waiting for review or retired; active tags leave it out to keep the list short. --}}
                    <td class="text-muted">@if ($tag->status !== 'active'){{ __($tag->status === 'retired' ? $tag->retired_reason : $tag->added_reason) }}@endif</td>
                    <td>{{ $tag->links_count }}</td>
                    <td>
                        <form method="POST" action="{{ route('admin.tags.review', $tag) }}" class="flex items-center justify-end gap-2" x-data="{ open: false }">
                            @csrf @method('PUT')
                            @if ($tag->status === 'active')
                                {{-- Retiring needs a reason, so the field opens only after Retire is pressed. --}}
                                <template x-if="open">
                                    <span class="flex items-center gap-2">
                                        <label class="sr-only" for="reason-{{ $tag->id }}">{{ __('Reason for retiring') }}</label>
                                        <input id="reason-{{ $tag->id }}" name="reason" class="field h-9 w-44" placeholder="{{ __('Reason for retiring') }}" required x-init="$el.focus()" @keydown.escape="open = false">
                                    </span>
                                </template>
                                <button type="button" x-show="!open" @click="open = true" class="btn btn-white btn-sm">{{ __('Retire') }}</button>
                                <button x-cloak x-show="open" name="decision" value="retired" class="btn btn-white btn-sm">{{ __('Retire') }}</button>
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
<x-pager :items="$tags" />

<h2 id="links" class="mt-10 scroll-mt-6 font-semibold">{{ __('Links between majors and tags') }}</h2>
<x-admin-filter class="mt-3" name="status" anchor="links" :label="__('Status')" :all="__('All statuses')" :value="$status" :options="['pending' => __('Awaiting review'), 'approved' => __('Approved'), 'rejected' => __('Rejected')]" />
@if ($links->isEmpty())
    <x-empty icon="check" :title="__('Nothing with this status')" />
@else
<div class="table-wrap overflow-x-auto">
    <table class="table">
        <thead><tr><th>{{ __('Major') }}</th><th>{{ __('Tag') }}</th><th>{{ __('Supporting course') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
        <tbody>
            @foreach ($links as $link)
                <tr>
                    <td class="font-medium">{{ $link->major->t('name') }}</td>
                    <td>{{ $link->tag->t('name') }}</td>
                    <td>
                        @foreach ($link->supporting_course_evidence as $course)
                            <p>{{ app()->getLocale() === 'ar' ? ($course['name_ar'] ?? $course['name_en']) : $course['name_en'] }}
                                <span class="badge badge-neutral ms-1">{{ __(ucfirst($course['category'])) }}</span></p>
                            <p class="text-xs text-muted">{{ ($course['is_sample'] ?? false) ? __('Sample record') : ($course['source'] ?? '') }}</p>
                        @endforeach
                    </td>
                    <td><x-review-status :status="$link->review_status" /></td>
                    <td>
                        <form method="POST" action="{{ route('admin.tags.link', [$link->major_id, $link->tag_id]) }}" class="flex flex-wrap items-center justify-end gap-2">
                            @csrf @method('PUT')
                            @if ($link->review_status !== 'approved')<button name="decision" value="approved" class="btn btn-primary btn-sm">{{ __('Approve') }}</button>@endif
                            @if ($link->review_status !== 'rejected')<button name="decision" value="rejected" class="btn btn-white btn-sm">{{ __('Reject') }}</button>@endif
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<x-pager :items="$links" />
@endif
@endsection
