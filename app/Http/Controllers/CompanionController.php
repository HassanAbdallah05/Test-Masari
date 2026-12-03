<?php

namespace App\Http\Controllers;

use App\Models\Chat;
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
    public static function opening(Request $request): array
    {
        $user = $request->user();
        if (! $user || $user->isAdmin()) {
            // A visitor signs up first; the questions come after that.
            return ['role' => 'assistant', 'key' => null, 'type' => 'done', 'skip' => false,
                'text' => __('Hi, I am :name. Ready to find your path?', ['name' => self::name($user)]),
                'options' => [['label' => __('Get started'), 'url' => route('register')], ['label' => __('Log in'), 'url' => route('login')]]];
        }
        if ($user->profile->onboarded_at !== null) {
            // Interest discovery in progress carries on with its next question.
            if (is_array($state = $request->session()->get('discovery')) && ($question = app(InterestDiscovery::class)->current($state))) {
                return $question;
            }
            // An interest interview that was started and not stopped carries on where it was.
            $interest = $request->session()->get('interest');

            return (is_array($interest) && ! $request->session()->get('interest_paused') ? app(InterestInterview::class)->current($interest) : null)
                ?? app(JourneyGuide::class)->step($user);
        }

        return app(CompanionInterview::class)->current($request->session()->get('interview', []), $user);
    }

    /** The chat page: the conversation so far, and anything the student tapped or typed on the way in. */
    public function chat(Request $request)
    {
        return view('chat', [
            'name' => self::name($request->user()),
            'opening' => self::opening($request),
            'history' => $request->session()->get('assistant', []),
            'start' => array_filter($request->only(['q', 'answer', 'key', 'value', 'label'])) ?: null,
            'chats' => $request->user()->chats()->whereKeyNot($request->session()->get('chat_id', 0))->limit(20)->get(['id', 'title', 'updated_at']),
        ]);
    }

    /** Opens an earlier conversation so the student can read it and carry on from it. */
    public function open(Request $request, Chat $chat)
    {
        abort_unless($chat->user_id === $request->user()->id, 404);
        $request->session()->put(['assistant' => $chat->messages, 'chat_id' => $chat->id]);

        return redirect()->route('chat');
    }

    /** The student removes one of their earlier conversations. */
    public function forget(Request $request, Chat $chat)
    {
        abort_unless($chat->user_id === $request->user()->id, 404);
        if ((int) $request->session()->get('chat_id') === $chat->id) {
            $request->session()->forget(['assistant', 'chat_id']);
        }
        $chat->delete();

        return redirect()->route('chat');
    }

    /** One answer from the student: to an interview question, or to one of the guide's options. */
    public function answer(Request $request, CompanionInterview $interview, JourneyGuide $guide, InterestInterview $interest, InterestDiscovery $discovery)
    {
        $data = $request->validate(['key' => ['nullable', 'string', 'max:30'], 'value' => ['nullable'], 'answer' => ['nullable', 'string', 'max:30'], 'label' => ['nullable', 'string', 'max:200']]);
        $user = $request->user();
        $student = $user && ! $user->isAdmin();

        // Interest discovery: up to five short questions, then majors ranked from what the student said.
        if ($student && in_array($data['answer'] ?? null, ['discover_start', 'discover_again'], true)) {
            $state = $discovery->start();
            $next = $discovery->current($state);
            $request->session()->put('discovery', $state);

            return response()->json($this->remember($request, $data['label'] ?? null, $next));
        }
        if ($student && ($data['key'] ?? null) === 'discover' && is_array($state = $request->session()->get('discovery'))) {
            $value = $data['value'] ?? null;
            if ($value !== 'skip' && (! is_string($value) || trim($value) === '')) {
                return response()->json(['message' => __('That answer does not fit the question. Try again.')], 422);
            }
            $state = $value === 'skip' ? ['skipped' => true] + $state : $discovery->accept($state, $value);
            $next = $value === 'skip' ? null : $discovery->current($state);
            $request->session()->put('discovery', $state);
            if (! $next) {
                $next = $discovery->finish($user, $state);
                $request->session()->forget('discovery');
            }

            return response()->json($this->remember($request, $data['label'] ?? null, $next));
        }

        // The optional 30-question interest profiler: starting it, starting it again, stopping, and each of its 30 answers.
        if ($student && in_array($data['answer'] ?? null, ['profiler_start', 'profiler_again'], true)) {
            $kept = $data['answer'] === 'profiler_start' ? (array) $request->session()->get('interest', []) : [];
            $request->session()->put('interest', $kept);
            $request->session()->forget('interest_paused');

            return response()->json($this->remember($request, $data['label'] ?? null, $interest->current($kept) ?? $interest->finish($user, $kept)));
        }
        if ($student && ($data['answer'] ?? null) === 'profiler_stop') {
            $request->session()->put('interest_paused', true);

            return response()->json($this->remember($request, $data['label'] ?? null,
                ['text' => __('No problem. Your answers so far are kept, and you can continue whenever you like.')] + $guide->step($user)));
        }
        if ($student && ($item = $interest->item((string) ($data['key'] ?? '')))) {
            $level = $interest->read($data['value'] ?? null);
            if ($level === null) {
                return response()->json(['message' => __('I could not tell how much you would enjoy that. Tap one of the answers, or say it another way.')], 422);
            }
            $answers = (array) $request->session()->get('interest', []);
            $answers[$item] = $level;
            $request->session()->put('interest', $answers);
            $next = $interest->current($answers);
            if (! $next) {
                $next = $interest->finish($user, $answers);
                $request->session()->forget(['interest', 'interest_paused']);
            }

            return response()->json($this->remember($request, $data['label'] ?? null, $next));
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
        Chat::keep($request);

        return $reply;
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
