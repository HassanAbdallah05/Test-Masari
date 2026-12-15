<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Assistant\CompanionInterview;
use App\Services\Assistant\InterestDiscovery;
use App\Services\Assistant\InterestInterview;
use App\Services\Assistant\JourneyGuide;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The companion in the middle of the home page. A new visitor or a student without a profile
 * is interviewed; a student who has a profile is asked how things are going and offered what
 * they can do next.
 */
class CompanionController extends Controller
{
    /** What the companion opens with for this person. */
    public static function opening(Request $request, bool $resume = false): array
    {
        $user = $request->user();
        if (! $user || $user->isAdmin()) {
            // A visitor signs up first; the questions come after that.
            return ['role' => 'assistant', 'key' => null, 'type' => 'done', 'skip' => false,
                'text' => __('Hi, I am :name. Ready to find your path?', ['name' => self::name($user)]),
                'options' => [['label' => __('Get started'), 'url' => route('register')], ['label' => __('Log in'), 'url' => route('login')]]];
        }
        if ($user->onboarded_at !== null) {
            // On the home page Masari always opens with its four choices. On the chat page, questions
            // that were started in this visit and not stopped carry on where they were.
            if ($resume && ($state = self::discoveryOf($request)) && ($question = app(InterestDiscovery::class)->current($state))) {
                return $question;
            }

            return ($resume && self::profilerIsOpen($request) ? app(InterestInterview::class)->current($user->profilerAnswers()) : null)
                ?? app(JourneyGuide::class)->step($user);
        }

        return app(CompanionInterview::class)->current($request->session()->get('interview', []), $user);
    }

    /** The chat page: the conversation so far, and anything the student tapped or typed on the way in. */
    public function chat(Request $request)
    {
        // The home page ask bar and its suggestions start a new chat. Earlier ones stay under Previous chats.
        // The address is then cleaned, so reloading the page does not start yet another chat.
        if ($request->boolean('new')) {
            self::leaveChat($request);

            return redirect()->route('chat', $request->only(['q', 'answer', 'key', 'value', 'label']));
        }

        return view('chat', [
            'name' => self::name($request->user()),
            'opening' => self::opening($request, resume: true),
            'history' => $request->session()->get('assistant', []),
            'start' => array_filter($request->only(['q', 'answer', 'key', 'value', 'label'])) ?: null,
            'chats' => $request->user()->chats()->whereKeyNot($request->session()->get('chat_id', 0))->withMax('messages', 'sent_at')->limit(20)->get(),
        ]);
    }

    /** Opens an earlier conversation so the student can read it and carry on from it. */
    public function open(Request $request, Conversation $chat)
    {
        abort_unless($chat->user_id === $request->user()->id, 404);
        if ((int) $request->session()->get('chat_id') !== $chat->id) {
            self::leaveChat($request);
        }
        $request->session()->put(['assistant' => $chat->history((int) config('masari.assistant.history_limit', 40)), 'chat_id' => $chat->id]);

        return redirect()->route('chat');
    }

    /** Every saved conversation, newest first, each of which can be opened or deleted. */
    public function history(Request $request)
    {
        return view('chat-history', ['chats' => $request->user()->chats()->withCount('messages')->withMax('messages', 'sent_at')->get()]);
    }

    /** The student removes one of their earlier conversations. From the history page they go back there. */
    public function forget(Request $request, Conversation $chat)
    {
        abort_unless($chat->user_id === $request->user()->id, 404);
        if ((int) $request->session()->get('chat_id') === $chat->id) {
            self::leaveChat($request);
        }
        $request->session()->forget("rounds.{$chat->id}");
        $chat->delete();

        return $request->boolean('from_history')
            ? redirect()->route('chat.history')->with('status', __('Chat deleted.'))
            : redirect()->route('chat');
    }

    /** The student removes all of their conversations, with every message in them. */
    public function forgetAll(Request $request)
    {
        $request->user()->chats()->get()->each->delete();
        self::leaveChat($request);
        $request->session()->forget('rounds');

        return redirect()->route('chat.history')->with('status', __('All chats deleted.'));
    }

