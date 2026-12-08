<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\HoursInput;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\BtwTreatment;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\EntryForm;
use App\Services\Bookkeeping\Money;
use App\Services\Hours\Duration;
use App\Services\Hours\HoursLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Bill hours')]
#[Description('Book the unbilled hours of a client up to a date as income and mark them billed. This does not make or send an invoice; for that, use create-invoice-tool with hours_until instead. Show the user the hours and amount (get-hours-summary-tool, list-hours-tool) and confirm amount, date and BTW treatment first.')]
#[IsDestructive]
class BillHoursTool extends Tool
{
    use AdminOnly, HoursInput;

    public function handle(Request $request, HoursLog $hours, EntryForm $form): Response
    {
        $data = $request->validate([
            'client' => ['required'], 'until' => ['required', 'string'], 'date' => ['required', 'string'], 'treatment' => ['required', 'string'],
            'category' => ['required', 'string'], 'paid' => ['required', 'string'], 'amount' => ['nullable', 'string'], 'description' => ['nullable', 'string'],
            'invoice_number' => ['nullable', 'string'], 'supply' => ['nullable', 'string'], 'foreign_rate' => ['nullable', 'string'], 'request_key' => ['nullable', 'string', 'max:64'],
        ]);
        $user = $request->user();
        ChartOfAccounts::ensureFor($user);
        $client = $this->client($data['client']);
        $entries = $hours->unbilled($client, $data['until']);

        $input = array_filter([
            'date' => $data['date'],
            'description' => $data['description'] ?? 'Hours up to '.$data['until'].', '.Duration::format((int) $entries->sum('minutes')),
            'counterparty' => $client->name,
            'country' => $client->country ?? 'NL',
            'vat_number' => $client->vat_number,
            'amount' => $data['amount'] ?? Money::format($hours->amount($entries)),
        ] + Arr::only($data, ['treatment', 'category', 'paid', 'invoice_number', 'supply', 'foreign_rate', 'request_key']), fn ($value) => $value !== null);

        $entry = $hours->bill($user, $hours->fingerprint($entries), $client, $data['until'], $data['request_key'] ?? null, fn () => $form->book($user, 'income', $input));

        return Response::json(Presenter::entry($entry));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'client' => $schema->string()->description('Client name or id.')->required(),
            'until' => $schema->string()->description('Bill unbilled hours up to and including this date, YYYY-MM-DD.')->required(),
            'date' => $schema->string()->description('Date of the income entry, YYYY-MM-DD.')->required(),
            'treatment' => $schema->string()->enum(array_column(BtwTreatment::sales(), 'value'))->required(),
            'category' => $schema->string()->description('Income account code from list-accounts-tool.')->required(),
            'paid' => $schema->string()->enum(['bank', 'private', 'unpaid'])->required(),
            'amount' => $schema->string()->description('Euros excluding BTW; the hours times their rates when left out.'),
            'description' => $schema->string(),
            'invoice_number' => $schema->string(),
            'supply' => $schema->string()->enum(array_keys(Bookings::SUPPLIES)),
            'foreign_rate' => $schema->string(),
            'request_key' => $schema->string()->description('Any unique text for this billing, so a retry cannot book twice.'),
        ];
    }
}
