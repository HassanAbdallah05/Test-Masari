<?php

namespace App\Services\Assistant;

use App\Models\User;

/**
 * Whatever answers a chat message. The planned driver sends the message, a limited slice of
 * history and retrieved context to an external AI API, and lets the model request the
 * functions in AssistantTools. Laravel runs those functions and enforces permissions.
 */
interface AssistantDriver
{
    /**
     * @param  array<int,array{role:string,text:string}>  $history
     * @return array{text:string,links:array<int,array{label:string,url:string}>,source:?array{label:string,url:string},tag:string}
     */
    public function reply(string $message, ?User $user, array $history = []): array;

    public function isDemo(): bool;
}
