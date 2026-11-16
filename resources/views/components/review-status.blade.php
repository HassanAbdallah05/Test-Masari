@props(['status'])
@php [$class, $label] = match ($status) {
    'approved' => ['badge-ok', __('Approved')],
    'rejected' => ['badge-bad', __('Rejected')],
    default => ['badge-warn', __('Awaiting review')],
}; @endphp
<span {{ $attributes->class(['badge', $class]) }}>{{ $label }}</span>
