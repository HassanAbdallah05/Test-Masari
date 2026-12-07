@extends('layouts.auth')
@section('title', __('Grade level'))
@php $name = $user->first_name ?: $user->name; @endphp
@section('heading', match ($level) {
    'school' => __('Hi :name. Which grade are you in?', ['name' => $name]),
    'university' => __('Which college and major are you in?'),
    default => __('Hi :name. Which one are you?', ['name' => $name]),
})

@section('lead', $level ? __('Step 2 of 2') : __('Step 1 of 2'))

@section('form')
{{-- Asked after sign-up: high-school student, graduate or university student first. A student then picks the grade,
     a graduate is done, and a university student picks the college and then the major. Buttons are
     never disabled: a disabled button's value is left out of the form, and the answer would not arrive. --}}
@if (! $level)
    <div class="space-y-3">
        <a href="{{ route('grade', ['level' => 'school']) }}" class="btn btn-white h-14 w-full justify-between px-5 text-base">
            {{ __('High-school student') }}<x-icon name="arrow" :size="18" class="text-iris" />
        </a>
        {{-- A graduate has no grade to pick, so this choice saves the stage straight away. --}}
        <form method="POST" action="{{ route('grade.store') }}" x-data="{ busy: false }" @submit="busy = true" :class="busy && 'pointer-events-none opacity-60'">
            @csrf
            <button name="stage" value="graduate" class="btn btn-white h-14 w-full justify-between px-5 text-base">
                {{ __('High-school graduate') }}<x-icon name="arrow" :size="18" class="text-iris" />
            </button>
        </form>
        <a href="{{ route('grade', ['level' => 'university']) }}" class="btn btn-white h-14 w-full justify-between px-5 text-base">
            {{ __('University student') }}<x-icon name="arrow" :size="18" class="text-iris" />
        </a>
        @error('stage')<p class="field-error">{{ $message }}</p>@enderror
    </div>
@elseif ($level === 'university')
    {{-- College first, then one of its majors. Each is a list that opens under its field and narrows as the student types. --}}
    <form method="POST" action="{{ route('grade.store') }}" class="space-y-3"
        x-data="{
            colleges: @js($colleges->map(fn ($c) => ['id' => $c->id, 'name' => $c->t('name'), 'majors' => $c->majors->map(fn ($m) => ['id' => $m->id, 'name' => $m->t('name')])->values()])->values()),
            college: null, major: null, cq: '', mq: '', open: null,
            list(items, q, chosen) { return chosen && q === chosen.name ? items : items.filter((i) => window.masariMatch(i.name, q)); },
            pickCollege(c) { this.college = c; this.cq = c.name; this.major = null; this.mq = ''; this.open = 'major'; this.$nextTick(() => this.$refs.major.focus()); },
            toggle(which) { this.open = this.open === which ? null : which; },
            pickMajor(m) { this.major = m; this.mq = m.name; this.open = null; },
        }" @click.outside="open = null" @keydown.escape="open = null">
        @csrf
        <input type="hidden" name="stage" value="ku">
        <input type="hidden" name="current_major_id" :value="major ? major.id : ''">

        <div class="relative">
            <label for="pick-college" class="label">{{ __('College') }}</label>
            <input id="pick-college" x-model="cq" @click="toggle('college'); $el.select()" @keydown.down.prevent="open = 'college'" @input="open = 'college'; college = null; major = null; mq = ''" autocomplete="off" role="combobox" aria-controls="college-list" :aria-expanded="open === 'college'" class="field h-14 pe-11" placeholder="{{ __('Search or choose a college') }}">
            <button type="button" tabindex="-1" @click="toggle('college')" class="absolute end-2 bottom-[9px] flex h-9 w-9 items-center justify-center rounded-full text-muted hover:bg-canvas hover:text-iris" aria-label="{{ __('Show or hide the list') }}"><x-icon name="chevron" :size="18" class="transition-transform" ::class="open === 'college' && 'rotate-180'" /></button>
            <ul id="college-list" x-cloak x-show="open === 'college'" role="listbox" class="absolute inset-x-0 top-full z-20 mt-1 max-h-60 overflow-y-auto rounded-card border-2 border-edge bg-surface p-1 shadow-md">
                <template x-for="c in list(colleges, cq, college)" :key="c.id">
                    <li role="option" :aria-selected="college && college.id === c.id" @mousedown.prevent="pickCollege(c)" class="cursor-pointer rounded-control px-3 py-2.5 hover:bg-canvas" :class="college && college.id === c.id && 'font-semibold text-iris'" x-text="c.name"></li>
                </template>
                <li x-show="!list(colleges, cq, college).length" class="px-3 py-2.5 text-sm text-muted">{{ __('No match') }}</li>
            </ul>
        </div>

        <div class="relative" :class="!college && 'opacity-50'">
            <label for="pick-major" class="label">{{ __('Major') }}</label>
            <input id="pick-major" x-ref="major" x-model="mq" :disabled="!college" @click="toggle('major'); $el.select()" @keydown.down.prevent="open = 'major'" @input="open = 'major'; major = null" autocomplete="off" role="combobox" aria-controls="major-list" :aria-expanded="open === 'major'" class="field h-14 pe-11" placeholder="{{ __('Search or choose a major') }}">
            <button type="button" tabindex="-1" @click="toggle('major')" :disabled="!college" class="absolute end-2 bottom-[9px] flex h-9 w-9 items-center justify-center rounded-full text-muted hover:bg-canvas hover:text-iris" aria-label="{{ __('Show or hide the list') }}"><x-icon name="chevron" :size="18" class="transition-transform" ::class="open === 'major' && 'rotate-180'" /></button>
            <ul id="major-list" x-cloak x-show="open === 'major' && college" role="listbox" class="absolute inset-x-0 top-full z-20 mt-1 max-h-60 overflow-y-auto rounded-card border-2 border-edge bg-surface p-1 shadow-md">
                <template x-for="m in list(college ? college.majors : [], mq, major)" :key="m.id">
                    <li role="option" :aria-selected="major && major.id === m.id" @mousedown.prevent="pickMajor(m)" class="cursor-pointer rounded-control px-3 py-2.5 hover:bg-canvas" :class="major && major.id === m.id && 'font-semibold text-iris'" x-text="m.name"></li>
                </template>
                <li x-show="college && !list(college.majors, mq, major).length" class="px-3 py-2.5 text-sm text-muted">{{ __('No match') }}</li>
            </ul>
        </div>
        @error('current_major_id')<p class="field-error">{{ $message }}</p>@enderror
        @error('stage')<p class="field-error">{{ $message }}</p>@enderror

        <button class="btn btn-primary h-14 w-full" :disabled="!major">{{ __('Continue') }}</button>
        <a href="{{ route('grade') }}" class="block py-2 text-center text-sm font-semibold text-muted hover:text-ink">{{ __('Back') }}</a>
    </form>
@else
    <form method="POST" action="{{ route('grade.store') }}" class="space-y-3" x-data="{ busy: false }" @submit="busy = true" :class="busy && 'pointer-events-none opacity-60'">
        @csrf
        @foreach (config('masari.stages') as $key => $label)
            @continue(in_array($key, ['ku', 'graduate'], true))
            <button name="stage" value="{{ $key }}" class="btn btn-white h-14 w-full justify-between px-5 text-base">
                {{ __($label) }}<x-icon name="arrow" :size="18" class="text-iris" />
            </button>
        @endforeach
        @error('stage')<p class="field-error">{{ $message }}</p>@enderror
        <a href="{{ route('grade') }}" class="block py-2 text-center text-sm font-semibold text-muted hover:text-ink">{{ __('Back') }}</a>
    </form>
@endif
@endsection
