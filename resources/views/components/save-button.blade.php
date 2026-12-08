@props(['major', 'saved' => false])
{{-- A round bookmark button: outlined until the major is saved, filled once it is. Guests are sent to log in by the auth middleware, then returned here. --}}
@php $label = $saved ? __('Saved. Tap to remove.') : __('Save major'); @endphp
<form method="POST" action="{{ route('majors.save', $major) }}">
    @csrf
    <button aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="{{ $label }}" title="{{ $label }}"
        class="flex h-12 w-12 items-center justify-center rounded-full border shadow-sm transition hover:-translate-y-0.5 hover:shadow-md {{ $saved ? 'border-iris bg-iris text-surface' : 'border-line bg-surface text-deep hover:border-iris hover:text-iris' }}">
        <x-icon name="bookmark" :size="20" class="{{ $saved ? 'fill-current' : '' }}" />
    </button>
</form>
