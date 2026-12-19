<?php

namespace App\Services;

use App\Models\Tag;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stores and serves the files of the Assets section, the same way for the web form and an upload link. */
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
     * @param  array{title?: ?string, description?: ?string, category?: ?string, contact_id?: ?int, tags?: string|array<int, string>|null}  $details
     */
    public function store(User $user, UploadedFile $file, array $details): Upload
    {
        $name = Str::limit($file->getClientOriginalName(), 200, '');
        $extension = strtolower($file->getClientOriginalExtension());

        $title = ($details['title'] ?? null) ?: (Str::limit(pathinfo($name, PATHINFO_FILENAME), 200, '') ?: $name);
        [$text, $tags] = Tag::liftHashtags(['title' => $title, 'description' => $details['description'] ?? null], ['title', 'description'], $details['tags'] ?? null);

        $upload = Upload::create([
            'user_id' => $user->id,
            'workspace_id' => $user->workspace_id,
            'contact_id' => $details['contact_id'] ?? null,
            'title' => $text['title'],
            'description' => $text['description'],
            'category' => ($details['category'] ?? null) ?: null,
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'original_name' => $name,
            'path' => $file->storeAs('library/'.$user->id, Str::random(40).'.'.$extension, 'local'),
        ]);
        $upload->syncTagNames($tags);

        return $upload;
    }

    public function delete(Upload $upload): void
    {
        $upload->syncTagNames(null);
        $upload->delete();
        Storage::disk('local')->delete($upload->path);
    }

    /**
     * A copy of an image in the chosen format and at most the chosen width. Anything that is not a convertible image,
     * or an unknown format, is served as it is.
     */
    public function convertedResponse(Upload $upload, ?string $format, ?int $width, bool $inline = false): Response|StreamedResponse
    {
        if (! $upload->isConvertibleImage() || ! array_key_exists((string) $format, ImageConverter::FORMATS)) {
            return $this->response($upload, $inline);
        }
        abort_unless(Storage::disk('local')->exists($upload->path), 404);

        $width = in_array($width, ImageConverter::WIDTHS, true) ? $width : null;
        [$extension, $mime] = ImageConverter::FORMATS[$format];

        try {
            $contents = app(ImageConverter::class)->convert(Storage::disk('local')->get($upload->path), $format, $width);
        } catch (RuntimeException) {
            abort(422, 'This image cannot be converted.');
        }

        $name = (pathinfo($upload->original_name, PATHINFO_FILENAME) ?: 'image').($width ? '-'.$width.'w' : '').'.'.$extension;

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.str_replace(['/', '\\', '"'], '-', $name).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /**
     * Opens PDFs and images in the browser when $inline is true or left out; false always downloads. Everything else downloads.
     */
    public function response(Upload $upload, ?bool $inline = null): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($upload->path), 404);

        $inline = ($inline ?? true) && in_array(pathinfo($upload->path, PATHINFO_EXTENSION), self::INLINE, true);

        return Storage::disk('local')->response($upload->path, str_replace(['/', '\\'], '-', $upload->original_name), [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ], $inline ? 'inline' : 'attachment');
    }
}
