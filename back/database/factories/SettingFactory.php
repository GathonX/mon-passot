<?php

namespace Database\Factories;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'phone' => fake()->e164PhoneNumber(),
            'email' => fake()->safeEmail(),
            'facebook_url' => 'https://www.facebook.com/'.fake()->userName(),
            'instagram_url' => 'https://www.instagram.com/'.fake()->userName().'/',
        ];
    }
}
