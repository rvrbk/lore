<?php

namespace App\Services\Bookkeeping;

use App\Models\TaxDocument;
use App\Models\TaxPeriod;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Keeps a copy of a filing per year and quarter, the same way for the web form and an upload link. */
class TaxDocuments
{
    /** The kinds that cover a whole year, filed under quarter 0. */
    public const YEARLY = ['income_tax'];

    /** @return array<string, list<mixed>> validation rules for the period a document belongs to */
    public static function periodRules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(TaxPeriod::KINDS))],
            'year' => ['required', 'integer', 'between:2000,'.(today()->year + 1)],
            'quarter' => ['required', 'integer', 'between:0,4'],
        ];
    }

    /** An income tax return belongs to a year (quarter 0), the other returns to a quarter. */
    public static function assertPeriod(string $kind, int $quarter): void
    {
        if (in_array($kind, self::YEARLY, true) !== ($quarter === 0)) {
            throw ValidationException::withMessages(['quarter' => 'An income tax return belongs to a year (quarter 0), the other returns to a quarter (1 to 4).']);
        }
    }

    /** A file already kept for the same period is not stored again, so a repeated upload is harmless. */
    public function file(User $user, string $kind, int $year, int $quarter, UploadedFile $file): TaxDocument
    {
        self::assertPeriod($kind, $quarter);

        $same = ['user_id' => $user->id, 'kind' => $kind, 'year' => $year, 'quarter' => $quarter, 'sha256' => hash_file('sha256', $file->getRealPath())];
        $existing = TaxDocument::withoutGlobalScopes()->where($same)->first();

        if ($existing !== null) {
            return $existing;
        }

        return TaxDocument::create($same + [
            'path' => $file->storeAs('bookkeeping/taxes/'.$user->id, Str::random(40).'.'.strtolower($file->getClientOriginalExtension()), 'receipts'),
            'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
        ]);
    }
}
