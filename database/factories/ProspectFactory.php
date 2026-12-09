<?php

namespace Database\Factories;

use App\Models\Prospect;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<Prospect>
 */
class ProspectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'name' => fake()->unique()->company(),
            'website' => 'https://'.fake()->unique()->domainName(),
            'country' => 'UG',
            'industry' => 'Logistics',
            'summary' => fake()->sentence(),
            'fit_score' => fake()->numberBetween(40, 95),
            'fit_reasons' => [fake()->sentence(4)],
            'solution' => 'records-software',
            'source' => 'search',
        ];
    }

    public function status(string $status): static
    {
        return $this->state(['status' => $status]);
    }
}
