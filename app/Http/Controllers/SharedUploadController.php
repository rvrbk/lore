<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Services\Library;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The public, login-free page and downloads of an asset whose owner shared it. The secret link is the permission:
 * it reveals the title, the file and its description, never the category, tags or other assets.
 */
class SharedUploadController extends Controller
{
    public function show(string $token): View
    {
        return view('shared.show', ['upload' => $this->sharedUpload($token)]);
    }

    public function download(Request $request, Library $library, string $token): Response|StreamedResponse
    {
        $upload = $this->sharedUpload($token);

        return $library->convertedResponse(
            $upload,
            $request->query('format'),
            $request->integer('width') ?: null,
            $request->boolean('inline'),
        );
    }

    private function sharedUpload(string $token): Upload
    {
        return Upload::where('share_token', $token)->firstOrFail();
    }
}
