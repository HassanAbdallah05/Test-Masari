<?php

namespace Database\Factories;

use App\Models\ActivityTag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityTag>
 */
class ActivityTagFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $word = fake()->unique()->word();

        return ['tag_name' => $word, 'name_ar' => $word, 'keywords' => [$word], 'status' => 'active', 'added_reason' => 'Test tag.', 'is_sample' => true];
    }

    public function pending(): static
    {
        return $this->state(['status' => 'pending']);
    }
}
