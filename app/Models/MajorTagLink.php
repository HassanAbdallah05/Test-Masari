<?php

namespace App\Models;

use Database\Factories\MajorTagLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** One major linked to one activity tag through a supporting course, pending until an administrator approves it. */
class MajorTagLink extends Model
{
    /** @use HasFactory<MajorTagLinkFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'is_sample' => 'boolean'];
    }

    public function major()
    {
        return $this->belongsTo(Major::class);
    }

    public function tag()
    {
        return $this->belongsTo(ActivityTag::class, 'activity_tag_id');
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
