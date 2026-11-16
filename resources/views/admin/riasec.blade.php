@extends('layouts.admin')
@section('title', __('RIASEC mappings'))

@section('content')
<x-admin-head :title="__('RIASEC mappings')" />

<x-notice tone="plain" class="mb-5">{{ __('Sample proposals. Only approved mappings reach students.') }}</x-notice>

<div class="space-y-4">
    @foreach ($mappings as $map)
        <form method="POST" action="{{ route('admin.riasec.review', $map) }}" class="card" x-data="{ w: @js($map->weights()), open: {{ $map->status === 'pending' ? 'true' : 'false' }} }">
            @csrf @method('PUT')
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="font-semibold">{{ $map->major->t('name') }}</h2><p class="text-sm text-muted">{{ $map->major->college->t('name') }} · {{ __('Version :n', ['n' => $map->version]) }}</p></div>
                <div class="flex items-center gap-2">@if ($map->regeneration_requested_at)<span class="badge badge-neutral">{{ __('Regeneration requested') }}</span>@endif<x-review-status :status="$map->status" />
                    <button type="button" class="btn btn-white btn-sm" @click="open = !open" :aria-expanded="open"><span x-text="open ? @js(__('Close')) : @js(__('Review'))"></span></button></div>
            </div>

            <div x-cloak x-show="open" x-collapse>
                <div class="mt-5 grid gap-x-8 gap-y-4 border-t border-line pt-5 md:grid-cols-2">
                    @foreach (config('masari.riasec') as $d => [$name, $desc])
                        @php $k = strtolower($d); @endphp
                        <div>
                            <div class="flex items-center justify-between gap-3">
                                <label for="m{{ $map->id }}-{{ $k }}" class="text-sm font-semibold"><span class="me-1.5 inline-flex h-6 w-6 items-center justify-center rounded-full bg-lilac text-xs text-iris-deep">{{ $d }}</span>{{ __($name) }}</label>
                                <input type="number" min="0" max="100" x-model.number="w.{{ $d }}" class="field h-9 w-20 text-center" aria-label="{{ __($name) }}">
                            </div>
                            <input id="m{{ $map->id }}-{{ $k }}" name="{{ $k }}" type="range" min="0" max="100" step="5" x-model.number="w.{{ $d }}" class="mt-2 w-full accent-iris">
                        </div>
                    @endforeach
                </div>
                <div class="mt-5 rounded-card bg-canvas p-4 text-sm"><p class="font-semibold">{{ __('Supporting evidence') }}</p><p class="mt-1 text-deep">{{ $map->t('evidence') ?: __('Not yet available') }}</p>
                    <a href="{{ route('majors.show', $map->major) }}" target="_blank" rel="noopener" class="link mt-2 inline-block font-medium">{{ __('Open the major record') }}</a></div>
                @if ($map->reviewed_at)<p class="hint">{{ __('Last reviewed :date by :name', ['date' => $map->reviewed_at->translatedFormat('j M Y'), 'name' => $map->reviewer?->name ?? '—']) }}</p>@endif
                <div class="mt-5 flex flex-wrap gap-2">
                    <button name="decision" value="approved" class="btn btn-primary btn-sm"><x-icon name="check" :size="16" />{{ __('Approve mapping') }}</button>
                    <button name="decision" value="rejected" class="btn btn-danger btn-sm">{{ __('Reject for further review') }}</button>
                    <button name="decision" value="regenerate" class="btn btn-white btn-sm" formnovalidate>{{ __('Request regeneration') }}</button>
                </div>
            </div>
        </form>
    @endforeach
</div>
@endsection
