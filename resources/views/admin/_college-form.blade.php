@php $k = $college?->id ?? 'new'; @endphp
<form method="POST" action="{{ $college ? route('admin.colleges.update', $college) : route('admin.colleges.store') }}" class="grid gap-4 sm:grid-cols-2">
    @csrf @if ($college) @method('PUT') @endif
    <div><label class="label" for="name_en_{{ $k }}">{{ __('Name (English)') }}</label><input id="name_en_{{ $k }}" name="name_en" class="field" dir="ltr" value="{{ $college?->name_en }}" required></div>
    <div><label class="label" for="name_ar_{{ $k }}">{{ __('Name (Arabic)') }}</label><input id="name_ar_{{ $k }}" name="name_ar" class="field" dir="rtl" value="{{ $college?->name_ar }}" required></div>
    <div><label class="label" for="d_en_{{ $k }}">{{ __('Description (English)') }}</label><textarea id="d_en_{{ $k }}" name="description_en" rows="2" class="field" dir="ltr">{{ $college?->description_en }}</textarea></div>
    <div><label class="label" for="d_ar_{{ $k }}">{{ __('Description (Arabic)') }}</label><textarea id="d_ar_{{ $k }}" name="description_ar" rows="2" class="field" dir="rtl">{{ $college?->description_ar }}</textarea></div>
    <div class="sm:col-span-2"><button class="btn btn-primary btn-sm">{{ __('Save college') }}</button></div>
</form>
