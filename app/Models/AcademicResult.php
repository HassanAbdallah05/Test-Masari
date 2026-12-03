<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The overall percentage a student entered for one school grade level. */
class AcademicResult extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['percentage' => 'float'];
    }
}
