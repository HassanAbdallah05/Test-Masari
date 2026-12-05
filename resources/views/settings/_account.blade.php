{{-- Name and email: read-only until the person chooses to edit. Needs $user, $action and $cancel. --}}
<form method="POST" action="{{ $action }}" id="account" class="card scroll-mt-6 space-y-5" x-data="{ editing: {{ $errors->hasAny(['first_name', 'last_name', 'email']) ? 'true' : 'false' }} }">
    @csrf @method('PUT')
    <div class="flex items-center justify-between gap-3">
        <h2 class="text-lg font-semibold">{{ $title ?? __('Personal information') }}</h2>
        <button type="button" x-show="!editing" @click="editing = true" class="btn btn-white btn-sm">{{ __('Edit information') }}</button>
    </div>
    <fieldset :disabled="!editing" class="min-w-0 space-y-5 disabled:opacity-80">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="first_name" :label="__('First name')" :value="$user->first_name ?? $user->name" autocomplete="given-name" maxlength="100" required />
            <x-input name="last_name" :label="__('Last name')" :value="$user->last_name" autocomplete="family-name" maxlength="100" required />
        </div>
        <x-input name="email" type="email" :label="__('Email')" :value="$user->email" autocomplete="email" autocapitalize="none" spellcheck="false" dir="ltr" maxlength="255" required />
    </fieldset>
    <div x-cloak x-show="editing" class="flex flex-wrap gap-3">
        <button class="btn btn-primary">{{ __('Save changes') }}</button>
        <a href="{{ $cancel }}" class="btn btn-white">{{ __('Cancel') }}</a>
    </div>
</form>
