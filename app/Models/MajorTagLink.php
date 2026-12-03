<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One major linked to one activity tag for a catalogue version, with the courses that support the
 * link. It counts in the ranking only once an administrator has approved it and its tag is active.
 * The table has a composite key (major, tag, catalogue version), so rows are read and written
 * through queries, never through find() or save().
 */
class MajorTagLink extends Model
{
    protected $table = 'major_activity_tag';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'supporting_course_evidence' => 'array'];
    }

    public function major()
    {
        return $this->belongsTo(Major::class);
    }

    public function tag()
    {
        return $this->belongsTo(ActivityTag::class, 'tag_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    /**
     * The course that carries the link: a required course when there is one, otherwise the first.
     *
     * @return array<string,mixed>|null
     */
    public function supportingCourse(): ?array
    {
        $courses = collect($this->supporting_course_evidence);

        return $courses->firstWhere('category', 'required') ?? $courses->first();
    }
}
