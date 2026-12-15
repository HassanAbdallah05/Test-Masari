@props(['action', 'name', 'fields' => []])
<form method="POST" action="{{ $action }}" x-data @submit="if (!confirm(@js(__('Delete :name? This cannot be undone.', ['name' => $name])))) $event.preventDefault()">
    @csrf @method('DELETE')
    @foreach ($fields as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
    <button class="btn btn-danger btn-sm">{{ __('Delete') }}</button>
</form>
