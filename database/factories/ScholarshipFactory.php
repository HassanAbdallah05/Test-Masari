<?php

namespace Database\Factories;

use App\Models\Scholarship;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Scholarship>
 */
class ScholarshipFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = ucfirst(fake()->unique()->words(3, true)).' scholarship';

        return [
            'title_en' => $title, 'title_ar' => $title,
            'provider_en' => fake()->company(), 'provider_ar' => fake()->company(),
            'summary_en' => fake()->sentence(), 'summary_ar' => fake()->sentence(),
            'eligibility_en' => [fake()->sentence()], 'eligibility_ar' => [fake()->sentence()],
            'stages' => ['graduate'], 'deadline' => today()->addMonths(2), 'url' => null, 'is_sample' => true,
        ];
    }

    /** Checked against the provider's official page by an admin. */
    public function verified(): static
    {
        return $this->state(['is_sample' => false, 'url' => 'https://example.com/scholarship']);
    }

    public function closed(): static
    {
        return $this->state(['deadline' => today()->subDay()]);
    }

    /**
     * @param  array<int,string>  $stages
     */
    public function forStages(array $stages): static
    {
        return $this->state(['stages' => $stages]);
    }
}
