<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Saved chats become a Conversation with one Chat_Message row per message, as in the proposal.
     * A message row is what a student reports when an Agent reply is wrong.
     */
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('sender_role', 20);                 // student | agent
            $table->text('content');
            $table->json('details')->nullable();               // links shown under a reply, kept so a reopened chat reads the same
            $table->timestamp('sent_at');
            $table->timestamp('reported_at')->nullable();
            $table->string('report_status', 20)->nullable();   // pending | reviewed
        });

        foreach (DB::table('chats')->orderBy('id')->get() as $chat) {
            $id = DB::table('conversations')->insertGetId(['user_id' => $chat->user_id, 'title' => $chat->title, 'created_at' => $chat->created_at]);
            foreach (json_decode($chat->messages ?? '[]', true) ?: [] as $message) {
                if (! filled($message['text'] ?? null)) {
                    continue;
                }
                DB::table('chat_messages')->insert([
                    'conversation_id' => $id, 'sender_role' => ($message['role'] ?? '') === 'user' ? 'student' : 'agent', 'content' => $message['text'],
                    'details' => empty($message['links']) ? null : json_encode(['links' => $message['links']]), 'sent_at' => $chat->updated_at ?? now(),
                ]);
            }
        }

        Schema::drop('chats');
    }

    public function down(): void
    {
        Schema::create('chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->json('messages');
            $table->timestamps();
        });
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('conversations');
    }
};
