<a href="{{ route('home') }}" {{ $attributes->class('group inline-flex items-center gap-2.5') }} aria-label="{{ __('Masari home') }}">
    <x-logo-mark :size="34" class="transition-transform duration-300 group-hover:-translate-y-0.5 group-hover:scale-105" />
    <span class="font-display text-lg font-extrabold tracking-tight text-ink">{{ app()->getLocale() === 'ar' ? 'مساري' : 'Masari' }}</span>
</a>
