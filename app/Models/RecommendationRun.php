<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One dated batch of major recommendations saved for a student. */
class RecommendationRun extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recommended_at' => 'datetime'];
    }

    public function majors()
    {
        return $this->hasMany(RecommendationRunMajor::class)->orderBy('rank');
    }

    /**
     * Saves ranked majors as a dated run, each with its rank, a reason and the evidence shown.
     * Returns the reasons in rank order, so the companion can say them.
     *
     * @param  array<int,array<string,mixed>>  $items  as returned by MajorTagRanker::rank()
     * @return array<int,string>
     */
    public static function record(User $user, array $items): array
    {
        $majors = Major::whereIn('id', array_column($items, 'major_id'))->get()->keyBy('id');
        $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';
        $run = $user->recommendations()->create(['recommended_at' => now()]);
        $reasons = [];
        foreach ($items as $item) {
            $e = $item['evidence'][0];
            $reasons[] = $reason = __(':rank. :major, because you mentioned :tag. Supported by the course :course (:category).', [
                'rank' => $item['rank'], 'major' => $majors[$item['major_id']]->t('name'), 'tag' => $e["tag_$locale"], 'course' => $e["course_$locale"], 'category' => __($e['category']),
            ]);
            $run->majors()->create(['major_id' => $item['major_id'], 'rank' => $item['rank'], 'reason' => $reason, 'evidence_snapshot' => array_diff_key($item, array_flip(['major_id', 'rank']))]);
        }

        return $reasons;
    }

    /**
     * The majors of the run in rank order, each with the evidence that was shown.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getItemsAttribute(): array
    {
        return $this->majors->map(fn (RecommendationRunMajor $m) => ['major_id' => $m->major_id, 'rank' => $m->rank, 'reason' => $m->reason] + $m->evidence_snapshot)->all();
    }

    /**
     * The interests the run was built from, read back from its evidence.
     *
     * @return array<int,array{tag_en:string,tag_ar:string,strength:string}>
     */
    public function interests(): array
    {
        return collect($this->items)->flatMap(fn ($item) => $item['evidence'] ?? [])->unique('tag_en')
            ->map(fn ($e) => ['tag_en' => $e['tag_en'], 'tag_ar' => $e['tag_ar'] ?? $e['tag_en'], 'strength' => $e['strength'] ?? 'possible'])->values()->all();
    }
}
