<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Database\Factories\ScholarshipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Scholarship extends Model
{
    /** @use HasFactory<ScholarshipFactory> */
    use HasFactory, Localized;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['eligibility_en' => 'array', 'eligibility_ar' => 'array', 'stages' => 'array', 'deadline' => 'date', 'is_sample' => 'boolean'];
    }

    /** Whether the application deadline has passed. A scholarship with no deadline is never closed. */
    public function isClosed(): bool
    {
        return $this->deadline !== null && $this->deadline->isBefore(today());
    }

    /** Whether a student at this stage can apply. No listed stages means it is open to every stage. */
    public function isOpenTo(?string $stage): bool
    {
        return empty($this->stages) || in_array($stage, $this->stages, true);
    }
}
