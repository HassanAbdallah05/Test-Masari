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
        return $this->hasMany(Course::class);
    }

    public function skills()
    {
        return $this->hasMany(Skill::class);
    }

    public function careers()
    {
        return $this->belongsToMany(Career::class);
    }

    /** The published admission rule students are checked against. */
    public function rule()
    {
        return $this->hasOne(AdmissionRule::class)->where('is_published', true)->latestOfMany();
    }

    public function mapping()
    {
        return $this->hasOne(RiasecMapping::class);
    }
}
