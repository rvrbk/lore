<?php

namespace Database\Factories;

use App\Models\LinkedInConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<LinkedInConnection>
 */
class LinkedInConnectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'access_token' => fake()->sha256(),
            'expires_at' => now()->addDays(60),
            'needs_attention' => false,
        ];
    }
}
