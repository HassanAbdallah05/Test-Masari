<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\Assistant\AssistantDriver;
use App\Services\Assistant\JourneyGuide;
use Illuminate\Http\Request;
use Throwable;

class AssistantController extends Controller
{
    private const KEEP = 40;   // messages kept in the session for this conversation

    public function message(Request $request, AssistantDriver $assistant)
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:500']]);

        // Answer in the language the student wrote in, without changing their interface language.
        app()->setLocale(preg_match('/\p{Arabic}/u', $data['message']) ? 'ar' : 'en');

        $history = $request->session()->get('assistant', []);
        try {
            $reply = $assistant->reply($data['message'], $request->user(), $history);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => __('The assistant is unavailable right now. Try again.')], 503);
        }

        $history[] = ['role' => 'user', 'text' => $data['message']];
        $history[] = $reply;
        $request->session()->put('assistant', array_slice($history, -(int) config('masari.assistant.history_limit', self::KEEP)));
        Conversation::keep($request);

        // The saved copy carries the message id, which the student needs to report a reply.
        return response()->json(last($request->session()->get('assistant')) ?: $reply);
    }

    /** The next step of the guided journey, or the reply to one of its questions. */
    public function guide(Request $request, JourneyGuide $guide)
    {
        $data = $request->validate(['answer' => ['nullable', 'string', 'max:30'], 'label' => ['nullable', 'string', 'max:80']]);
        $reply = $guide->step($request->user(), $data['answer'] ?? null);

        $history = $request->session()->get('assistant', []);
        if (! empty($data['label'])) {
            $history[] = ['role' => 'user', 'text' => $data['label']];
        }
        $history[] = $reply;
        $request->session()->put('assistant', array_slice($history, -(int) config('masari.assistant.history_limit', self::KEEP)));
        Conversation::keep($request);

        // The saved copy carries the message id, which the student needs to report a reply.
        return response()->json(last($request->session()->get('assistant')) ?: $reply);
    }

    /** Starts a new chat. The empty conversation stays in the session so the chat page does not reopen the last one. */
    public function clear(Request $request)
    {
        CompanionController::leaveChat($request);

        return $request->expectsJson() ? response()->noContent() : redirect()->route('chat');
    }
}
