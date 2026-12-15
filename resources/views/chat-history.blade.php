@extends('layouts.app')
@section('title', __('Chat history'))

@section('content')
<div class="wrap wrap-read pb-16">
    <x-page-head :title="__('Chat history')" :lead="__('Your conversations with Masari are kept until you delete them. Deleting a chat removes all of its messages.')" :back="route('chat')" :backLabel="__('Back to chat')">
        @if ($chats->isNotEmpty())
            <x-slot:actions>
                <x-delete-all-button :action="route('chat.forget-all')" :question="trans_choice('{1} Delete your :count chat? This cannot be undone.|[2,*] Delete all :count chats? This cannot be undone.', $chats->count(), ['count' => $chats->count()])" />
            </x-slot:actions>
        @endif
    </x-page-head>

    @if ($chats->isEmpty())
        <x-empty icon="help" :title="__('No chats yet')" class="mt-2">
            <a href="{{ route('chat') }}" class="btn btn-primary mt-4">{{ __('Start a chat') }}</a>
        </x-empty>
    @else
        <ul class="rows">
            @foreach ($chats as $chat)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3.5 sm:px-5">
                    <a href="{{ route('chat.open', $chat) }}" class="min-w-0 grow basis-56 hover:text-iris">
                        <span class="block truncate font-semibold" dir="auto">{{ $chat->title }}</span>
                        <span class="block text-sm text-muted">{{ \Illuminate\Support\Carbon::parse($chat->messages_max_sent_at ?? $chat->created_at)->translatedFormat('j M Y, H:i') }} · {{ trans_choice('{1} :count message|[2,*] :count messages', $chat->messages_count, ['count' => $chat->messages_count]) }}</span>
                    </a>
                    <x-delete-button :action="route('chat.forget', $chat)" :name="'“'.\Illuminate\Support\Str::limit($chat->title, 40).'”'" :fields="['from_history' => 1]" />
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
