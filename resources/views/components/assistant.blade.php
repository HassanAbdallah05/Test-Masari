@php
$route = request()->route();
$subject = $route?->parameter('major');
$opener = app(\App\Services\Assistant\JourneyGuide::class)->opener(auth()->user(), $route?->getName(), $subject instanceof \App\Models\Major ? $subject : null);
$to = route('chat', ['answer' => $opener['key'] === 'checkin' ? 'checkin' : 'ku']);
@endphp
{{-- Masari in the corner of every page. It sits still, speaks first once per visit with a question
     that fits the page, and opens the chat page when tapped. Left out on the home and chat pages,
     where Masari is already in the middle of the page. --}}
@unless (request()->routeIs('home', 'chat'))
<div class="mascot-dock" x-data="assistant({ opener: @js($opener) })">
    <a x-cloak x-show="nudge" href="{{ $to }}" class="mb-4 max-w-[250px] rounded-[16px] rounded-ee-[4px] border border-line bg-surface px-3.5 py-2.5 text-start text-sm leading-5 font-medium shadow-md transition hover:border-iris" x-text="opener.text"></a>
    <a x-show="!nudge" href="{{ route('chat') }}" class="mb-4 rounded-full border border-line bg-surface px-3.5 py-2 text-sm font-semibold text-iris shadow-sm transition hover:border-iris active:scale-[.98]">{{ __('Chat') }}</a>
    <a href="{{ route('chat') }}" aria-label="{{ __('Open the chat') }}"><x-pet :size="64" /></a>
</div>
@endunless
