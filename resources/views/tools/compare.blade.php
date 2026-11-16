@extends('layouts.app')
@section('title', __('Compare majors'))

@section('content')
@php
$na = __('Not yet available');
$E = \App\Services\AdmissionEvaluator::class;
$accent = ['bg-iris', 'bg-teal', 'bg-[#0ea5e9]'];
$tone = ['school' => 'bg-iris', 'english' => 'bg-teal', 'math' => 'bg-[#0ea5e9]', 'arabic' => 'bg-[#64748b]', 'chemistry' => 'bg-[#22d3ee]'];
$pct = fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
@endphp
<div class="wrap" x-data="{ pick: @js($selected->pluck('id')->all()), toggle(id) { this.pick.includes(id) ? this.pick = this.pick.filter(x => x !== id) : (this.pick.length < 3 && this.pick.push(id)) },
        go() { $store.compare.set(this.pick); window.location = $store.compare.url('{{ route('compare') }}') } }"
     x-init="if (!pick.length && $store.compare.ids.length) { pick = [...$store.compare.ids]; go() } else { $store.compare.set(pick) }">
    <x-page-head :title="__('Compare majors')" />


    <section class="card mt-6" aria-labelledby="cmp-pick">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="cmp-pick" class="font-semibold">{{ __('Majors to compare') }} <span class="font-normal text-muted" x-text="`${pick.length} / 3`"></span></h2>
            <button type="button" class="btn btn-primary btn-sm" @click="go()" :disabled="pick.length < 2"><x-icon name="columns" :size="16" />{{ __('Compare selected') }}</button>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach ($all as $m)
                <button type="button" @click="toggle({{ $m->id }})" :aria-pressed="pick.includes({{ $m->id }})" :disabled="!pick.includes({{ $m->id }}) && pick.length >= 3"
                    class="inline-flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm font-medium transition active:scale-[.97] disabled:opacity-40"
                    :class="pick.includes({{ $m->id }}) ? 'border-iris bg-iris text-white' : 'border-line bg-surface text-deep hover:border-iris hover:text-iris'">
                    <span x-show="pick.includes({{ $m->id }})" x-cloak><x-icon name="check" :size="14" /></span>{{ $m->t('name') }}</button>
            @endforeach
        </div>
    </section>

    @if ($selected->count() < 2)
        <x-empty icon="columns" sticker="pip-detective" :title="__('Pick at least two majors')" class="mt-6"></x-empty>
    @else
        @php $cols = $selected->count(); @endphp
        <div class="mt-6 overflow-x-auto rounded-card border border-line bg-surface shadow-sm" tabindex="0" role="region" aria-label="{{ __('Comparison table') }}">
            <table class="cmp w-full border-collapse text-sm" style="min-width: {{ 150 + $cols * 230 }}px">
                <thead>
                    <tr>
                        <th scope="col" class="cmp-label w-[150px]"><span class="sr-only">{{ __('Criterion') }}</span></th>
                        @foreach ($selected as $i => $m)
                            <th scope="col" class="relative border-s border-line p-5 text-start align-top">
                                <span class="absolute inset-x-0 top-0 h-1.5 {{ $accent[$i] }}"></span>
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <a href="{{ route('majors.show', $m) }}" class="text-lg leading-6 font-semibold text-ink hover:text-iris">{{ $m->t('name') }}</a>
                                        <p class="mt-1 text-sm font-normal text-muted">{{ $m->college->t('name') }}</p>
                                    </div>
                                    <button type="button" @click="toggle({{ $m->id }}); go()" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-muted transition hover:bg-bad-bg hover:text-bad" aria-label="{{ __('Remove :name', ['name' => $m->t('name')]) }}"><x-icon name="x" :size="16" /></button>
                                </div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <th scope="row" class="cmp-label"><x-icon name="grid" :size="16" />{{ __('Academic field') }}</th>
                        @foreach ($selected as $m)<td>@if ($m->t('field'))<span class="badge badge-iris">{{ $m->t('field') }}</span>@else<span class="text-muted">{{ $na }}</span>@endif</td>@endforeach
                    </tr>
                    <tr>
                        <th scope="row" class="cmp-label"><x-icon name="info" :size="16" />{{ __('Description') }}</th>
                        @foreach ($selected as $m)<td class="leading-6 text-deep">{{ $m->t('summary') ?: $na }}</td>@endforeach
                    </tr>
                    <tr>
                        <th scope="row" class="cmp-label"><x-icon name="book" :size="16" />{{ __('Main courses') }}</th>
                        @foreach ($selected as $m)
                            <td>@forelse ($m->courses as $c)<span class="cmp-item"><span class="cmp-dot"></span>{{ $c->t('name') }}</span>@empty<span class="text-muted">{{ $na }}</span>@endforelse</td>
                        @endforeach
                    </tr>
                    <tr>
                        <th scope="row" class="cmp-label"><x-icon name="sparkle" :size="16" />{{ __('Skills') }}</th>
                        @foreach ($selected as $m)
                            <td><div class="flex flex-wrap gap-1.5">@forelse ($m->skills as $sk)<span class="badge badge-neutral">{{ $sk->t('name') }}</span>@empty<span class="text-muted">{{ $na }}</span>@endforelse</div></td>
                        @endforeach
                    </tr>
                    <tr>
                        <th scope="row" class="cmp-label"><x-icon name="calculator" :size="16" />{{ __('Equivalent average') }}</th>
                        @foreach ($selected as $m)
                            <td>
                                @if ($m->rule)
                                    <div class="flex h-3 overflow-hidden rounded-full bg-canvas" role="img" aria-label="{{ collect($m->rule->weights)->map(fn ($v, $k) => $E::componentLabel($k).' '.$pct($v * 100))->join(', ') }}">
                                        @foreach ($m->rule->weights as $k => $v)<span class="{{ $tone[$k] ?? 'bg-muted' }} border-e-2 border-white last:border-0" style="width: {{ $v * 100 }}%"></span>@endforeach
                                    </div>
                                    <ul class="mt-3 space-y-1.5">
                                        @foreach ($m->rule->weights as $k => $v)
                                            <li class="flex items-center justify-between gap-3"><span class="inline-flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-full {{ $tone[$k] ?? 'bg-muted' }}"></span>{{ $E::componentLabel($k) }}</span><span class="font-semibold">{{ $pct($v * 100) }}</span></li>
                                        @endforeach
                                    </ul>
                                @else<span class="text-muted">{{ $na }}</span>@endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <th scope="row" class="cmp-label"><x-icon name="shield" :size="16" />{{ __('Admission requirements') }}</th>
                        @foreach ($selected as $m)
                            <td>
                                @if ($m->rule)
                                    <ul class="space-y-1.5">
                                        <li class="cmp-item"><span class="cmp-dot"></span>{{ __('Minimum to apply') }}: {{ __('Science :s% · Arts :a%', ['s' => config('masari.admission.general_min.science'), 'a' => config('masari.admission.general_min.arts')]) }}</li>
                                        @if ($m->rule->min_school !== null)<li class="cmp-item"><span class="cmp-dot"></span>{{ __('College minimum') }}: <b class="font-semibold">{{ $pct($m->rule->min_school) }}</b></li>@endif
                                        @foreach ($m->rule->min_tests ?? [] as $k => $min)<li class="cmp-item"><span class="cmp-dot"></span>{{ $E::componentLabel($k) }}: <b class="font-semibold">≥ {{ $min }}%</b></li>@endforeach
                                        @if (count($m->rule->weights) === 1)<li class="cmp-item"><span class="cmp-dot"></span>{{ __('No aptitude test in the average') }}</li>@endif
                                    </ul>
                                @else<span class="text-muted">{{ $na }}</span>@endif
                            </td>
                        @endforeach
                    </tr>
                    @if ($statuses)
                    <tr>
                        <th scope="row" class="cmp-label"><x-icon name="check" :size="16" />{{ __('Your eligibility') }}</th>
                        @foreach ($selected as $m)<td><x-status :status="$statuses[$m->id]" /><p class="mt-2 text-xs leading-5 text-muted">{{ $E::statusHelp($statuses[$m->id]) }}</p></td>@endforeach
                    </tr>
                    @endif
                    <tr>
                        <th scope="row" class="cmp-label"><x-icon name="briefcase" :size="16" />{{ __('Related careers') }}</th>
                        @foreach ($selected as $m)
                            <td><div class="flex flex-wrap gap-1.5">@forelse ($m->careers as $cr)<a href="{{ route('careers.show', $cr) }}" class="badge badge-iris transition-colors hover:bg-iris hover:text-white">{{ $cr->t('title') }}</a>@empty<span class="text-muted">{{ $na }}</span>@endforelse</div></td>
                        @endforeach
                    </tr>
                    <tr>
                        <th scope="row" class="cmp-label"></th>
                        @foreach ($selected as $m)<td><a href="{{ route('majors.show', $m) }}" class="btn btn-white btn-sm w-full">{{ __('View details') }}</a></td>@endforeach
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-sm text-muted">{{ __('The table describes differences. It does not rank one major above another.') }}</p>
    @endif
</div>
@endsection
