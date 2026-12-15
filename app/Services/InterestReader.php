<?php

namespace App\Services;

use App\Models\ActivityTag;
use App\Services\Assistant\ClaudeChat;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Reads what a student wrote and finds the activity tags it points to. With Claude connected,
 * Claude proposes the tags (proposal section 3.2: the Student Agent proposes interest tags);
 * otherwise, or if the call fails, each tag's keyword list is used, in English and Arabic.
 * Either way only active tags can be returned, so a tag an administrator has not activated
 * never reaches the ranking. How strong an interest is, and the ranking, stay with Laravel.
 */
class InterestReader
{
    /** Wording that means the student wants to avoid what they mention. */
    private const AVOID = ['dont like', 'do not like', 'dont enjoy', 'do not enjoy', 'dislike', 'hate', 'not interested', 'avoid', 'boring', 'لا أحب', 'لا احب', 'ما أحب', 'ما احب', 'أكره', 'اكره', 'لا أريد', 'ممل'];

    /** Wording that means a topic only comes up for school work, which leaves it Unscored. */
    private const PASSING = ['assignment', 'homework', 'for my project', 'for a project', 'for class', 'for my teacher', 'واجب', 'تكليف', 'بحث مدرسي', 'مشروع مدرسي'];

    /** A greeting or a shrug instead of an answer. */
    private const NOTHING = ['hi', 'hello', 'hey', 'ok', 'okay', 'thanks', 'idk', 'i dont know', 'dont know', 'not sure', 'no idea', 'nothing', 'anything', 'مرحبا', 'هلا', 'اهلا', 'أهلا', 'السلام عليكم', 'شكرا', 'لا اعرف', 'لا أعرف', 'ما ادري', 'ما أدري', 'لا شيء'];

    /**
     * What the text points to: tag id => name, a broad topic that needs narrowing, whether the
     * wording is negative, whether the topic only came up for school work, a short name for an
     * enjoyed activity no tag covers, and whether the text answers the question at all.
     *
     * @param  bool  $ai  false for fixed option labels, which the keyword lists already cover
     * @return array{tags:array<int,string>,broad:?string,avoid:bool,passing:bool,new:?string,answer:bool}
     */
    public function read(string $text, bool $ai = true): array
    {
        $clean = $this->clean($text);
        $active = $this->active();
        $read = ($ai && config('masari.ai.live') ? $this->proposed($text, $active) : null) ?? [
            'tags' => $active->filter(fn (ActivityTag $tag) => $this->mentions($clean, $tag->keywords ?? []))->mapWithKeys(fn (ActivityTag $tag) => [$tag->id => $tag->t('name')])->all(),
            'avoid' => $this->mentions($clean, self::AVOID),
            'passing' => $this->mentions($clean, self::PASSING),
            'new' => null,
            'answer' => true,
        ];

        $broad = null;
        if (! $read['tags']) {
            foreach (config('masari.discovery.broad', []) as $topic => $words) {
                if ($this->mentions($clean, $words)) {
                    $broad = __($topic);
                    break;
                }
            }
        }

        // A greeting, a shrug or a message with no words in it tells Masari nothing, whoever read it.
        if (! $read['tags'] && ! $broad && (! preg_match('/\p{L}{2}/u', $clean) || (str_word_count(trim($clean)) <= 4 && $this->mentions($clean, self::NOTHING) && mb_strlen(trim($clean)) <= 20))) {
            $read['answer'] = false;
        }

        return $read + ['broad' => $broad];
    }

    /**
     * Claude's reading of the answer, checked against the active tags, or null when it cannot be used.
     *
     * @param  Collection<int,ActivityTag>  $active
     * @return array{tags:array<int,string>,avoid:bool,passing:bool,new:?string,answer:bool}|null
     */
    private function proposed(string $text, Collection $active): ?array
    {
        $list = $active->map(fn (ActivityTag $tag) => $tag->id.': '.$tag->tag_name.' ('.implode(', ', array_slice($tag->keywords ?? [], 0, 8)).')')->join("\n");
        $system = <<<PROMPT
        You read one answer a student gave when Masari asked what they enjoy, and match it to Masari's interest tags.

        Tags (id: name (examples)):
        {$list}

        Reply with JSON only, no other text:
        {"answer": true, "tags": [ids], "avoid": false, "passing": false, "new": ""}

        - answer: false when the message does not say anything about what the student likes, dislikes or wants to learn: a greeting, a question of their own, "I don't know", or something unrelated. Then leave the other fields empty.

        - tags: ids of the listed tags the answer is about. Use only ids from the list. An empty list when none fits.
        - avoid: true when the student says they dislike or want to avoid these things.
        - passing: true when the topic only comes up in passing or for an assignment or homework, not as something they enjoy.
        - new: when the student enjoys an activity that no listed tag covers, a short English name for it of one to three words; otherwise "".
        PROMPT;

        try {
            $reply = app(ClaudeChat::class)->reply($system, [['role' => 'user', 'content' => mb_substr($text, 0, 300)]]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
        if (! $reply || ! preg_match('/\{.*\}/s', $reply, $json) || ! is_array($data = json_decode($json[0], true))) {
            return null;
        }
        $ids = array_map('intval', (array) ($data['tags'] ?? []));
        $new = trim((string) ($data['new'] ?? ''));

        return [
            'tags' => $active->whereIn('id', $ids)->mapWithKeys(fn (ActivityTag $tag) => [$tag->id => $tag->t('name')])->all(),
            'avoid' => (bool) ($data['avoid'] ?? false),
            'passing' => (bool) ($data['passing'] ?? false),
            'new' => $new === '' ? null : mb_substr($new, 0, 60),
            'answer' => (bool) ($data['answer'] ?? true),
        ];
    }

    /** @return Collection<int,ActivityTag> */
    private function active(): Collection
    {
        return ActivityTag::where('status', 'active')->orderBy('id')->get();
    }

    private function clean(string $text): string
    {
        return ' '.preg_replace('/\s+/u', ' ', str_replace(['’', "'"], '', mb_strtolower(trim($text)))).' ';
    }

    /** @param array<int,string> $words */
    private function mentions(string $text, array $words): bool
    {
        foreach ($words as $word) {
            if (preg_match('/(?<![\p{L}\p{M}])'.preg_quote(mb_strtolower($word), '/').'(?![\p{L}\p{M}])/u', $text)) {
                return true;
            }
        }

        return false;
    }
}
