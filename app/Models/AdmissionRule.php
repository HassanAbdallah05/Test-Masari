<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Model;

class AdmissionRule extends Model
{
    use Localized;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['weights' => 'array', 'min_school' => 'float', 'min_tests' => 'array', 'placement_tests' => 'array', 'verified_at' => 'date',
            'is_demo' => 'boolean', 'is_published' => 'boolean'];
    }

    public function major()
    {
        return $this->belongsTo(Major::class);
    }
}
