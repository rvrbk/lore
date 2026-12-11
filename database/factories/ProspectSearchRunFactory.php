<?php

namespace Database\Factories;

use App\Models\ProspectSearchRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<ProspectSearchRun>
 */
class ProspectSearchRunFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'focus' => null,
            'status' => ProspectSearchRun::STATUS_DONE,
            'queries' => ['logistics companies Kampala'],
            'candidates' => [],
            'started_at' => now()->subMinutes(2),
            'finished_at' => now(),
        ];
    }
}
