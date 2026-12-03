<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;

class Major extends Model
{
    use Localized;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_sample' => 'boolean', 'related_subjects' => 'array', 'related_interests' => 'array'];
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
