<?php

namespace Database\Factories;

use App\Models\TeamMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TeamMember>
 */
class TeamMemberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'role' => fake()->jobTitle(),
            'photo_path' => TeamMember::DIRECTORY.'/'.fake()->uuid().'.jpg',
            'original_photo' => null,
            'facebook_url' => null,
            'linkedin_url' => null,
            'email' => null,
            'reveal_delay' => null,
            'position' => fake()->numberBetween(100, 200),
        ];
    }
}
