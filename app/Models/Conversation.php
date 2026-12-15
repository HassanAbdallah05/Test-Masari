<?php

namespace App\Models;

use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** A saved chat thread between a student and the companion. Its messages are kept until the student deletes it. */
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function messages()
    {
        return $this->hasMany(ChatMessage::class)->orderBy('id');
    }

    /**
     * Saves the messages in the session that are not stored yet, and notes each one's id in the
     * session so it is saved once and can be reported. Nothing is saved for a visitor or an
     * administrator, or before the student has said anything.
     */
    public static function keep(Request $request): void
    {
        $user = $request->user();
        $history = $request->session()->get('assistant', []);
        $first = collect($history)->firstWhere('role', 'user');
        if (! $user || $user->isAdmin() || ! $first) {
            return;
        }

        $conversation = $user->chats()->find($request->session()->get('chat_id'))
            ?? $user->chats()->create(['title' => Str::limit($first['text'], 60)]);
        foreach ($history as $n => $message) {
            if (isset($message['id']) || ! filled($message['text'] ?? null)) {
                continue;
            }
            $history[$n]['id'] = $conversation->messages()->create([
                'sender_role' => $message['role'] === 'user' ? 'student' : 'agent', 'content' => $message['text'],
                // A question or a menu from Masari is marked, so it is not offered for reporting as an incorrect answer.
                'details' => array_filter(['links' => $message['links'] ?? [], 'question' => filled($message['key'] ?? null) || in_array($message['tag'] ?? null, ['guide', 'greet'], true)]) ?: null, 'sent_at' => now(),
            ])->id;
        }
        $request->session()->put(['assistant' => $history, 'chat_id' => $conversation->id]);
    }

    /**
     * The conversation as the chat page reads it.
     *
     * @return array<int,array<string,mixed>>
     */
    public function history(int $limit): array
    {
        // The relation already sorts oldest first, so that order is dropped before taking the latest ones.
        return $this->messages()->reorder()->latest('id')->limit($limit)->get()->reverse()->values()->map(fn (ChatMessage $m) => [
            'id' => $m->id, 'role' => $m->sender_role === 'student' ? 'user' : 'assistant', 'text' => $m->content,
            'links' => $m->details['links'] ?? [], 'source' => null, 'reported' => $m->reported_at !== null, 'question' => $m->details['question'] ?? false,
        ])->all();
    }
}
