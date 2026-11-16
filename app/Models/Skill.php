<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;

class Skill extends Model
{
    use Localized;

    protected $guarded = ['id'];

    public $timestamps = false;
}
