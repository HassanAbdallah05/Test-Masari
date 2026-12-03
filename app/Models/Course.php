<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    use Localized;

    protected $guarded = ['id'];

    public $timestamps = false;

    /** A course can sit in more than one major's study plan. */
    public function majors()
    {
        return $this->belongsToMany(Major::class, 'major_course')->withPivot('plan_version', 'course_category', 'source_reference');
    }
}
