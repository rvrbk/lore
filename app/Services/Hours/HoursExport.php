<?php

namespace App\Services\Hours;

use App\Models\TimeEntry;
use App\Models\User;

/** A year of hours as the record for the urencriterium. */
class HoursExport
{
    public function __construct(private HoursLog $hours) {}

    public function csv(User $user, int $year): string
    {
        $csv = fopen('php://temp', 'r+');
        fputcsv($csv, ['date', 'hours', 'client', 'description'], ';', '"', '');
        $total = 0;

        foreach ($this->hours->ofYear($user, $year) as $entry) {
            $total += $entry->minutes;
            fputcsv($csv, [$entry->date->toDateString(), Duration::format($entry->minutes), $this->text($entry->client?->name), $this->text($entry->description)], ';', '"', '');
        }

        fputcsv($csv, ['total', Duration::format($total), '', ''], ';', '"', '');
        rewind($csv);

        return stream_get_contents($csv);
    }

    /** @return array{year: int, entries: iterable<TimeEntry>, summary: array<string, mixed>, name: string} what the PDF shows */
    public function pdfData(User $user, int $year): array
    {
        return ['year' => $year, 'entries' => $this->hours->ofYear($user, $year), 'summary' => $this->hours->summary($user, $year), 'name' => $user->name];
    }

    /** Typed text must not run as a formula when the file is opened in a spreadsheet. */
    private function text(?string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', (string) $value) === 1 ? "'".$value : (string) $value;
    }
}
