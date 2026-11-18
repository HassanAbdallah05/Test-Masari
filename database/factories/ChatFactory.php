<?php

namespace Database\Factories;

use App\Models\Chat;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Chat>
 */
class ChatFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $question = fake()->sentence();

        return [
            'user_id' => User::factory(),
            'title' => $question,
            'messages' => [['role' => 'user', 'text' => $question], ['role' => 'assistant', 'text' => fake()->sentence()]],
        ];
    }
}
