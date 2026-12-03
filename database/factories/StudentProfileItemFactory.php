<?php

namespace Database\Factories;

use App\Models\StudentProfileItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentProfileItem>
 */
class StudentProfileItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'category' => 'interest', 'custom_text' => fake()->word(), 'is_confirmed' => true];
    }

    /** An interest the companion inferred, still waiting for the student to confirm it. */
    public function provisional(): static
    {
        return $this->state(['is_confirmed' => false, 'interest_strength' => 'possible', 'interest_stance' => 'like']);
    }
}
