<?php

namespace Database\Factories;

use App\Models\Deck;
use App\Models\DeckSlide;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeckSlide>
 */
class DeckSlideFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deck_id' => Deck::factory(),
            'position' => 1,
            'layout' => 'text',
        ];
    }
}
