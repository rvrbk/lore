<?php

namespace App\Services\Bookkeeping;

use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/** One year as files the user can keep outside Lore: a CSV of every journal line, and the receipts. */
class YearExport
{
    public function __construct(private Bookings $bookings) {}

    /** @return string path of a temporary zip file; the caller removes it */
    public function zip(User $user, int $year): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lore-books-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $csv = fopen('php://temp', 'r+');
        $this->row($csv, ['entry', 'date', 'description', 'counterparty', 'country', 'vat_number', 'invoice_number', 'treatment', 'account', 'account_name', 'debit', 'credit', 'box', 'box_amount']);

        $missing = [];
        $entries = JournalEntry::with('lines.account', 'attachments')->where('user_id', $user->id)->where('year', $year)->orderBy('number')->get();

        foreach ($entries as $entry) {
            $reference = $this->bookings->reference($entry);

            foreach ($entry->lines as $line) {
                $this->row($csv, [
                    $reference, $entry->date->toDateString(), $this->text($entry->description), $this->text($entry->counterparty), $this->text($entry->country),
                    $this->text($entry->vat_number), $this->text($entry->invoice_number), $entry->treatment, $line->account->code, $this->text($line->account->name),
                    $this->amount($line->debit), $this->amount($line->credit), $line->box, $line->box_amount === null ? '' : $this->amount($line->box_amount),
                ]);
            }

            foreach ($entry->attachments as $attachment) {
                $name = preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/', '-', $attachment->original_name);
                $target = "attachments/{$reference}-{$attachment->id}-{$name}";

                // addFile reads from disk while writing, so a year of receipts does not have to fit in memory.
                if (Storage::disk('receipts')->exists($attachment->path)) {
                    $zip->addFile(Storage::disk('receipts')->path($attachment->path), $target);
                } else {
                    $missing[] = $target;
                }
            }
        }

        if ($missing !== []) {
            $zip->addFromString('MISSING.txt', "These receipts are recorded but their files are gone. Restore them from a backup.\n".implode("\n", $missing)."\n");
        }

        rewind($csv);
        $zip->addFromString('entries.csv', stream_get_contents($csv));
        fclose($csv);
        $zip->close();

        return $path;
    }

    /**
     * @param  resource  $csv
     * @param  array<int, mixed>  $values
     */
    private function row($csv, array $values): void
    {
        fputcsv($csv, $values, ';', '"', '');
    }

    /** Typed text must not run as a formula when the file is opened in a spreadsheet. */
    private function text(?string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', (string) $value) === 1 ? "'".$value : (string) $value;
    }

    private function amount(int $cents): string
    {
        return str_replace('.', '', Money::format($cents));
    }
}
