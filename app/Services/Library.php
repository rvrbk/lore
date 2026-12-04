<?php

namespace App\Services;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stores and serves the files of the Uploads section, the same way for the web form and an upload link. */
class Library
{
    public const MAX_KILOBYTES = 102400;

    /** Executable or scriptable types (html, svg, php, js) are deliberately not allowed. */
    private const EXTENSIONS = 'png,jpg,jpeg,gif,webp,pdf,txt,md,csv,zip,docx,xlsx,pptx';

    private const INLINE = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf'];

    /** @return list<string> validation rules for the uploaded file */
    public static function fileRules(): array
    {
        return ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'extensions:'.self::EXTENSIONS, 'mimes:'.self::EXTENSIONS];
    }

    /**
     * Rules for what is typed about a file; tags are validated by the caller, as the web and MCP send them differently.
     *
     * @return array<string, list<string>>
     */
    public static function detailRules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @param  array{title?: ?string, description?: ?string, category?: ?string, tags?: string|array<int, string>|null}  $details
     */
    public function store(User $user, UploadedFile $file, array $details): Upload
    {
        $name = Str::limit($file->getClientOriginalName(), 200, '');
        $extension = strtolower($file->getClientOriginalExtension());

        $upload = Upload::create([
            'user_id' => $user->id,
            'title' => ($details['title'] ?? null) ?: (Str::limit(pathinfo($name, PATHINFO_FILENAME), 200, '') ?: $name),
            'description' => $details['description'] ?? null,
            'category' => ($details['category'] ?? null) ?: null,
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'original_name' => $name,
            'path' => $file->storeAs('library/'.$user->id, Str::random(40).'.'.$extension, 'local'),
        ]);
        $upload->syncTagNames($details['tags'] ?? null);

        return $upload;
    }

    public function delete(Upload $upload): void
    {
        $upload->syncTagNames(null);
        $upload->delete();
        Storage::disk('local')->delete($upload->path);
    }

    /** PDF and images open in the browser, everything else downloads. */
    public function response(Upload $upload): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($upload->path), 404);

        $inline = in_array(pathinfo($upload->path, PATHINFO_EXTENSION), self::INLINE, true);

        return Storage::disk('local')->response($upload->path, str_replace(['/', '\\'], '-', $upload->original_name), [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ], $inline ? 'inline' : 'attachment');
    }
}
