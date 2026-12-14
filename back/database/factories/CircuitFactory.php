<?php

namespace Database\Factories;

use App\Models\Circuit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Circuit>
 */
class CircuitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'icon' => 'fas fa-route',
            'title' => $this->translations(fake()->words(3, true)),
            'subtitle' => $this->translations(fake()->sentence()),
            'description' => $this->translations(fake()->paragraph()),
            'points' => [
                ['icon' => 'fas fa-ruler-combined', 'text' => $this->translations('Distance : '.fake()->numberBetween(1, 9).' km')],
                ['icon' => 'fas fa-clock', 'text' => $this->translations('Durée : '.fake()->numberBetween(1, 4).' h')],
            ],
            'slides' => [
                ['image_path' => Circuit::DIRECTORY.'/'.fake()->uuid().'.jpg', 'original_image' => null, 'caption' => $this->translations(fake()->words(2, true))],
                ['image_path' => Circuit::DIRECTORY.'/'.fake()->uuid().'.jpg', 'original_image' => null, 'caption' => $this->translations(fake()->words(2, true))],
            ],
            'position' => fake()->numberBetween(100, 200),
        ];
    }

    /**
     * Le même texte, suffixé par la langue : ['fr' => 'Texte (fr)', 'en' => 'Texte (en)', ...].
     *
     * @return array<string, string>
     */
    private function translations(string $text): array
    {
        return collect(['fr', 'en', 'pl', 'it', 'de'])->mapWithKeys(fn (string $lang): array => [$lang => "{$text} ({$lang})"])->all();
    }
}
