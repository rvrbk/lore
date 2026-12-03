<?php

namespace Database\Factories;

use App\Models\TaxPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<TaxPeriod>
 */
class TaxPeriodFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'kind' => 'btw',
            'year' => 2026,
            'quarter' => 4,
            'due_on' => '2027-01-31',
        ];
    }
}
