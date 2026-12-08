@props(['action', 'name'])
<form method="POST" action="{{ $action }}" x-data @submit="if (!confirm(@js(__('Delete :name? This cannot be undone.', ['name' => $name])))) $event.preventDefault()">
    @csrf @method('DELETE')
    <button class="btn btn-danger btn-sm">{{ __('Delete') }}</button>
</form>
