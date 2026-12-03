<?php

namespace App\Services;

use App\Models\Course;
use App\Models\MajorTagLink;

/**
 * Ranks majors from a student's interests with fixed rules; no AI is involved.
 *
 * A major earns one point for each of its approved tags that matches a Strong or Possible
 * interest. The point goes to one of three categories: Strong required, Possible required, or
 * Elective. Each tag counts once per major, and a required course is preferred over an elective
 * one. Majors are ordered by the three categories in turn, then by fewer required courses in
 * areas the student wants to avoid, then by id. Grades and eligibility play no part.
 */
class MajorTagRanker
{
    public const MAX = 5;

    public const VERSION = 'tag-rules-v1';

    /**
     * @param  array<int,array{strength:string,stance:string,said?:array<int,string>}>  $interests  tag id => what is known
     * @param  array<int,string>  $phrases  interests the student named that no tag covers
     * @return array<int,array<string,mixed>> ranked majors, at most five, each with its evidence
     */
    public function rank(array $interests, array $phrases = [], ?int $excludeMajorId = null): array
    {
        $liked = array_filter($interests, fn ($i) => ($i['stance'] ?? 'like') === 'like' && in_array($i['strength'] ?? null, ['strong', 'possible'], true));
        $avoided = array_keys(array_filter($interests, fn ($i) => ($i['stance'] ?? 'like') === 'avoid'));

        $links = MajorTagLink::with(['tag', 'course'])->where('status', 'approved')
            ->whereHas('tag', fn ($q) => $q->where('status', 'active'))
            ->when($excludeMajorId, fn ($q) => $q->where('major_id', '!=', $excludeMajorId))
            ->orderBy('id')->get();

        $majors = [];
        foreach ($links->groupBy('major_id') as $majorId => $ofMajor) {
            $row = ['major_id' => (int) $majorId, 'strong_required' => 0, 'possible_required' => 0, 'elective' => 0, 'avoided_required' => 0, 'evidence' => []];
            foreach ($ofMajor->groupBy('activity_tag_id') as $tagId => $ofTag) {
                // One tag, one point: the required course wins over an elective one.
                $link = $ofTag->firstWhere('course_category', 'required') ?? $ofTag->first();
                if (in_array((int) $tagId, $avoided, true)) {
                    $row['avoided_required'] += $link->course_category === 'required' ? 1 : 0;

                    continue;
                }
                if (! isset($liked[$tagId])) {
                    continue;
                }
                $strength = $liked[$tagId]['strength'];
                $row[$link->course_category === 'elective' ? 'elective' : $strength.'_required']++;
                $row['evidence'][] = $this->evidence($link->tag->name_en, $link->tag->name_ar, $link->course, $link->course_category, $strength, $link->source, $link->is_sample, $liked[$tagId]['said'] ?? []);
            }
            $majors[$majorId] = $row;
        }

        // An interest with no approved tag is looked up in the course titles instead.
        foreach ($phrases as $phrase) {
            foreach ($this->coursesNamed($phrase, $excludeMajorId) as $course) {
                $majors[$course->major_id] ??= ['major_id' => $course->major_id, 'strong_required' => 0, 'possible_required' => 0, 'elective' => 0, 'avoided_required' => 0, 'evidence' => []];
                $majors[$course->major_id]['elective']++;
                $majors[$course->major_id]['evidence'][] = $this->evidence($phrase, $phrase, $course, 'course search', 'possible', __('Found in the course title.'), true, [$phrase]);
            }
        }

        $ranked = array_values(array_filter($majors, fn ($m) => $m['strong_required'] + $m['possible_required'] + $m['elective'] > 0));
        usort($ranked, fn ($a, $b) => [$b['strong_required'], $b['possible_required'], $b['elective'], $a['avoided_required'], $a['major_id']]
            <=> [$a['strong_required'], $a['possible_required'], $a['elective'], $b['avoided_required'], $b['major_id']]);

        return array_map(fn ($m, $i) => ['rank' => $i + 1] + $m, array_slice($ranked, 0, self::MAX), array_keys(array_slice($ranked, 0, self::MAX)));
    }

    /** @return array<string,mixed> */
    private function evidence(string $tagEn, ?string $tagAr, Course $course, string $category, string $strength, string $source, bool $sample, array $said): array
    {
        return ['tag_en' => $tagEn, 'tag_ar' => $tagAr ?: $tagEn, 'course_en' => $course->name_en, 'course_ar' => $course->name_ar ?: $course->name_en,
            'category' => $category, 'strength' => $strength, 'source' => $source, 'is_sample' => $sample, 'said' => array_slice($said, 0, 2)];
    }

    /** Courses whose title contains one of the longer words of the phrase. */
    private function coursesNamed(string $phrase, ?int $excludeMajorId)
    {
        $words = array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($phrase)) ?: [], fn ($w) => mb_strlen($w) >= 5);
        if (! $words) {
            return collect();
        }

        return Course::where(function ($q) use ($words) {
            foreach ($words as $word) {
                $q->orWhere('name_en', 'like', "%{$word}%")->orWhere('name_ar', 'like', "%{$word}%");
            }
        })->when($excludeMajorId, fn ($q) => $q->where('major_id', '!=', $excludeMajorId))->orderBy('id')->limit(6)->get();
    }
}
