{{-- Theme and language, for people who are logged in. Guests have both in the top bar instead. --}}
<section id="appearance" class="card scroll-mt-6 space-y-6">
    <h2 class="text-lg font-semibold">{{ __('Appearance') }}</h2>
    <div x-data role="radiogroup" aria-labelledby="theme-label">
        <p id="theme-label" class="label">{{ __('Theme') }}</p>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            @foreach (config('masari.themes') as $key => [$color, $label])
                <button type="button" role="radio" :aria-checked="$store.theme.current === '{{ $key }}'" @click="$store.theme.set('{{ $key }}')"
                    class="flex min-h-11 items-center gap-2.5 rounded-control border px-3 text-start text-sm font-medium transition-colors"
                    :class="$store.theme.current === '{{ $key }}' ? 'border-iris bg-lilac text-iris-deep' : 'border-line hover:bg-canvas'">
                    <span class="h-5 w-5 shrink-0 rounded-full border border-ink/15" style="background: {{ $color }}"></span>
                    <span class="grow">{{ __($label) }}</span>
                    <span x-cloak x-show="$store.theme.current === '{{ $key }}'"><x-icon name="check" :size="16" /></span>
                </button>
            @endforeach
        </div>
    </div>
    <div>
        <p id="language-label" class="label">{{ __('Language') }}</p>
        <div class="flex flex-wrap gap-2" role="group" aria-labelledby="language-label">
            @foreach (['en' => 'English', 'ar' => 'العربية'] as $code => $name)
                @php $current = app()->getLocale() === $code; @endphp
                <form method="POST" action="{{ route('locale', $code) }}">@csrf
                    <button lang="{{ $code }}" @if ($current) aria-pressed="true" disabled @else aria-pressed="false" @endif
                        class="flex min-h-11 min-w-32 items-center justify-between gap-2.5 rounded-control border px-3 text-sm font-medium transition-colors {{ $current ? 'border-iris bg-lilac text-iris-deep' : 'border-line hover:bg-canvas' }}">
                        {{ $name }}@if ($current)<x-icon name="check" :size="16" />@endif
                    </button>
                </form>
            @endforeach
        </div>
    </div>
</section>
