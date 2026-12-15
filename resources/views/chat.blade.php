@extends('layouts.app')
@section('title', $name)

@section('content')
{{-- The conversation with Masari across the whole page, like a chat app: messages in one centred column, the field
     to type in at the bottom, and earlier chats in a narrow rail on the side that opens when the pointer rests on it.
     On a phone the rail is a drawer opened from the clock button. --}}
<div x-data="{ rail: false }" @keydown.escape.window="rail = false" class="relative flex h-[calc(100dvh-3.5rem-76px)] lg:h-[calc(100dvh-4rem)]">
    <div x-cloak x-show="rail" x-transition.opacity @click="rail = false" class="fixed inset-0 z-40 bg-black/50 lg:hidden" aria-hidden="true"></div>

    {{-- Earlier conversations. Opening one brings it back into the chat. --}}
    <aside id="chat-history" aria-labelledby="previous-chats" @mouseenter="rail = true" @mouseleave="rail = false" @focusin="rail = true" @focusout="$el.contains($event.relatedTarget) || (rail = false)"
        class="fixed inset-y-0 start-0 z-50 flex flex-col overflow-hidden bg-surface transition-[width,box-shadow] duration-200 ease-out lg:absolute lg:z-30 lg:border-e lg:border-line"
        :class="rail ? 'w-72 shadow-xl' : 'w-0 lg:w-14'">
        <div class="flex w-72 flex-col gap-1 p-2">
            <form method="POST" action="{{ route('assistant.clear') }}">
                @csrf @method('DELETE')
                <button class="flex h-10 w-full items-center gap-3 rounded-control px-2.5 text-sm font-semibold hover:bg-canvas" title="{{ __('New chat') }}"><x-icon name="plus" class="shrink-0" /><span class="whitespace-nowrap transition-opacity" :class="rail || 'opacity-0'">{{ __('New chat') }}</span></button>
            </form>
            <p class="flex h-10 items-center gap-3 px-2.5 text-sm text-muted"><x-icon name="clock" class="shrink-0" /><span id="previous-chats" class="whitespace-nowrap font-semibold transition-opacity" :class="rail || 'opacity-0'">{{ __('Previous chats') }}</span></p>
        </div>
        <ul x-show="rail" x-transition.opacity.duration.150ms class="w-72 min-h-0 grow overflow-y-auto px-2 pb-3">
            @forelse ($chats as $chat)
                <li class="group flex items-center rounded-control hover:bg-canvas" @if (request()->route('chat')?->is($chat)) aria-current="true" @endif>
                    <a href="{{ route('chat.open', $chat) }}" class="min-w-0 grow px-2.5 py-2">
                        <span class="block truncate text-sm font-medium" dir="auto">{{ $chat->title }}</span>
                        <span class="block text-xs text-muted">{{ \Illuminate\Support\Carbon::parse($chat->messages_max_sent_at ?? $chat->created_at)->diffForHumans() }}</span>
                    </a>
                    <form method="POST" action="{{ route('chat.forget', $chat) }}" x-data @submit="if (!confirm(@js(__('Delete this chat? This cannot be undone.')))) $event.preventDefault()">
                        @csrf @method('DELETE')
                        <button class="flex h-8 w-8 items-center justify-center rounded-full text-muted hover:text-bad lg:opacity-0 lg:group-hover:opacity-100 lg:focus:opacity-100" aria-label="{{ __('Delete') }}" title="{{ __('Delete') }}"><x-icon name="x" :size="14" /></button>
                    </form>
                </li>
            @empty
                <li class="px-2 py-2 text-sm text-muted">{{ __('Nothing yet.') }}</li>
            @endforelse
        </ul>
        {{-- Every chat, with deleting one or all of them, is on its own page. --}}
        <a x-show="rail" href="{{ route('chat.history') }}" class="mx-2 mb-3 flex h-10 w-68 shrink-0 items-center gap-3 rounded-control px-2.5 text-sm font-semibold text-muted hover:bg-canvas hover:text-iris"><x-icon name="trash" :size="18" class="shrink-0" />{{ __('Manage chat history') }}</a>
    </aside>

    <div class="flex min-w-0 grow flex-col lg:ps-14" x-data="companion({ history: @js($history), start: @js($start), clearUrl: '{{ route('assistant.clear') }}', url: '{{ route('companion.answer') }}', askUrl: '{{ route('assistant.message') }}', csrf: '{{ csrf_token() }}', first: @js($opening), pet: @js(auth()->user()?->companion_pet), petUrl: '{{ route('companion.pet') }}', reportUrl: '{{ url('/chat/messages') }}', name: @js(\App\Http\Controllers\CompanionController::name(auth()->user())), renameUrl: @js(auth()->check() && ! auth()->user()->isAdmin() ? route('companion.rename') : null), skipped: @js(__('Skip')), none: @js(__('None of these')), back: @js(__('Something else')), unavailable: @js(__('Masari could not answer just now. Your messages are kept.')) })">
        <header class="flex shrink-0 items-center gap-3 border-b border-line px-4 py-3 sm:px-6">
            <button type="button" @click="rail = true" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-muted hover:bg-canvas hover:text-iris lg:hidden" aria-label="{{ __('Previous chats') }}" aria-controls="chat-history" :aria-expanded="rail"><x-icon name="clock" /></button>
            @if (config('masari.companion.choose_pet'))<button type="button" class="agent-face transition hover:scale-105" @click="choosing = !choosing" :aria-expanded="choosing" aria-label="{{ __('Choose your companion') }}"><x-pet :size="30" /></button>@else<span class="agent-face" style="view-transition-name: masari-face" aria-hidden="true"><x-pet :size="30" /></span>@endif
            <div class="min-w-0 grow">
                <p class="flex items-center gap-1.5 font-semibold leading-5" x-show="!naming">
                    <span x-text="name"></span>
                    <button type="button" x-cloak x-show="renameUrl" @click="naming = true; $nextTick(() => $refs.name.select())" class="flex h-6 w-6 items-center justify-center rounded-full text-muted hover:bg-canvas hover:text-iris" aria-label="{{ __('Rename') }}"><x-icon name="pencil" :size="14" /></button>
                </p>
                <form x-cloak x-show="naming" @submit.prevent="rename()" class="flex items-center gap-2">
                    <label for="companion-name" class="sr-only">{{ __('Name') }}</label>
                    <input id="companion-name" x-ref="name" x-model="draft" maxlength="20" class="field h-9 max-w-40 px-3 text-sm" dir="auto" @keydown.escape="naming = false">
                    <button class="btn btn-primary btn-sm px-3">{{ __('Save') }}</button>
                </form>
                @if (config('masari.ai.live'))<p class="text-xs text-muted" x-show="!naming">{{ __('Study help by AI') }}</p>@endif
            </div>
            <a href="{{ route('preferences') }}" class="btn btn-white relative h-10 w-10 shrink-0 px-0" aria-label="{{ __('My interests and preferences') }}" title="{{ __('My interests and preferences') }}"><x-icon name="sliders" />@if ($pending = auth()->user()->pendingSuggestions())<span class="absolute -end-1.5 -top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-iris px-1 text-xs font-semibold text-white" aria-label="{{ trans_choice('{1} :count suggestion to review|[2,*] :count suggestions to review', $pending, ['count' => $pending]) }}">{{ $pending }}</span>@endif</a>
        </header>

        @if (config('masari.companion.choose_pet'))
        {{-- Pick a companion: a row of small pictures. Shown first to a student who has not chosen one; reopened from the face above. --}}
        <div x-cloak x-show="choosing" class="flex items-center gap-2 border-b border-line px-4 py-3 sm:px-6" role="group" aria-label="{{ __('Choose your companion') }}">
            @foreach (config('masari.companion.pets') as $key => $pet)
                <button type="button" @click="pick('{{ $key }}')" :aria-pressed="pet === '{{ $key }}'" aria-label="{{ __($pet['name']) }}" title="{{ __($pet['name']) }}"
                    class="flex h-12 w-12 items-center justify-center rounded-full border bg-canvas transition hover:scale-105 hover:border-iris"
                    :class="pet === '{{ $key }}' ? 'border-iris ring-2 ring-iris/30' : 'border-line'">
                    <x-pet :name="$key" :size="30" />
                </button>
            @endforeach
        </div>
        @endif

        <div x-ref="log" class="min-h-0 grow overflow-y-auto" aria-live="polite">
            <div class="mx-auto max-w-3xl space-y-6 px-4 py-6 sm:px-6 lg:py-10">
                <template x-for="(m, n) in thread" :key="n">
                    <div class="bubble-in flex" :class="m.role === 'user' ? 'justify-end' : 'justify-start'">
                        {{-- The student's messages sit in a bubble on their side; Masari's replies are plain text across the column. --}}
                        <div dir="auto" :class="m.role === 'user' ? 'max-w-[80%] rounded-3xl bg-iris px-4 py-2.5 leading-7 text-white' : 'w-full leading-7 text-ink'">
                            <p x-show="m.role === 'user'" class="whitespace-pre-line" x-text="m.text"></p>
                            {{-- Masari's replies keep their paragraphs, lists and code; masariFormat escapes the text first. --}}
                            <div x-show="m.role !== 'user'" class="reply" x-html="m.role !== 'user' ? masariFormat(m.text) : ''"></div>
                            <div class="mt-3 flex flex-wrap gap-1.5" x-show="m.links && m.links.length">
                                <template x-for="l in (m.links || [])" :key="l.url"><a :href="l.url" class="badge badge-iris" x-text="l.label"></a></template>
                            </div>
                            <template x-if="m.role !== 'user' && m.id && !m.key && !m.question && !['guide', 'greet'].includes(m.tag)">
                                <button type="button" class="mt-2 block text-xs text-muted underline-offset-2 hover:underline disabled:no-underline" :disabled="m.reported" @click="report(m)"
                                    x-text="m.reported ? @js(__('Reported. Thank you.')) : @js(__('Report as incorrect'))"></button>
                            </template>
                        </div>
                    </div>
                </template>
                <div x-cloak x-show="busy" x-transition.opacity.duration.200ms class="flex items-center gap-2.5 text-sm text-muted" role="status">
                    <span class="flex gap-1" aria-hidden="true"><span class="h-2 w-2 animate-bounce rounded-full bg-fog"></span><span class="h-2 w-2 animate-bounce rounded-full bg-fog [animation-delay:.15s]"></span><span class="h-2 w-2 animate-bounce rounded-full bg-fog [animation-delay:.3s]"></span></span>{{ __('Thinking…') }}</div>
            </div>
        </div>

        <div class="mx-auto w-full max-w-3xl shrink-0 px-4 pt-2 pb-4 sm:px-6 sm:pb-6" :class="busy && 'pointer-events-none opacity-60'">
            <p x-cloak x-show="q.at && q.type === 'text'" class="mb-2 text-xs font-medium text-muted" x-text="@js(__('Question :at of up to :of')).replace(':at', q.at).replace(':of', q.of)"></p>
            {{-- Answers the student can tap --}}
            <div class="flex flex-wrap gap-2" x-show="q.options && q.options.length">
                <template x-for="o in (q.options || [])" :key="o.label">
                    <div>
                        <template x-if="o.url"><a :href="o.url" class="btn btn-sm h-auto min-h-10 rounded-full px-4 py-2" :class="o === q.options.find(x => x.url) && q.type === 'done' ? 'btn-primary' : 'btn-white'" x-text="o.label"></a></template>
                        <template x-if="!o.url && q.type !== 'multi'"><button type="button" @click="choose(o)" class="btn btn-white btn-sm h-auto min-h-10 rounded-full px-4 py-2" x-text="o.label"></button></template>
                        <template x-if="q.type === 'multi'"><button type="button" @click="toggle(o.value)" :aria-pressed="picked.includes(o.value)" class="btn btn-sm h-auto min-h-10 rounded-full px-4 py-2" :class="picked.includes(o.value) ? 'btn-primary' : 'btn-white'" x-text="o.label"></button></template>
                    </div>
                </template>
            </div>
            <button type="button" x-cloak x-show="q.type === 'multi'" @click="done()" class="btn btn-primary btn-sm mt-3">{{ __('Done') }}<x-icon name="arrow" :size="16" /></button>

            {{-- One field for everything typed: an answer when the question asks for one, otherwise a question for the companion --}}
            <form @submit.prevent="submit()" class="ask-bar" style="view-transition-name: ask-bar" :class="q.options && q.options.length && 'mt-4'">
                <label for="companion-input" class="sr-only">{{ __('Message') }}</label>
                <input id="companion-input" x-model="input" :type="q.type === 'number' ? 'number' : 'text'" :inputmode="q.type === 'number' ? 'decimal' : 'text'" min="0" max="100" step="0.01" maxlength="500" autocomplete="off" dir="auto"
                    :placeholder="q.type === 'number' ? @js(__('Type a percentage, 0 to 100')) : (q.type === 'text' ? @js(__('Type your answer')) : (q.type === 'scale' ? @js(__('Or tell me in your own words')) : @js(__('Or ask me anything'))))">
                <button type="button" x-cloak x-show="q.skip" @click="skip()" class="shrink-0 rounded-full px-3 text-sm font-semibold text-muted hover:text-iris">{{ __('Skip') }}</button>
                <button class="btn btn-primary" :disabled="!String(input).trim()" aria-label="{{ __('Send') }}"><x-icon name="arrow" class="-rotate-90 rtl:scale-x-100" /></button>
            </form>
            <div x-cloak x-show="error" class="mt-3 rounded-control bg-bad-bg px-3 py-2.5 text-sm text-bad" role="alert">
                <p x-text="error"></p>
                {{-- When Masari cannot answer, the student can try again or carry on with the services that need no AI. --}}
                <div x-show="failed" class="mt-2 flex flex-wrap items-center gap-2">
                    <button type="button" @click="retry()" class="btn btn-white btn-sm" :disabled="busy">{{ __('Retry') }}</button>
                    <a href="{{ route('majors.index') }}" class="btn btn-quiet btn-sm">{{ __('Explore majors') }}</a>
                    <a href="{{ route('calculator') }}" class="btn btn-quiet btn-sm">{{ __('Calculator') }}</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