    /** The student reports a companion reply as incorrect. Only their own chats, and only a reply. */
    public function report(Request $request, ChatMessage $message)
    {
        abort_unless($message->conversation->user_id === $request->user()->id && $message->sender_role === 'agent', 404);
        if (! $message->reported_at) {
            $message->update(['reported_at' => now(), 'report_status' => 'pending']);
        }
        $request->session()->put('assistant', array_map(fn ($m) => ($m['id'] ?? null) === $message->id ? ['reported' => true] + $m : $m, $request->session()->get('assistant', [])));

        return response()->json(['reported' => true]);
    }

    /** One answer from the student: to an interview question, or to one of the guide's options. */
    public function answer(Request $request, CompanionInterview $interview, JourneyGuide $guide, InterestInterview $interest, InterestDiscovery $discovery)
    {
        $data = $request->validate(['key' => ['nullable', 'string', 'max:30'], 'value' => ['nullable'], 'answer' => ['nullable', 'string', 'max:30'], 'label' => ['nullable', 'string', 'max:200']]);
        $user = $request->user();
        $student = $user && ! $user->isAdmin();

        // Interest discovery: up to three short questions, then majors ranked from what the student said.
        // The round belongs to the chat it was started in, so it never carries over into another chat.
        if ($student && in_array($data['answer'] ?? null, ['discover_start', 'discover_again'], true)) {
            $state = $discovery->start();
            $reply = $this->remember($request, $data['label'] ?? null, $discovery->current($state));
            self::keepDiscovery($request, $state);

            return response()->json($reply);
        }
        if ($student && ($data['key'] ?? null) === 'discover') {
            $state = self::discoveryOf($request);
            if (! $state) {
                // The round ended elsewhere (a new chat, or another tab): say so and offer what Masari does.
                return response()->json($this->remember($request, $data['label'] ?? null,
                    ['text' => __('Those questions have ended. What can I help with?')] + $guide->step($user)));
            }
            $value = $data['value'] ?? null;
            if ($value !== 'skip' && (! is_string($value) || trim($value) === '')) {
                return response()->json(['message' => __('That answer does not fit the question. Try again.')], 422);
            }
            $state = $value === 'skip' ? ['skipped' => true] + $state : $discovery->accept($state, $value);
            $next = $value === 'skip' ? null : $discovery->current($state);
            $reply = $this->remember($request, $data['label'] ?? null, $next ?? $discovery->finish($user, $state));
            self::keepDiscovery($request, $next ? $state : null);

            return response()->json($reply);
        }

        // The optional 30-question interest profiler. Answers are saved one by one, so it can be left and picked up later.
        if ($student && in_array($data['answer'] ?? null, ['profiler_start', 'profiler_again'], true)) {
            if ($data['answer'] === 'profiler_again') {
                $user->answers()->delete();
            }
            $kept = $user->profilerAnswers();
            $reply = $this->remember($request, $data['label'] ?? null, $interest->current($kept) ?? $interest->finish($user, $kept));
            $request->session()->put('profiler', ['chat' => $request->session()->get('chat_id')]);

            return response()->json($reply);
        }
        if ($student && ($data['answer'] ?? null) === 'profiler_stop') {
            $request->session()->forget('profiler');

            return response()->json($this->remember($request, $data['label'] ?? null,
                ['text' => __('No problem. Your answers so far are kept, and you can continue whenever you like.')] + $guide->step($user)));
        }
        if ($student && ($item = $interest->item((string) ($data['key'] ?? '')))) {
            $level = $interest->read($data['value'] ?? null);
            if ($level === null) {
                return response()->json(['message' => __('I could not tell how much you would enjoy that. Tap one of the answers, or say it another way.')], 422);
            }
            $user->answers()->updateOrCreate(['item_id' => (string) $item], ['response_value' => $level]);
            $answers = $user->profilerAnswers();
            $next = $interest->current($answers);
            $reply = $this->remember($request, $data['label'] ?? null, $next ?? $interest->finish($user, $answers));
            $next ? $request->session()->put('profiler', ['chat' => $request->session()->get('chat_id')]) : $request->session()->forget('profiler');

            return response()->json($reply);
        }

        if (empty($data['key'])) {
            return response()->json($this->remember($request, $data['label'] ?? null, $guide->step($user, $data['answer'] ?? null)));
        }
        if (! $user || $user->isAdmin()) {
            return response()->json(self::opening($request));
        }

        $answers = $request->session()->get('interview', []);
        $value = $interview->accept($answers, $data['key'], $data['value'] ?? null);
        if ($value === null) {
            return response()->json(['message' => __('That answer does not fit the question. Try again.')], 422);
        }
        $answers[$data['key']] = $value;
        $request->session()->put('interview', $answers);

        $next = $interview->current($answers, $user);
        // The last answer builds the profile.
        if ($next['type'] === 'done') {
            $interview->save($user, $answers);
            $request->session()->forget('interview');
            // From here the student picks one of the four things Masari does.
            $next['options'] = $guide->functions();
        }

        return response()->json($this->remember($request, $data['label'] ?? null, $next));
    }

