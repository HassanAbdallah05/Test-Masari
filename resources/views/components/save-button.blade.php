@props(['major', 'saved' => false, 'small' => false])
{{-- Guests are sent to log in by the auth middleware, then returned here. --}}
<form method="POST" action="{{ route('majors.save', $major) }}">
    @csrf
    <button class="btn {{ $saved ? 'btn-outline' : 'btn-white' }} {{ $small ? 'btn-sm' : '' }}" aria-pressed="{{ $saved ? 'true' : 'false' }}">
        <x-icon name="bookmark" :size="16" class="{{ $saved ? 'fill-current' : '' }}" />
        {{ $saved ? __('Saved') : __('Save major') }}
    </button>
</form>
