<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Database\Factories\ActivityTagFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A topic, skill or activity a student can be interested in. Only active tags are used in ranking. */
class ActivityTag extends Model
{
    /** @use HasFactory<ActivityTagFactory> */
    use HasFactory, Localized;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['keywords' => 'array', 'is_sample' => 'boolean'];
    }

    public function links()
    {
        return $this->hasMany(MajorTagLink::class, 'tag_id');
    }

    /** The label is stored once, in English, as tag_name; this lets the bilingual helper read it. */
    public function getNameEnAttribute(): string
    {
        return (string) $this->tag_name;
    }
}
