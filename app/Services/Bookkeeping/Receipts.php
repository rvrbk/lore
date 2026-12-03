<?php

namespace App\Services\Bookkeeping;

use App\Models\Attachment;
use App\Models\JournalEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Files a receipt with an entry, the same way for the web form and an upload link. */
class Receipts
{
    private const EXTENSIONS = 'pdf,png,jpg,jpeg,webp';

    /** @return list<string> validation rules for the uploaded file */
    public static function rules(): array
    {
        return ['required', 'file', 'max:10240', 'extensions:'.self::EXTENSIONS, 'mimes:'.self::EXTENSIONS];
    }

    /** A file already on the entry is not stored again, so a repeated upload is harmless. */
    public function attach(JournalEntry $entry, UploadedFile $file): Attachment
    {
        $checksum = hash_file('sha256', $file->getRealPath());
        $existing = $entry->attachments()->where('sha256', $checksum)->first();

        if ($existing !== null) {
            return $existing;
        }

        $name = Str::random(40).'.'.strtolower($file->getClientOriginalExtension());

        return $entry->attachments()->create([
            'path' => $file->storeAs('bookkeeping/'.$entry->user_id, $name, 'receipts'),
            'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'sha256' => $checksum,
        ]);
    }
}
