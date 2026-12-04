<?php

namespace Database\Factories;

use App\Models\Deck;
use App\Support\PdfStyle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Deck>
 */
class DeckFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'style' => PdfStyle::VerbeekUg,
        ];
    }
}
