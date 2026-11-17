<?php

namespace App\Services\Assistant;

use Anthropic\Client;

/**
 * The one place Masari talks to the Claude API. It sends a system prompt and a short run of
 * conversation, and returns the text of the reply. The API key stays on the server.
 */
class ClaudeChat
{
    public function __construct(private Client $client) {}

    /**
     * @param  array<int,array{role:string,content:string}>  $messages
     * @return ?string the reply, or null when the model declined or said nothing
     */
    public function reply(string $system, array $messages): ?string
    {
        $message = $this->client->beta->messages->create(
            model: config('masari.ai.model'),
            maxTokens: 16000,
            system: $system,
            messages: $messages,
            // Short conversational replies: thinking stays on, kept light so the student is not left waiting.
            outputConfig: ['effort' => 'low'],
            // If a safety classifier declines a harmless question, the API retries it on a fallback model.
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );

        if ($message->stopReason === 'refusal') {
            return null;
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return trim($text) ?: null;
    }
}
