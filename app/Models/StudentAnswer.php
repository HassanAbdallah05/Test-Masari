<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A student's answer to one question of the optional interest questionnaire. */
class StudentAnswer extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];
}
