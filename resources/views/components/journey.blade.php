@props(['at' => null])
{{-- Where the student is on the way from profile to recommendations. --}}
@php
$u = auth()->user();
$steps = array_values(array_filter([
    ['profile', __('Profile'), (bool) $u->profile->onboarded_at, route('profile')],
    \App\Services\AdmissionEvaluator::canSitAptitude($u->profile->stage) ? ['check', __('Eligibility'), $u->admissionResults()->exists(), route('calculator')] : null,
    ['interests', __('Interests'), $u->questionnaireResults()->exists() || $u->recommendations()->exists(), route('recommendations')],
    ['matches', __('Recommendations'), $u->recommendations()->exists(), route('recommendations')],
]));
@endphp
<ol {{ $attributes->class('flex flex-wrap items-center gap-x-2 gap-y-2 text-sm') }} aria-label="{{ __('Your journey') }}">
    @foreach ($steps as $n => [$key, $label, $done, $url])
        <li class="flex items-center gap-2">
            @if ($n)<x-icon name="arrow" :size="14" class="text-fog" />@endif
            <a href="{{ $url }}" @if ($at === $key) aria-current="step" @endif
                class="flex items-center gap-2 rounded-full py-1 pe-3 ps-1 font-medium transition-colors {{ $at === $key ? 'bg-lilac text-iris-deep' : 'text-muted hover:text-iris' }}">
                <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold {{ $done ? 'bg-ok-bg text-ok' : 'border border-line text-muted' }}">@if ($done)<x-icon name="check" :size="13" />@else{{ $n + 1 }}@endif</span>
                {{ $label }}<span class="sr-only">{{ $done ? __('Done') : __('To do') }}</span>
            </a>
        </li>
    @endforeach
</ol>
