<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\JournalEntry;
use App\Services\Bookkeeping\Receipts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function store(Request $request, JournalEntry $entry, Receipts $receipts): RedirectResponse
    {
        $request->validate(['file' => Receipts::rules()]);
        $receipts->attach($entry, $request->file('file'));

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
