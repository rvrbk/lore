<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Support\PdfStyle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * A draft: issue it through the Invoicing service, so it gets booked.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'client_id' => fn (array $invoice) => Client::factory()->create([
                'user_id' => $invoice['user_id'], 'street' => 'Teststraat 1', 'postal_code' => '1234 AB', 'city' => 'Utrecht', 'country' => 'NL',
            ])->id,
            'brand' => PdfStyle::VerbeekUg,
            'date' => today(),
            'supplied_on' => today(),
            'due_on' => today()->addDays(14),
            'treatment' => 'sale_nl_21',
            'category' => '8000',
            'lines' => [['description' => 'Consulting', 'quantity' => 200, 'unit_price' => 5000]],
        ];
    }
}
