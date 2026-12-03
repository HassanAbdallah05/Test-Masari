<?php

namespace App\Models;

use Database\Factories\StudentProfileItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing Masari knows about what a student likes or wants: an interest, a favourite subject,
 * a preference or a goal. The student enters it, or the companion infers it while profiling is
 * on; an inferred item stays provisional (not confirmed) until the student confirms it.
 */
class StudentProfileItem extends Model
{
    /** @use HasFactory<StudentProfileItemFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_confirmed' => 'boolean'];
    }

    public function tag()
    {
        return $this->belongsTo(ActivityTag::class, 'tag_id');
    }

    /** What to show for the item: the option picked, or the student's own words. */
    public function label(): string
    {
        return $this->option_code ? __($this->option_code) : (string) $this->custom_text;
    }
}
