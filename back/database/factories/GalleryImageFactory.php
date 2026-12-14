<?php

namespace Database\Factories;

use App\Models\GalleryImage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GalleryImage>
 */
class GalleryImageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'image_path' => GalleryImage::DIRECTORY.'/'.fake()->uuid().'.jpg',
            'original_image' => null,
            'alt' => fake()->words(2, true),
            'position' => fake()->numberBetween(100, 200),
        ];
    }
}
