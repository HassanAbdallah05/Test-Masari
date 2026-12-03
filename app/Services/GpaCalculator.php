<?php

namespace App\Services;

/**
 * The GPA calculator for current KU students. Each course's credit hours are multiplied by the
 * points of its letter grade; the sum is divided by the total credit hours. The scale and the
 * formula are the ones in Kuwait University's Credit System Bylaw (see config masari.gpa).
 *
 * This works on what the student types in. It is not a transcript: rules that depend on the
 * student's record, such as repeated courses, are not applied.
 */
class GpaCalculator
{
    /** @return array<string,float> letter grade => points */
    public static function scale(): array
    {
        return config('masari.gpa.scale');
    }

    /**
     * @param  array<int,array{grade:string,credits:float|int|string}>  $courses
     * @return array{courses:int,credits:float,points:float,semester:float|null,cumulative:float|null,total_credits:float|null}
     */
    public function calculate(array $courses, ?float $previousGpa = null, ?float $previousCredits = null): array
    {
        $scale = self::scale();
        $credits = 0.0;
        $points = 0.0;
        $counted = 0;
        foreach ($courses as $course) {
            $hours = (float) ($course['credits'] ?? 0);
            if (! isset($scale[$course['grade'] ?? '']) || $hours <= 0) {
                continue;
            }
            $credits += $hours;
            $points += $hours * $scale[$course['grade']];
            $counted++;
        }

        $out = ['courses' => $counted, 'credits' => $credits, 'points' => round($points, 2),
            'semester' => $credits > 0 ? round($points / $credits, 2) : null, 'cumulative' => null, 'total_credits' => null];

        // The updated cumulative GPA needs both earlier values; one without the other says nothing.
        if ($credits > 0 && $previousGpa !== null && $previousCredits !== null && $previousCredits > 0) {
            $out['total_credits'] = $previousCredits + $credits;
            $out['cumulative'] = round(($previousGpa * $previousCredits + $points) / $out['total_credits'], 2);
        }

        return $out;
    }
}
