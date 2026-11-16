@php
$suggestions = [__('What are the requirements for Computer Engineering?'), __('Compare Accounting and Finance'), __('What careers follow Computer Science?'), __('Who can take the aptitude tests?')];
@endphp
{{-- Masari assistant: floating chat available on every student page. --}}
<div x-data="assistant({ url: '{{ route('assistant.message') }}', clearUrl: '{{ route('assistant.clear') }}', csrf: '{{ csrf_token() }}', history: @js(session('assistant', [])) })"
    @open-assistant.window="show()" @keydown.escape.window="open = false">

    {{-- The mascot sits still in the corner. Press it to chat. --}}
    <div class="mascot-dock" x-cloak x-show="!open">
        <button type="button" aria-label="{{ __('Open the assistant') }}" @click="show()"><x-mascot :size="76" /></button>
    </div>

    <section x-cloak x-show="open" role="dialog" aria-label="{{ __('Masari assistant') }}"
        class="fixed inset-0 z-50 flex flex-col bg-surface lg:inset-auto lg:bottom-6 lg:h-[600px] lg:max-h-[calc(100dvh-6rem)] lg:w-[400px] lg:overflow-hidden lg:rounded-[20px] lg:border lg:border-line lg:shadow-md ltr:lg:right-6 rtl:lg:left-6">
        <header class="flex items-center gap-3 border-b border-line px-4 py-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-lilac"><x-mascot head :size="34" /></span>
            <div class="min-w-0 grow"><h2 class="font-semibold leading-5">{{ __('Masari assistant') }}</h2><p class="text-xs text-muted">{{ __('Demo. Answers from Masari data.') }}</p></div>
            <button type="button" @click="reset()" x-show="messages.length" class="btn btn-quiet btn-sm px-3">{{ __('New chat') }}</button>
            <button type="button" @click="open = false" class="flex h-10 w-10 items-center justify-center rounded-full hover:bg-canvas" aria-label="{{ __('Close') }}"><x-icon name="x" /></button>
        </header>

        <div x-ref="log" class="grow space-y-3 overflow-y-auto bg-canvas px-4 py-4" aria-live="polite">
            <div x-show="!messages.length">
                <div class="mx-auto mb-2 w-fit">
                    <x-mascot :size="104" />
                </div>
                <p class="rounded-card bg-surface p-4 text-sm leading-6 text-deep shadow-sm">{{ __('How can I help? Ask about a major, its courses or admission requirements, a career, or to compare two majors.') }}</p>
                <div class="mt-3 flex flex-col items-start gap-2">
                    @foreach ($suggestions as $s)
                        <button type="button" @click="send(@js($s))" class="rounded-full border border-line bg-surface px-4 py-2 text-start text-sm font-medium text-iris transition hover:border-iris active:scale-[.98]">{{ $s }}</button>
                    @endforeach
                </div>
            </div>

            <template x-for="(m, n) in messages" :key="n">
                <div class="flex items-end gap-2" :class="m.role === 'user' ? 'justify-end' : 'justify-start'">
                    <span x-show="m.role !== 'user'" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-lilac"><x-mascot head :size="24" /></span>
                    <div class="max-w-[80%] rounded-[16px] px-4 py-2.5 text-sm leading-6" dir="auto"
                        :class="m.role === 'user' ? 'bg-iris text-white' : 'bg-surface text-deep shadow-sm'">
                        <p class="whitespace-pre-line" x-text="m.text"></p>
                        <div class="mt-2 flex flex-wrap gap-1.5" x-show="m.links && m.links.length">
                            <template x-for="l in (m.links || [])" :key="l.url"><a :href="l.url" class="badge badge-iris transition-colors hover:bg-iris hover:text-white" x-text="l.label"></a></template>
                        </div>
                        <p class="mt-2 text-xs text-muted" x-show="m.source">{{ __('Source') }}: <a :href="m.source?.url" target="_blank" rel="noopener" class="link" x-text="m.source?.label"></a></p>
                    </div>
                </div>
            </template>

            <div x-show="busy" class="flex items-end justify-start gap-2"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-lilac"><x-mascot head :size="24" /></span><div class="flex gap-1 rounded-[16px] bg-surface px-4 py-3.5 shadow-sm" aria-label="{{ __('Working…') }}">
                <span class="h-2 w-2 animate-bounce rounded-full bg-fog"></span><span class="h-2 w-2 animate-bounce rounded-full bg-fog [animation-delay:.15s]"></span><span class="h-2 w-2 animate-bounce rounded-full bg-fog [animation-delay:.3s]"></span></div></div>

            <div x-show="error" class="flex items-center justify-between gap-3 rounded-card bg-bad-bg px-4 py-3 text-sm text-bad" role="alert">
                <span>{{ __('The assistant is unavailable right now. Try again.') }}</span><button type="button" @click="retry()" class="font-semibold underline">{{ __('Retry') }}</button>
            </div>
        </div>

        <form @submit.prevent="send()" class="flex items-center gap-2 border-t border-line p-3 pb-[calc(.75rem+env(safe-area-inset-bottom))]">
            <label for="assistant-input" class="sr-only">{{ __('Message') }}</label>
            <input id="assistant-input" x-ref="input" x-model="input" maxlength="500" autocomplete="off" dir="auto" class="field h-12 rounded-full bg-canvas px-4" placeholder="{{ __('Type a question') }}">
            <button class="btn btn-primary h-12 w-12 shrink-0 px-0" :disabled="busy || !input.trim()" aria-label="{{ __('Send') }}"><x-icon name="arrow" /></button>
        </form>
    </section>
</div>