    /**
     * Keeps the exchange with the rest of the conversation, so the chat page shows it after a reload.
     *
     * @param  array<string,mixed>  $reply
     * @return array<string,mixed>
     */
    private function remember(Request $request, ?string $said, array $reply): array
    {
        $history = $request->session()->get('assistant', []);
        if (filled($said)) {
            $history[] = ['role' => 'user', 'text' => $said];
        }
        $history[] = $reply;
        $request->session()->put('assistant', array_slice($history, -(int) config('masari.assistant.history_limit', 40)));
        Conversation::keep($request);

        // The saved copy carries the message id, which the student needs to report a reply.
        return ['id' => last($request->session()->get('assistant'))['id'] ?? null] + $reply;
    }

    /**
     * Leaves the current chat for an empty one. Questions Masari was asking stay with the chat they
     * were asked in: they wait there and never turn up in another conversation. The empty
     * conversation stays in the session.
     */
    public static function leaveChat(Request $request): void
    {
        // A round in a chat that was never saved has nowhere to wait.
        $request->session()->forget(['chat_id', 'rounds.0', 'discovery']);
        if (($request->session()->get('profiler')['chat'] ?? 0) === null) {
            $request->session()->forget('profiler');
        }
        $request->session()->put('assistant', []);
    }

    /**
     * The interest-discovery round in progress in the current chat, or null.
     *
     * @return array<string,mixed>|null
     */
    private static function discoveryOf(Request $request): ?array
    {
        $state = $request->session()->get('rounds.'.(int) $request->session()->get('chat_id'));

        return is_array($state) ? $state : null;
    }

    /**
     * Keeps the round with the current chat, or ends it when there is nothing left to ask. A round
     * started before the chat was saved moves to the chat once it has an id. Only the latest few are kept.
     *
     * @param  array<string,mixed>|null  $state
     */
    private static function keepDiscovery(Request $request, ?array $state): void
    {
        $rounds = $request->session()->get('rounds', []);
        unset($rounds[0]);
        $chat = (int) $request->session()->get('chat_id');
        if ($state) {
            $rounds[$chat] = $state;
        } else {
            unset($rounds[$chat]);
        }
        $request->session()->put('rounds', array_slice($rounds, -8, null, true));
    }

    /** Whether the interest profiler is being answered in the current chat. */
    private static function profilerIsOpen(Request $request): bool
    {
        $open = $request->session()->get('profiler');

        return is_array($open) && array_key_exists('chat', $open) && $open['chat'] === $request->session()->get('chat_id');
    }

    /** Start the questions again. */
    public function restart(Request $request, CompanionInterview $interview)
    {
        $request->session()->forget('interview');

        return response()->json($interview->current([], $request->user()));
    }

    /** What this person calls the companion. It is Masari until a student gives it a name. */
    public static function name(?User $user): string
    {
        return $user?->companion_name ?: __('Masari');
    }

    /** The student picks which companion they see. */
    public function pet(Request $request)
    {
        $data = $request->validate(['pet' => ['required', Rule::in(array_keys(config('masari.companion.pets')))]]);
        $request->user()->update(['companion_pet' => $data['pet']]);

        return response()->json(['pet' => $data['pet']]);
    }

    /** The student names their companion; an empty name puts it back to Masari. */
    public function rename(Request $request)
    {
        $data = $request->validate(['name' => ['nullable', 'string', 'max:20']]);
        $request->user()->update(['companion_name' => trim((string) ($data['name'] ?? '')) ?: null]);

        return response()->json(['name' => self::name($request->user())]);
    }
}
