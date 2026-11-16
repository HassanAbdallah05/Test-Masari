<?php

namespace App\Services;

use App\Models\Major;
use App\Models\Recommendation;
use App\Models\User;
use App\Services\Ranking\MajorRanker;
use RuntimeException;

class RecommendationService
{
    public const MAX = 5;

    public function __construct(private InterestMatcher $matcher, private MajorRanker $ranker, private AdmissionEvaluator $evaluator) {}

    /** What still blocks a Full RIASEC run, as translated sentences. Empty when ready. */
    public function blockers(User $user): array
    {
        $assessment = $user->questionnaireResults()->first();
        if (! $assessment) {
            return [__('Complete the interest questionnaire.')];
        }
        if ($this->matcher->isConstant($assessment->scores)) {
            return [__('Your six interest scores are all equal, so there is no pattern to compare with majors. Retake the questionnaire, or use Quick Discovery.')];
        }
        if ($this->candidates()->isEmpty()) {
            return [__('No major has an approved interest mapping yet.')];
        }

        return [];
    }

    /**
     * Majors that may be ranked. Every major with an administrator-approved interest mapping is a
     * candidate (journey 13). Once a student has completed an eligibility check and meets the
     * checked requirements of at least one of them, the list narrows to those majors (journey 14).
     * A current KU student's own major stays in it.
     */
    public function candidates(?User $user = null)
    {
        $all = Major::with(['college', 'mapping', 'rule'])->whereHas('mapping', fn ($q) => $q->where('status', 'approved'))->get()->keyBy('id');
        $eligible = $user ? $this->eligibleIds($user, $all) : null;

        return $eligible === null ? $all : $all->only($eligible);
    }

    /** Whether this student's recommendations are drawn from eligible majors only. */
    public function usesEligibility(User $user): bool
    {
        return $this->eligibleIds($user, $this->candidates()) !== null;
    }

    /** Ids of the candidates whose checked requirements are met; null when no completed check applies. */
    private function eligibleIds(User $user, $majors): ?array
    {
        if (! AdmissionEvaluator::canSitAptitude($user->profile->stage) || ! $user->admissionResults()->exists()) {
            return null;
        }
        $in = $this->evaluator->inputsFor($user);
        $ids = $majors->filter(fn (Major $m) => $this->evaluator->evaluate($in, $m)['status'] === AdmissionEvaluator::MEETS)->keys()->all();

        return $ids ?: null;
    }

    /** Runs a Full RIASEC recommendation when nothing blocks it. Never throws: a failed run changes nothing. */
    public function refresh(User $user): ?Recommendation
    {
        if ($this->blockers($user)) {
            return null;
        }
        try {
            return $this->generate($user);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    public function generate(User $user): Recommendation
    {
        $assessment = $user->questionnaireResults()->first();
        $candidates = $this->candidates($user);
        if (! $assessment || $candidates->isEmpty() || $this->matcher->isConstant($assessment->scores)) {
            throw new RuntimeException('Recommendation prerequisites are not met.');
        }
        $eligibleOnly = $this->usesEligibility($user);

        // The same inputs give the saved ranking back (journey 18). A new one is produced only when
        // the interest scores, the eligible set or an approved major profile has changed.
        $signature = json_decode(json_encode([
            'scores' => $assessment->scores,
            'profiles' => $candidates->map(fn (Major $m) => $m->mapping->version)->sortKeys()->all(),
            'eligible_only' => $eligibleOnly,
            'ranker' => $this->ranker->version(),
        ]), true);
        $latest = $user->recommendations()->first();
        if ($latest && $latest->basis === 'full' && $latest->inputs == $signature) {
            return $latest;
        }

        // 1. Laravel computes the interest-profile correspondence. Undefined correlations are dropped.
        $weights = $candidates->map(fn (Major $m) => $m->mapping->weights())->all();
        $correlations = $this->matcher->correlations($assessment->scores, $weights);
        if (! $correlations) {
            throw new RuntimeException('No defined correlation for any approved major.');
        }

        // 2. The AI Recommendations function orders them, with optional supplementary context.
        $ranked = $this->ranker->rank($correlations, [
            'favorite_subjects' => $user->profile->favorite_subjects,
            'interests' => $user->profile->interests,
            'preferences' => $user->profile->career_preferences,
        ]);

        // 3. Laravel verifies the answer before anything is saved or shown.
        $ids = $this->verify($ranked, array_keys($correlations));
        $studentTop = RiasecScorer::top($assessment->scores);

        $items = [];
        foreach ($ids as $i => $id) {
            $shared = array_values(array_intersect($studentTop, RiasecScorer::top($weights[$id])));
            $items[] = [
                'major_id' => $id,
                'rank' => $i + 1,
                'shared' => $shared,
                // Questionnaire activities the student rated highly in the shared areas: the "why" behind the suggestion.
                'activities' => $this->likedActivities($assessment->answers, $shared ?: array_slice(RiasecScorer::top($weights[$id]), 0, 1)),
                'mapping_version' => $candidates[$id]->mapping->version,
                // Kept for traceability only. Never displayed as a score.
                'correlation' => round($correlations[$id], 4),
            ];
        }

        return $user->recommendations()->create([
            'items' => $items,
            'inputs' => $signature,
            'ranker' => $this->ranker->version(),
            'basis' => 'full',
            'rule_cycle' => $eligibleOnly ? config('masari.admission.cycle') : null,
            'assessment_version' => $assessment->version,
            'is_demo' => $this->ranker->isDemo(),
        ]);
    }

    /**
     * Up to two questionnaire items in the given areas that the student said they would like.
     *
     * @param  array<int|string,int|string>  $answers
     * @param  array<int,string>  $areas
     * @return array<int,int>
     */
    private function likedActivities(array $answers, array $areas): array
    {
        return collect(config('masari.questionnaire.items'))
            ->filter(fn ($item) => in_array($item['dim'], $areas, true) && (int) ($answers[$item['id']] ?? 0) >= 3)
            ->sortByDesc(fn ($item) => (int) $answers[$item['id']])
            ->take(2)->pluck('id')->values()->all();
    }

    /**
     * Backend verification of the ranker's answer: ids must be integers that exist in the
     * eligible candidate set, without duplicates, and at most five are kept.
     *
     * @param  array<mixed>  $ranked
     * @param  array<int>  $candidateIds
     * @return array<int>
     */
    public function verify(array $ranked, array $candidateIds): array
    {
        $clean = [];
        foreach ($ranked as $id) {
            if (! is_int($id) && ! ctype_digit((string) $id)) {
                throw new RuntimeException('Ranker returned a malformed major id.');
            }
            $id = (int) $id;
            if (! in_array($id, $candidateIds, true)) {
                throw new RuntimeException('Ranker returned a major outside the candidate set.');
            }
            if (! in_array($id, $clean, true)) {
                $clean[] = $id;
            }
        }

        return array_slice($clean, 0, self::MAX);
    }
}
