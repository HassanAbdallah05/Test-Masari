<?php

namespace Database\Factories;

use App\Models\ActivityTag;
use App\Models\MajorTagLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MajorTagLink>
 */
class MajorTagLinkFactory extends Factory
{
    /**
     * A link needs a major and one of its courses; pass major_id and course_id when creating.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['activity_tag_id' => ActivityTag::factory(), 'course_category' => 'required', 'source' => 'Test source.', 'status' => 'approved', 'is_sample' => true];
    }

    public function elective(): static
    {
        return $this->state(['course_category' => 'elective']);
    }

    public function pending(): static
    {
        return $this->state(['status' => 'pending']);
    }
}
