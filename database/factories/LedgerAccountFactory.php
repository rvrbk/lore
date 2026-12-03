<?php

namespace Database\Factories;

use App\Models\LedgerAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<LedgerAccount>
 */
class LedgerAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'code' => (string) fake()->unique()->numberBetween(5000, 7999),
            'name' => fake()->words(2, true),
            'type' => 'expense',
        ];
    }
}
