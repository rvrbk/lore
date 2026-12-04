<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Library;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Receives the file for an upload link made by the MCP add-upload tool. There is no session or token here: the
 * signature on the link, which names the owner and expires within minutes, is the permission, and it works once.
 */
class LibraryUploadController extends Controller
{
    public function __invoke(Request $request, Library $library, int $user): JsonResponse
    {
        $owner = User::findOrFail($user);

        // Checked before the link is used up, so a wrong file can be sent again.
        $request->validate(['file' => Library::fileRules()]);
        $nonce = $request->query('nonce');
        $details = Cache::get('library-upload:'.$nonce);
        // add() succeeds for one request only, so two sent at once cannot both store a file.
        abort_unless($details !== null && Cache::add('library-upload-used:'.$nonce, true, now()->addHour()), 410, 'This upload link has already been used.');

        $upload = $library->store($owner, $request->file('file'), $details);

        return response()->json(['id' => $upload->id, 'title' => $upload->title]);
    }
}
