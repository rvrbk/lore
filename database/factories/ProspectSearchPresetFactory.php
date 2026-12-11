<?php

namespace Database\Factories;

use App\Models\ProspectSearchPreset;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<ProspectSearchPreset>
 */
class ProspectSearchPresetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'name' => fake()->unique()->words(2, true),
            'focus' => fake()->sentence(),
            'generated' => false,
        ];
    }
}
