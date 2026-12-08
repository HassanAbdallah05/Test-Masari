@php
$pickMajors = $majors->map(fn ($m) => ['id' => $m->id, 'college' => $m->college_id, 'name' => $m->t('name')])->values();
$pickedMajor = old('current_major_id', $profile->enrolled_major_id);
$pickedCollege = $majors->firstWhere('id', (int) $pickedMajor)?->college_id;
@endphp
<div x-data="{ college: @js($pickedCollege ? (string) $pickedCollege : ''), major: @js($pickedMajor ? (string) $pickedMajor : ''), all: @js($pickMajors),
        get options() { return this.all.filter(m => String(m.college) === this.college) } }" class="grid gap-4">
    <div>
        <label for="current_college" class="label">{{ __('College') }}</label>
        <select id="current_college" class="field h-12" x-model="college" @change="major = ''">
            <option value="">{{ __('Choose a college') }}</option>
            @foreach ($colleges as $col)<option value="{{ $col->id }}">{{ $col->t('name') }}</option>@endforeach
        </select>
    </div>
    <div>
        <label for="current_major_id" class="label">{{ __('Major') }}</label>
        <select id="current_major_id" name="current_major_id" class="field h-12" x-model="major" :disabled="!college">
            <option value="" x-text="college ? @js(__('Choose a major')) : @js(__('Choose a college first'))">{{ __('Choose a major') }}</option>
            <template x-for="m in options" :key="m.id"><option :value="String(m.id)" x-text="m.name" :selected="String(m.id) === major"></option></template>
        </select>
        @error('current_major_id')<p class="field-error">{{ $message }}</p>@enderror
    </div>
</div>
