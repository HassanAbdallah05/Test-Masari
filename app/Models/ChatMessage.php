<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One message in a conversation, from the student or from the companion. A companion reply can be reported as incorrect. */
class ChatMessage extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'sent_at' => 'datetime', 'reported_at' => 'datetime'];
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    /** The student message this reply answered: the only context an administrator sees with a report. */
    public function question(): ?self
    {
        return self::where('conversation_id', $this->conversation_id)->where('sender_role', 'student')->where('id', '<', $this->id)->latest('id')->first();
    }
}
