<?php

namespace Database\Factories;

use App\Models\PageText;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PageText>
 */
class PageTextFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'page' => 'accueil',
            'key' => fake()->unique()->lexify('texte_????'),
            'value' => fake()->sentence(),
            'value_en' => fake()->sentence(),
            'value_pl' => fake()->sentence(),
            'value_it' => fake()->sentence(),
            'value_de' => fake()->sentence(),
        ];
    }
}
