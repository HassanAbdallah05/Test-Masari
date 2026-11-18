<?php

namespace App\Models;

use Database\Factories\ChatFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** One conversation a student had with Masari, kept so they can open it again later. Shown to no one else. */
class Chat extends Model
{
    /** @use HasFactory<ChatFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['messages' => 'array'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Saves the conversation held in the session to the student's account. Nothing is saved for a
     * visitor or an administrator, or before the student has said anything.
     */
    public static function keep(Request $request): void
    {
        $user = $request->user();
        $messages = $request->session()->get('assistant', []);
        $first = collect($messages)->firstWhere('role', 'user');
        if (! $user || $user->isAdmin() || ! $first) {
            return;
        }

        $chat = $user->chats()->find($request->session()->get('chat_id')) ?? $user->chats()->make(['title' => Str::limit($first['text'], 60)]);
        $chat->fill(['messages' => $messages])->save();
        $request->session()->put('chat_id', $chat->id);
    }
}
