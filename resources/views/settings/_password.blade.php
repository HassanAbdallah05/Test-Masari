{{-- Change password: the current one, then the new one twice. Needs $action. --}}
    <form method="POST" action="{{ $action }}" id="security" class="card scroll-mt-6 space-y-5" x-data="{ p: '', c: '' }">
        @csrf @method('PUT')
        <h2 class="text-lg font-semibold">{{ $title ?? __('Password') }}</h2>
        <x-input name="current_password" type="password" :label="__('Current password')" autocomplete="current-password" required />
        <x-input name="password" type="password" :label="__('New password')" autocomplete="new-password" minlength="8" x-model="p" required>
    <p class="hint flex items-center gap-1.5" :class="p.length >= 8 && 'text-ok'"><span x-cloak x-show="p.length >= 8"><x-icon name="check" :size="14" /></span>{{ __('At least 8 characters.') }}</p>
</x-input>
        <x-input name="password_confirmation" type="password" :label="__('Repeat password')" autocomplete="new-password" minlength="8" x-model="c" required>
    <p x-cloak x-show="c.length" class="hint flex items-center gap-1.5" :class="p === c ? 'text-ok' : 'text-warn'"><span x-show="p === c"><x-icon name="check" :size="14" /></span><span x-text="p === c ? @js(__('The passwords match.')) : @js(__('The passwords do not match yet.'))"></span></p>
</x-input>
        <button class="btn btn-white">{{ __('Change password') }}</button>
    </form>
