@props(['status'])
@php
[$class, $icon] = match ($status) {
    'meets' => ['badge-ok', 'check'],
    'not_met' => ['badge-bad', 'x'],
    'not_checked' => ['badge-neutral', 'clock'],
    default => ['badge-warn', 'help'],
};
@endphp
<span {{ $attributes->class(['badge', $class]) }}><x-icon :name="$icon" :size="14" />{{ \App\Services\AdmissionEvaluator::statusLabel($status) }}</span>
