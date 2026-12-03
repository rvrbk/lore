<?php

namespace App\Mcp\Tools\Concerns;

use App\Services\Bookkeeping\Money;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

trait BookkeepingInput
{
    /** Typed euros to cents; the same rules as the web forms. */
    private function cents(mixed $input, string $field): ?int
    {
        if (blank($input)) {
            return null;
        }

        try {
            return Money::parse((string) $input);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }
}
