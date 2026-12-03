<?php

namespace App\Services;

use App\Models\MajorTagLink;
use Illuminate\Support\Facades\DB;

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

        $links = MajorTagLink::with('tag')->where('review_status', 'approved')
            ->whereHas('tag', fn ($q) => $q->where('status', 'active'))
            ->when($excludeMajorId, fn ($q) => $q->where('major_id', '!=', $excludeMajorId))
            ->orderBy('major_id')->orderBy('tag_id')->get();

        $majors = [];
        foreach ($links->groupBy('major_id') as $majorId => $ofMajor) {
            $row = ['major_id' => (int) $majorId, 'strong_required' => 0, 'possible_required' => 0, 'elective' => 0, 'avoided_required' => 0, 'evidence' => []];
            // One tag, one point. The newest catalogue version of a link is used, and its required course wins over an elective one.
            foreach ($ofMajor->sortByDesc('catalog_version')->unique('tag_id')->sortBy('tag_id') as $link) {
                $course = $link->supportingCourse();
                if (! $course) {
                    continue;
                }
                $required = $course['category'] === 'required';
                if (in_array((int) $link->tag_id, $avoided, true)) {
                    $row['avoided_required'] += $required ? 1 : 0;

                    continue;
                }
                if (! isset($liked[$link->tag_id])) {
                    continue;
                }
                $strength = $liked[$link->tag_id]['strength'];
                $row[$required ? $strength.'_required' : 'elective']++;
                $row['evidence'][] = $this->evidence($link->tag->tag_name, $link->tag->name_ar, $course['name_en'], $course['name_ar'] ?? null, $course['category'],
                    $strength, $course['source'] ?? '', (bool) ($course['is_sample'] ?? true), $liked[$link->tag_id]['said'] ?? []);
            }
            $majors[$majorId] = $row;
        }

        // An interest with no approved tag is looked up in the course titles instead.
        foreach ($phrases as $phrase) {
            foreach ($this->coursesNamed($phrase, $excludeMajorId) as $found) {
                $majors[$found->major_id] ??= ['major_id' => (int) $found->major_id, 'strong_required' => 0, 'possible_required' => 0, 'elective' => 0, 'avoided_required' => 0, 'evidence' => []];
                $majors[$found->major_id]['elective']++;
                $majors[$found->major_id]['evidence'][] = $this->evidence($phrase, $phrase, $found->name_en, $found->name_ar, 'course search', 'possible', __('Found in the course title.'), true, [$phrase]);
            }
        }

        $ranked = array_values(array_filter($majors, fn ($m) => $m['strong_required'] + $m['possible_required'] + $m['elective'] > 0));
        usort($ranked, fn ($a, $b) => [$b['strong_required'], $b['possible_required'], $b['elective'], $a['avoided_required'], $a['major_id']]
            <=> [$a['strong_required'], $a['possible_required'], $a['elective'], $b['avoided_required'], $b['major_id']]);

        return array_map(fn ($m, $i) => ['rank' => $i + 1] + $m, array_slice($ranked, 0, self::MAX), array_keys(array_slice($ranked, 0, self::MAX)));
    }

    /** @return array<string,mixed> */
    private function evidence(string $tagEn, ?string $tagAr, string $courseEn, ?string $courseAr, string $category, string $strength, string $source, bool $sample, array $said): array
    {
        return ['tag_en' => $tagEn, 'tag_ar' => $tagAr ?: $tagEn, 'course_en' => $courseEn, 'course_ar' => $courseAr ?: $courseEn,
            'category' => $category, 'strength' => $strength, 'source' => $source, 'is_sample' => $sample, 'said' => array_slice($said, 0, 2)];
    }

    /** Courses, with the major whose study plan holds them, whose title contains one of the longer words of the phrase. */
    private function coursesNamed(string $phrase, ?int $excludeMajorId)
    {
        $words = array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($phrase)) ?: [], fn ($w) => mb_strlen($w) >= 5);
        if (! $words) {
            return collect();
        }

        return DB::table('courses')->join('major_course', 'major_course.course_id', '=', 'courses.id')
            ->where(function ($q) use ($words) {
                foreach ($words as $word) {
                    $q->orWhere('courses.name_en', 'like', "%{$word}%")->orWhere('courses.name_ar', 'like', "%{$word}%");
                }
            })->when($excludeMajorId, fn ($q) => $q->where('major_course.major_id', '!=', $excludeMajorId))
            ->orderBy('courses.id')->limit(6)->get(['courses.name_en', 'courses.name_ar', 'major_course.major_id']);
    }
}
