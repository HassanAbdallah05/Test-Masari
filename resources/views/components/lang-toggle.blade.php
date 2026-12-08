@php $to = app()->getLocale() === 'ar' ? 'en' : 'ar'; @endphp
<form method="POST" action="{{ route('locale', $to) }}">
    @csrf
    <button {{ $attributes->class('btn btn-quiet btn-sm gap-1.5 px-3') }} lang="{{ $to }}" aria-label="{{ $to === 'ar' ? 'التحويل إلى العربية' : 'Switch to English' }}">
        <x-icon name="globe" :size="16" />{{ $to === 'ar' ? 'العربية' : 'English' }}
    </button>
</form>
