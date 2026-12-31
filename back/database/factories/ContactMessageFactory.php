<?php

namespace Database\Factories;

use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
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
            'email' => fake()->safeEmail(),
            'subject' => fake()->sentence(4),
            'message' => fake()->paragraph(),
            'lang' => fake()->randomElement(ContactMessage::LANGUAGES),
        ];
    }

    /** Un message déjà lu dans la messagerie de l'admin. */
    public function read(): static
    {
        return $this->state(fn (): array => ['read_at' => now()]);
    }

    /** Un message rangé dans « Indésirables ». */
    public function spam(string $reason = 'no_page'): static
    {
        return $this->state(fn (): array => ['spam_reason' => $reason]);
    }
}
