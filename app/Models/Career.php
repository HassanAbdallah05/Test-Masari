<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;

class Career extends Model
{
    use Localized;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['responsibilities_en' => 'array', 'responsibilities_ar' => 'array', 'skills_en' => 'array', 'skills_ar' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function majors()
    {
        return $this->belongsToMany(Major::class, 'major_career');
    }
}
