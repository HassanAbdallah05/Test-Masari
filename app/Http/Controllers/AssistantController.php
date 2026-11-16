<?php

namespace App\Http\Controllers;

use App\Services\Assistant\AssistantDriver;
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

        return response()->json($reply);
    }

    public function clear(Request $request)
    {
        $request->session()->forget('assistant');

        return response()->noContent();
    }
}
