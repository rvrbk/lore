<?php

namespace Database\Factories;

use App\Models\TaxDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * @extends Factory<TaxDocument>
 */
class TaxDocumentFactory extends Factory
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
            'path' => 'bookkeeping/taxes/1/'.Str::random(40).'.pdf',
            'original_name' => 'aangifte.pdf',
            'sha256' => hash('sha256', Str::random(20)),
        ];
    }
}
