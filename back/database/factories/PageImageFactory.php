<?php

namespace Database\Factories;

use App\Models\PageImage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PageImage>
 */
class PageImageFactory extends Factory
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
            'key' => fake()->unique()->lexify('image_????'),
            'path' => PageImage::DIRECTORY.'/'.fake()->uuid().'.jpg',
            'alt' => fake()->words(3, true),
        ];
    }
}
