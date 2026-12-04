<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Services\Library;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Serves the file behind a short-lived signed link made by the MCP get-upload tool. */
class LibraryDownloadController extends Controller
{
    public function __invoke(Library $library, int $upload): StreamedResponse
    {
        return $library->response(Upload::findOrFail($upload));
    }
}
