<?php

namespace Database\Factories;

use App\Models\Prospect;
use App\Models\ProspectMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<ProspectMessage>
 */
class ProspectMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'prospect_id' => Prospect::factory(),
            'direction' => 'sent',
            'channel' => 'email',
            'subject' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'occurred_at' => now(),
        ];
    }

    public function received(): static
    {
        return $this->state(['direction' => 'received']);
    }
}
