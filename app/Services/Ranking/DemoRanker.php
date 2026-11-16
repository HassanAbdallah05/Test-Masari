<?php

namespace App\Services\Ranking;

/**
 * Demonstration ranker used until the AI API is connected. It orders majors by the Pearson
 * correlation Laravel computed and ignores the supplementary context, because how much weight
 * favourite subjects, strengths and preferences should carry is still an open decision.
 * No randomness, no match levels.
 */
class DemoRanker implements MajorRanker
{
    public function rank(array $correlations, array $context = []): array
    {
        arsort($correlations);

        return array_keys($correlations);
    }

    public function version(): string
    {
        return 'demo-pearson-v2';
    }

    public function isDemo(): bool
    {
        return true;
    }
}
