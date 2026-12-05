@props(['name', 'label', 'options', 'value' => null, 'all' => null, 'anchor' => null])
{{-- One drop-down that narrows an admin list. Choosing an option reloads the list; the address keeps the choice. --}}
<form method="GET" action="{{ url()->current() }}{{ $anchor ? '#'.$anchor : '' }}" {{ $attributes->class('mb-5 flex flex-wrap items-center gap-3') }}>
    <label for="filter-{{ $name }}" class="text-sm font-medium">{{ $label }}</label>
    <select id="filter-{{ $name }}" name="{{ $name }}" class="field h-10 w-auto max-w-full min-w-52 py-0" onchange="this.form.requestSubmit()">
        <option value="">{{ $all ?? __('All') }}</option>
        @foreach ($options as $key => $text)<option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $text }}</option>@endforeach
    </select>
    <noscript><button class="btn btn-white btn-sm">{{ __('Apply') }}</button></noscript>
</form>
