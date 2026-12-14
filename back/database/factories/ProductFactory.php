<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->words(2, true);
        $text = fake()->sentence();

        return [
            'image_path' => Product::DIRECTORY.'/'.fake()->uuid().'.jpg',
            'original_image' => null,
            'alt' => $title,
            'title' => ['fr' => $title, 'en' => "{$title} (en)", 'pl' => "{$title} (pl)", 'it' => "{$title} (it)", 'de' => "{$title} (de)"],
            'text' => ['fr' => $text, 'en' => "{$text} (en)", 'pl' => "{$text} (pl)", 'it' => "{$text} (it)", 'de' => "{$text} (de)"],
            'position' => fake()->numberBetween(100, 200),
        ];
    }
}
