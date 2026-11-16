<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcademicRecord extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['school_percentage' => 'float', 'apt_english' => 'float', 'apt_math' => 'float', 'apt_chemistry' => 'float', 'apt_arabic' => 'float'];
    }
}
