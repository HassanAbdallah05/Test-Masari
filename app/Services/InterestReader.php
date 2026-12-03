<?php

namespace App\Services;

use App\Models\ActivityTag;
use Illuminate\Support\Collection;

/**
 * Reads what a student wrote and finds the activity tags it points to. While no AI service is
 * connected this is done with each tag's keyword list, in English and Arabic. Only active tags
 * are matched, so a tag an administrator has not activated can never reach the ranking.
 */
class InterestReader
{
    /** Wording that means the student wants to avoid what they mention. */
    private const AVOID = ['dont like', 'do not like', 'dont enjoy', 'do not enjoy', 'dislike', 'hate', 'not interested', 'avoid', 'boring', 'لا أحب', 'لا احب', 'ما أحب', 'ما احب', 'أكره', 'اكره', 'لا أريد', 'ممل'];

    /**
     * @return array{tags:array<int,string>,broad:?string,avoid:bool} tag id => name, a broad topic that needs narrowing, and whether the wording is negative
     */
    public function read(string $text): array
    {
        $clean = $this->clean($text);
        $tags = [];
        foreach ($this->active() as $tag) {
            if ($this->mentions($clean, $tag->keywords ?? [])) {
                $tags[$tag->id] = $tag->t('name');
            }
        }

        $broad = null;
        if (! $tags) {
            foreach (config('masari.discovery.broad', []) as $topic => $words) {
                if ($this->mentions($clean, $words)) {
                    $broad = __($topic);
                    break;
                }
            }
        }

        return ['tags' => $tags, 'broad' => $broad, 'avoid' => $this->mentions($clean, self::AVOID)];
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
