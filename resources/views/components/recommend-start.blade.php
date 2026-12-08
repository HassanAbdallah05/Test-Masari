@props(['hasSaved' => false, 'again' => false])
{{-- Ways to get new recommendations. Saved interests are offered only when the student has some. --}}
<div {{ $attributes->class('flex flex-wrap items-center gap-2') }}>
    @if ($hasSaved)
        <form method="POST" action="{{ route('recommendations.saved') }}">@csrf<button class="btn btn-primary">{{ __('Use my saved interests') }}</button></form>
        <a href="{{ route('preferences') }}" class="btn btn-white">{{ __('Update my interests') }}</a>
        <a href="{{ route('chat', ['answer' => $again ? 'discover_again' : 'discover_start', 'label' => __('Find majors that match me')]) }}" class="btn btn-quiet">{{ __('Tell Masari in the chat') }}</a>
    @else
        <a href="{{ route('chat', ['answer' => $again ? 'discover_again' : 'discover_start', 'label' => __('Find majors that match me')]) }}" class="btn btn-primary"><x-icon name="compass" :size="18" />{{ $again ? __('Get new recommendations') : __('Tell Masari what you enjoy') }}</a>
        <a href="{{ route('preferences') }}" class="btn btn-white">{{ __('Add my interests myself') }}</a>
    @endif
</div>
