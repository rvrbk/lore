<?php

namespace Database\Factories;

use App\Models\ProspectProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<ProspectProfile>
 */
class ProspectProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'services' => ProspectProfile::DEFAULT_SERVICES,
            'ideal_client' => 'Small and mid-sized businesses and NGOs in East Africa that still run on paper or spreadsheets.',
            'exclusions' => 'Banks and government bodies.',
        ];
    }
}
