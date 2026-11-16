<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;

class College extends Model
{
    use Localized;

    protected $guarded = ['id'];

    public function majors()
    {
        return $this->hasMany(Major::class);
    }
}
