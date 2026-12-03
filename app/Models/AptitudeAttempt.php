<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One aptitude test attempt a student recorded. A student can keep several for the same test. */
class AptitudeAttempt extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['score' => 'float', 'test_date' => 'date'];
    }
}
