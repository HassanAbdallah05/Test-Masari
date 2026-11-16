<?php

namespace App\Services;

/**
 * Scores the interest questionnaire: each answer is 0-4, summed per dimension.
 * Policy for unanswered items: a result is only scored when every item is answered.
 */
class RiasecScorer
{
    public const DIMS = ['R', 'I', 'A', 'S', 'E', 'C'];

    /** @param array<int|string,int|string> $answers item id => 0..4 */
    public function score(array $answers): array
    {
        $scores = array_fill_keys(self::DIMS, 0);
        foreach (config('masari.questionnaire.items') as $item) {
            $scores[$item['dim']] += (int) ($answers[$item['id']] ?? 0);
        }

        return $scores;
    }

    public function maxPerDimension(): int
    {
        $items = collect(config('masari.questionnaire.items'));

        return (int) ($items->where('dim', 'R')->count() * 4);
    }

    /** Dimension letters ordered strongest first. */
    public static function top(array $scores, int $n = 3): array
    {
        arsort($scores);

        return array_slice(array_keys($scores), 0, $n);
    }
}
