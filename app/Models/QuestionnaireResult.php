<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuestionnaireResult extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'scores' => 'array'];
    }
}
