<?php

namespace App\Services;

use App\Models\Major;
use Illuminate\Support\Collection;

/**
 * Quick Discovery: a preliminary suggestion from a few answers, with no questionnaire and no grades.
 *
 * Demonstration ranking used until the AI API is connected. Following FR-06.2 it puts the student's
 * stated interests and favourite subjects first: majors are ordered by how many of those they are
 * tagged with. The preferences (chosen kinds of activity, and the field preferred in the follow-up)
 * and a career the student mentions only break ties between majors that match interests and subjects equally. No weights are applied,
 * the counts are never shown, and no RIASEC score, percentage or match level is produced.
 */
class QuickDiscovery
{
    public const MAX = 5;

    public const VERSION = 'demo-quick-v3';

    /** What the question flow needs to know about each major to choose its follow-up question. */
    public function catalogue(): Collection
    {
        return Major::with('mapping')->orderBy('name_en')->get()->map(fn (Major $m) => [
            'id' => $m->id, 'field' => $m->t('field'), 'field_key' => $m->field_en,
            'subjects' => $m->related_subjects ?? [], 'interests' => $m->related_interests ?? [],
            'activities' => $this->topAreas($m),
        ])->values();
    }

    /**
     * @param  array{interests?:array,subjects?:array,activities?:array,field?:?string,career?:?string}  $answers
     * @return array<int,array{major_id:int,rank:int,shared:array,reasons:array}>
     */
    public function suggest(array $answers): array
    {
        $interests = $answers['interests'] ?? [];
        $subjects = $answers['subjects'] ?? [];
        $activities = $answers['activities'] ?? [];
        $field = $answers['field'] ?? null;
        $career = $this->plain((string) ($answers['career'] ?? ''));

        $scored = Major::with(['mapping', 'careers'])->orderBy('name_en')->get()->map(function (Major $m) use ($interests, $subjects, $activities, $field, $career) {
            $reasons = [
                'interests' => array_values(array_intersect($interests, $m->related_interests ?? [])),
                'subjects' => array_values(array_intersect($subjects, $m->related_subjects ?? [])),
                'activities' => array_values(array_intersect($activities, $this->topAreas($m))),
                'field' => $field !== null && $field === $m->field_en,
                // A career the student named that this major leads to, by its catalogue id.
                'career' => $career === '' ? null : $m->careers->first(fn ($c) => $this->names($career, [$c->title_en, $c->title_ar]))?->id,
            ];
            $primary = count($reasons['interests']) + count($reasons['subjects']);
            $secondary = count($reasons['activities']) + ($reasons['field'] ? 1 : 0) + ($reasons['career'] ? 1 : 0);

            return ['major' => $m, 'primary' => $primary, 'secondary' => $secondary, 'reasons' => $reasons];
        })->filter(fn ($row) => $row['primary'] + $row['secondary'] > 0)
            ->sort(fn ($a, $b) => [$b['primary'], $b['secondary']] <=> [$a['primary'], $a['secondary']])
            ->take(self::MAX)->values();

        return $scored->map(fn ($row, $i) => [
            'major_id' => $row['major']->id, 'rank' => $i + 1, 'shared' => [], 'reasons' => $row['reasons'],
        ])->all();
    }

    /** The three strongest areas of an approved mapping; none when the mapping is not approved. */
    private function topAreas(Major $major): array
    {
        return $major->mapping?->status === 'approved' ? RiasecScorer::top($major->mapping->weights(), 3) : [];
    }

    /** Whether free text names one of the given career titles, or shares a whole word of four letters or more with it. */
    private function names(string $text, array $titles): bool
    {
        $words = array_filter(preg_split('/\s+/u', $text), fn ($w) => mb_strlen($w) >= 4);
        foreach ($titles as $title) {
            $title = $this->plain((string) $title);
            if ($title !== '' && (str_contains($text, $title) || array_intersect($words, preg_split('/\s+/u', $title)))) {
                return true;
            }
        }

        return false;
    }

    private function plain(string $text): string
    {
        return trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($text)));
    }
}
