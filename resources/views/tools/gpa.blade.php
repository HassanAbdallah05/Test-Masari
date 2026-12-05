@extends('layouts.app')
@section('title', __('GPA calculator'))

@section('content')
@php
$max = config('masari.gpa.max_courses');
$rows = collect(old('courses', []))->map(fn ($row) => ['grade' => (string) ($row['grade'] ?? ''), 'credits' => (string) ($row['credits'] ?? '')])->values();
$hasOld = $rows->isNotEmpty();
$rows = $rows->pad(4, ['grade' => '', 'credits' => '']);
$num = fn ($v) => number_format((float) $v, 2);
$hours = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
// Everyone except a current KU student also has the admission calculator, so they get the way back to it beside the form.
$other = $student?->education_stage !== 'ku';
@endphp
<div class="wrap {{ $other ? '' : 'wrap-read' }} pb-16">
    <x-page-head :title="__('GPA calculator')" :lead="__('Enter the grade and credit hours of each course, then press Calculate.')" />

    <div class="{{ $other ? 'grid gap-6 lg:grid-cols-[1fr_340px]' : '' }}">
    <div class="min-w-0">
    <form method="POST" action="{{ route('calculator.gpa.save') }}" class="card sm:p-8"
        x-data="{
            scale: @js($scale), rows: @js($rows), max: @js($max),
            prevGpa: @js((string) old('previous_gpa', '')), prevCredits: @js((string) old('previous_credits', '')),
            result: null, tried: false,
            init() {
                // What the student typed stays on this page until they change it, through saving, deleting and reloading.
                const key = 'masari.keep.gpa', fields = ['rows', 'prevGpa', 'prevCredits'];
                if (!@js($hasOld)) {
                    try { const kept = JSON.parse(sessionStorage.getItem(key) || 'null'); if (kept) fields.forEach((f) => { this[f] = kept[f] }) } catch {}
                }
                const keep = () => { try { sessionStorage.setItem(key, JSON.stringify(Object.fromEntries(fields.map((f) => [f, this[f]])))) } catch {} };
                fields.forEach((f) => this.$watch(f, keep));
                keep();
                if (this.semester) this.calc();
            },
            calc() { this.tried = true; this.result = this.semester ? { semester: this.semester, credits: this.credits, cumulative: this.cumulative } : null },
            add() { if (this.rows.length < this.max) this.rows.push({ grade: '', credits: '' }) },
            remove(i) { this.rows.splice(i, 1); if (!this.rows.length) this.add() },
            get counted() { return this.rows.filter((r) => r.grade in this.scale && Number(r.credits) > 0) },
            get credits() { return this.counted.reduce((sum, r) => sum + Number(r.credits), 0) },
            get points() { return this.counted.reduce((sum, r) => sum + Number(r.credits) * this.scale[r.grade], 0) },
            get semester() { return this.credits ? (this.points / this.credits).toFixed(2) : null },
            get cumulative() {
                const gpa = parseFloat(this.prevGpa), done = parseFloat(this.prevCredits);
                return this.credits && !isNaN(gpa) && done > 0 ? ((gpa * done + this.points) / (done + this.credits)).toFixed(2) : null;
            },
        }">
        @csrf
        @if ($errors->any())
            <div class="mb-6 rounded-control bg-bad-bg px-3 py-2.5 text-sm font-medium text-bad" role="alert">
                @foreach (collect($errors->all())->unique() as $message)<p>{{ $message }}</p>@endforeach
            </div>
        @endif

        <fieldset>
            <legend class="form-group">{{ __('This semester') }}</legend>
            <div class="space-y-3">
                <div class="grid grid-cols-[1.25rem_1fr_1fr_2.75rem] gap-2 text-sm font-semibold sm:grid-cols-[4.5rem_1fr_1fr_2.75rem] sm:gap-3" aria-hidden="true">
                    <span></span><span>{{ __('Grade') }}</span><span>{{ __('Credit hours') }}</span><span></span>
                </div>
                <template x-for="(row, i) in rows" :key="i">
                    <div class="grid grid-cols-[1.25rem_1fr_1fr_2.75rem] items-center gap-2 sm:grid-cols-[4.5rem_1fr_1fr_2.75rem] sm:gap-3">
                        <span class="text-sm text-muted"><span class="hidden sm:inline">{{ __('Course') }} </span><span x-text="i + 1"></span></span>
                        <select class="field ps-2 pe-8 sm:ps-3 sm:pe-10" x-model="row.grade" :name="`courses[${i}][grade]`" :aria-label="@js(__('Grade')) + ' ' + (i + 1)">
                            <option value="">—</option>
                            @foreach ($scale as $letter => $points)<option value="{{ $letter }}">{{ $letter }} · {{ number_format($points, 2) }}</option>@endforeach
                        </select>
                        <input class="field num" type="number" min="0.5" max="12" step="0.5" inputmode="decimal" x-model="row.credits" :name="`courses[${i}][credits]`" :aria-label="@js(__('Credit hours')) + ' ' + (i + 1)">
                        <button type="button" @click="remove(i)" class="flex h-11 w-11 items-center justify-center rounded-control text-muted transition-colors hover:bg-canvas hover:text-bad" :aria-label="@js(__('Remove course')) + ' ' + (i + 1)"><x-icon name="x" :size="18" /></button>
                    </div>
                </template>
            </div>
            <button type="button" @click="add()" x-show="rows.length < max" class="btn btn-white btn-sm mt-4">{{ __('Add a course') }}</button>
        </fieldset>

        <fieldset class="mt-8">
            <legend class="form-group">{{ __('Your record so far') }} <span class="font-normal text-muted">({{ __('optional') }})</span></legend>
            <p class="hint -mt-1 mb-4">{{ __('Fill in both to see your new cumulative GPA.') }}</p>
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="previous_gpa" class="label">{{ __('Current cumulative GPA') }}</label>
                    <input id="previous_gpa" name="previous_gpa" type="number" min="0" max="{{ max($scale) }}" step="0.01" inputmode="decimal" x-model="prevGpa" class="field num">
                </div>
                <div>
                    <label for="previous_credits" class="label">{{ __('Completed credit hours') }}</label>
                    <input id="previous_credits" name="previous_credits" type="number" min="1" max="300" step="0.5" inputmode="decimal" x-model="prevCredits" class="field num">
                </div>
            </div>
        </fieldset>

        {{-- The result of the last Calculate. The entries above stay as they are, so they can be changed and calculated again. --}}
        <p x-cloak x-show="tried && !result" class="mt-8 rounded-control bg-warn-bg px-3 py-2.5 text-sm font-medium text-warn" role="status">{{ __('Add at least one course with its grade and credit hours.') }}</p>
        <dl class="mt-8 grid gap-3 sm:grid-cols-3" aria-live="polite">
            <div class="rounded-card bg-canvas p-4"><dt class="text-sm text-muted">{{ __('Semester GPA') }}</dt><dd class="mt-1 text-2xl leading-8 font-semibold" x-text="result?.semester ?? '—'">—</dd></div>
            <div class="rounded-card bg-canvas p-4"><dt class="text-sm text-muted">{{ __('Credit hours') }}</dt><dd class="mt-1 text-2xl leading-8 font-semibold" x-text="result?.credits ?? '—'">—</dd></div>
            <div class="rounded-card bg-canvas p-4"><dt class="text-sm text-muted">{{ __('Cumulative GPA') }}</dt><dd class="mt-1 text-2xl leading-8 font-semibold" x-text="result?.cumulative ?? '—'">—</dd></div>
        </dl>

        <div class="mt-6 flex flex-wrap items-center justify-end gap-3">
            @if ($student)
                <button class="btn btn-white" :disabled="!semester"><x-icon name="bookmark" :size="18" />{{ __('Save result') }}</button>
            @elseif (! auth()->check())
                <a href="{{ route('login') }}" class="btn btn-white">{{ __('Log in to save results') }}</a>
            @endif
            <button type="button" @click="calc()" class="btn btn-primary"><x-icon name="calculator" :size="18" />{{ __('Calculate') }}</button>
        </div>
    </form>

    @if ($student)
        <section id="saved" class="mt-10 scroll-mt-24">
            <h2 class="h-section">{{ __('Saved GPA results') }}</h2>
            @if ($saved->isEmpty())
                <p class="mt-3 text-sm text-muted">{{ __('Nothing saved yet') }}</p>
            @else
                <ul class="rows mt-4">
                    @foreach ($saved as $row)
                        @php $out = $row->output_snapshot; @endphp
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3.5 sm:px-5">
                            <div class="min-w-0 grow basis-56">
                                <p class="font-semibold">{{ __('Semester GPA') }} {{ $num($out['semester']) }}@if ($out['cumulative'] !== null) · {{ __('Cumulative GPA') }} {{ $num($out['cumulative']) }}@endif</p>
                                <p class="text-sm text-muted">{{ $row->saved_at->translatedFormat('j M Y, H:i') }} · {{ trans_choice('{1} :count course|[2,*] :count courses', $out['courses'], ['count' => $out['courses']]) }} · {{ __(':count credit hours', ['count' => $hours($out['credits'])]) }}</p>
                            </div>
                            <x-delete-button :action="route('calculator.gpa.forget', $row)" :name="__('this result')" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
    </div>
    @if ($other)
        <aside>
            <a href="{{ route('calculator') }}" class="card card-link flex items-center justify-between gap-3"><span><span class="block font-semibold">{{ __('Calculator') }}</span><span class="block text-sm text-muted">{{ __('For high-school students and graduates.') }}</span></span><x-icon name="arrow" :size="18" class="shrink-0 text-muted" /></a>
        </aside>
    @endif
    </div>
</div>
@endsection
