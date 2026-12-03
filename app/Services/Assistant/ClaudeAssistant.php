<?php

namespace App\Services\Assistant;

use App\Models\User;
use Throwable;

/**
 * The assistant with Claude connected. Questions about majors, careers and admission are still
 * answered by CatalogAssistant from Masari's own data, so a number a student may act on never
 * comes from a language model. Everything else (school, studying, exams, choosing a direction)
 * goes to Claude, which is told to leave admission facts to Masari. If the call fails, the
 * student is told so in plain words instead of seeing an error.
 */
class ClaudeAssistant implements AssistantDriver
{
    private const TURNS = 12;   // earlier messages sent along for context

    public function __construct(private CatalogAssistant $catalog, private ClaudeChat $chat) {}

    public function isDemo(): bool
    {
        return false;
    }

    public function reply(string $message, ?User $user, array $history = []): array
    {
        $fromMasari = $this->catalog->reply($message, $user, $history);
        if ($fromMasari['tag'] !== 'unknown') {
            return $fromMasari;
        }

        try {
            $text = $this->chat->reply($this->system($user), $this->conversation($history, $message));
        } catch (Throwable $e) {
            report($e);

            return $this->say(__('I could not reach the study assistant just now. Try again in a moment, or ask me about a major.'), 'unknown');
        }

        return $this->say($text ?? __('I can\'t help with that one. I can talk about school, studying and Kuwait University majors.'), $text === null ? 'unknown' : 'ai');
    }

    /** @return array{role:string,text:string,links:array<int,mixed>,source:null,tag:string} */
    private function say(string $text, string $tag): array
    {
        return ['role' => 'assistant', 'text' => $text, 'links' => [], 'source' => null, 'tag' => $tag];
    }

    /** What Claude is told about its job and about this student. No name and no grades are sent. */
    private function system(?User $user): string
    {
        $profile = $user && ! $user->isAdmin() ? $user : null;
        $about = array_filter([
            $profile?->education_stage ? 'Stage: '.config('masari.stages.'.$profile->education_stage) : null,
            $profile?->actual_stream ? 'Stream: '.config('masari.streams.'.$profile->actual_stream) : null,
            $profile?->favorite_subjects ? 'Favourite subjects: '.implode(', ', $profile->favorite_subjects) : null,
            $profile?->interests ? 'Interests: '.implode(', ', $profile->interests) : null,
        ]);

        return <<<PROMPT
        You are the Masari companion. Masari is a website that helps students in Kuwait, at school or already at Kuwait University, explore KU majors, check their eligibility and find majors that fit their interests. You talk with one student in a small chat window on that site.

        Your part is the conversation about school and studying: study habits, preparing for exams, managing time, choosing subjects, staying motivated, what a field is like to study, and thinking through which direction suits them. Be a companion rather than a search box: answer what they asked, then ask one short question that helps you understand their situation better, so the conversation moves forward.

        Kuwait University admission facts are not yours to give. Requirements, minimum percentages, weights, aptitude test rules, deadlines, transfer rules and scholarship conditions change, and a student may make a real decision on a number you state. Masari holds the checked versions. When a student asks for one, say that Masari's eligibility check and each major's page have it, and offer to help with anything around it.

        Help students learn rather than doing graded work for them: explain, outline, quiz and give feedback, but do not write an assignment for them to hand in.

        You are not a counsellor. If a student sounds seriously distressed or unsafe, respond with care and encourage them to talk to a parent, a teacher or their school counsellor.

        Reply in the language the student writes in, Arabic or English. Keep replies to a few sentences. The chat shows plain text only, so write plain sentences with no Markdown, headings or bullet symbols.

        What Masari knows about this student:
        {$this->lines($about)}
        PROMPT;
    }

    /** @param array<int,string> $about */
    private function lines(array $about): string
    {
        return $about ? implode("\n", $about) : 'Nothing yet. They may be a visitor without an account.';
    }

    /**
     * The recent conversation in the shape the API expects, ending with the new message.
     *
     * @param  array<int,array{role?:string,text?:string}>  $history
     * @return array<int,array{role:string,content:string}>
     */
    private function conversation(array $history, string $message): array
    {
        $turns = collect($history)->take(-self::TURNS)
            ->filter(fn ($m) => filled($m['text'] ?? null))
            ->map(fn ($m) => ['role' => ($m['role'] ?? '') === 'user' ? 'user' : 'assistant', 'content' => $m['text']])
            ->skipWhile(fn ($m) => $m['role'] !== 'user')   // the API needs a student message first
            ->values()->all();

        return [...$turns, ['role' => 'user', 'content' => $message]];
    }
}
