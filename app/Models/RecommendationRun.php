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
