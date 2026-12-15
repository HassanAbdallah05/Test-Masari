@props(['action', 'question'])
{{-- Removes a whole history after the student confirms; the question says what goes and that it cannot be undone. --}}
<form method="POST" action="{{ $action }}" x-data @submit="if (!confirm(@js($question))) $event.preventDefault()">
    @csrf @method('DELETE')
    <button class="btn btn-danger btn-sm"><x-icon name="trash" :size="16" />{{ __('Delete all') }}</button>
</form>
