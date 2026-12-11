<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'workspace_id' => fn (array $attributes) => User::find($attributes['user_id'])->workspace_id,
            'name' => fake()->unique()->company(),
            'rate' => 8500,
        ];
    }
}
