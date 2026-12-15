<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Major extends Model
{
    use Localized;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_sample' => 'boolean', 'is_discontinued' => 'boolean', 'related_subjects' => 'array', 'related_interests' => 'array'];
    }

    /** Majors an admin has approved for students to see. */
    public function scopeApproved(Builder $query): void
    {
        $query->where('review_status', 'approved');
    }

    /** Approved majors that Kuwait University still offers: the ones listed, checked and recommended. */
    public function scopeOffered(Builder $query): void
    {
        $query->approved()->where('is_discontinued', false);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function college()
    {
        return $this->belongsTo(College::class);
    }

    public function courses()
    {
        return $this->belongsToMany(Course::class, 'major_course')->withPivot('plan_version', 'course_category', 'source_reference')->orderBy('courses.id');
    }

    public function skills()
    {
        return $this->hasMany(Skill::class);
    }

    public function careers()
    {
        return $this->belongsToMany(Career::class, 'major_career');
    }

    /** The published admission rule students are checked against. */
    public function rule()
    {
        return $this->hasOneThrough(KuRule::class, KuRuleMajor::class, 'major_id', 'id', 'id', 'rule_id')
            ->where('ku_rules.rule_type', 'admission')->where('ku_rules.status', 'approved');
    }

    public function mapping()
    {
        return $this->hasOne(RiasecMapping::class);
    }
}
