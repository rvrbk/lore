<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\JournalEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    private const EXTENSIONS = 'pdf,png,jpg,jpeg,webp';

    public function store(Request $request, JournalEntry $entry): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'extensions:'.self::EXTENSIONS, 'mimes:'.self::EXTENSIONS],
        ]);

        $file = $request->file('file');
        $name = Str::random(40).'.'.strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('bookkeeping/'.$entry->user_id, $name, 'receipts');

        $entry->attachments()->create([
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'sha256' => hash_file('sha256', $file->getRealPath()),
        ]);

        return redirect()->route('bookkeeping.show', $entry);
    }

    public function show(Attachment $attachment): StreamedResponse
    {
        // The entry is owner scoped: for anyone else it does not exist.
        abort_if($attachment->entry === null, 404);

        return Storage::disk('receipts')->response($attachment->path, basename($attachment->path), [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
