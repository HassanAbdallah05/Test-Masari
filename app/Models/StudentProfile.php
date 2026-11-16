<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentProfile extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['favorite_subjects' => 'array', 'interests' => 'array', 'onboarded_at' => 'datetime'];
    }

    public function currentMajor()
    {
        return $this->belongsTo(Major::class, 'current_major_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
