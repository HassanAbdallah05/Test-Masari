<?php

namespace App\Services\Ranking;

/**
 * The "AI Recommendations" function for a Full RIASEC assessment. Laravel has already computed
 * the Pearson correlations; this orders the majors, taking those results together with the
 * supplementary context. The planned implementation calls an external pretrained AI API;
 * the current one is a transparent demonstration ranker. Its answer is verified by Laravel.
 */
interface MajorRanker
{
    /**
     * @param  array<int,float>  $correlations  major id => Pearson correlation computed by Laravel
     * @param  array<string,mixed>  $context  favourite subjects, interests, preferences, optional academic details
     * @return array<int,int> ordered major ids, best first
     */
    public function rank(array $correlations, array $context = []): array;

    public function version(): string;

    public function isDemo(): bool;
}
