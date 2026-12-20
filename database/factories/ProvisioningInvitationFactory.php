<?php

namespace Database\Factories;

use App\Models\ProvisioningInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProvisioningInvitation>
 */
class ProvisioningInvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => fn (array $attributes) => User::find($attributes['user_id'])?->workspace_id ?? User::factory()->create()->workspace_id,
            'user_id' => User::factory(),
            'kind' => ProvisioningInvitation::KIND_FLOWLINE_ADMIN,
            'email' => fake()->safeEmail(),
            'target_name' => fake()->company(),
            'expires_at' => now()->addDays(7),
        ];
    }
}
