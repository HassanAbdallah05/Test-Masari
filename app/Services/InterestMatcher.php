<?php

namespace App\Services;

/**
 * Laravel's side of the Full RIASEC comparison (FR-06.3): the Pearson correlation between a
 * student's six scored RIASEC dimensions and a major's six administrator-approved weights.
 *
 * This adapts O*NET's occupational interest-profile correspondence to KU majors. It is Masari's
 * own adaptation, still to be evaluated, so the coefficient is used only to order majors: it is
 * never shown as a percentage, a likelihood or a High/Medium/Low level.
 *
 * A correlation is undefined when either profile is constant (all six values equal). In that case
 * this returns null, and the caller must leave the major out rather than invent a score.
 */
class InterestMatcher
{
    /**
     * @param  array<string,int|float>  $student  keyed R, I, A, S, E, C
     * @param  array<string,int|float>  $major  keyed R, I, A, S, E, C
     */
    public function correlation(array $student, array $major): ?float
    {
        $x = $y = [];
        foreach (RiasecScorer::DIMS as $dim) {
            if (! array_key_exists($dim, $student) || ! array_key_exists($dim, $major)) {
                return null;
            }
            $x[] = (float) $student[$dim];
            $y[] = (float) $major[$dim];
        }

        $n = count($x);
        $mx = array_sum($x) / $n;
        $my = array_sum($y) / $n;
        $num = $dx = $dy = 0.0;
        foreach ($x as $i => $value) {
            $a = $value - $mx;
            $b = $y[$i] - $my;
            $num += $a * $b;
            $dx += $a ** 2;
            $dy += $b ** 2;
        }

        return ($dx > 0 && $dy > 0) ? $num / sqrt($dx * $dy) : null;
    }

    /** True when the profile has no shape to correlate (every dimension equal). */
    public function isConstant(array $profile): bool
    {
        return count(array_unique(array_map('floatval', $profile))) <= 1;
    }

    /**
     * @param  array<int,array<string,int|float>>  $majors  major id => approved weights
     * @return array<int,float> major id => correlation, undefined ones left out
     */
    public function correlations(array $student, array $majors): array
    {
        $out = [];
        foreach ($majors as $id => $weights) {
            $r = $this->correlation($student, $weights);
            if ($r !== null) {
                $out[$id] = $r;
            }
        }

        return $out;
    }
}
