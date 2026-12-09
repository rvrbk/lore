<?php

namespace App\Services;

use GdImage;
use RuntimeException;

/** Turns a raster image into another format, optionally narrower, for the asset downloads. */
class ImageConverter
{
    /** @var list<string> file extensions that can be converted */
    public const SOURCE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp'];

    /** Output format => [file extension, mime type]. */
    public const FORMATS = [
        'png' => ['png', 'image/png'],
        'jpg' => ['jpg', 'image/jpeg'],
        'webp' => ['webp', 'image/webp'],
    ];

    /** Offered widths in pixels; an image is never enlarged. */
    public const WIDTHS = [320, 640, 1280, 1920, 2560];

    /** Beyond this many pixels decoding could exhaust the memory of the server. */
    private const MAX_PIXELS = 40_000_000;

    /**
     * @param  string  $contents  the original file
     * @param  int|null  $width  the widest the result may be, in pixels
     * @return string the converted image
     */
    public function convert(string $contents, string $format, ?int $width = null): string
    {
        $size = @getimagesizefromstring($contents);
        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw new RuntimeException('This image cannot be converted.');
        }

        $source = @imagecreatefromstring($contents);
        if (! $source instanceof GdImage) {
            throw new RuntimeException('This image cannot be converted.');
        }

        if ($width !== null && $width < imagesx($source)) {
            $source = $this->narrower($source, $width);
        }

        // JPEG has no transparency: put the image on white instead of black.
        if ($format === 'jpg') {
            $flat = imagecreatetruecolor(imagesx($source), imagesy($source));
            imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
            imagecopy($flat, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));
            $source = $flat;
        } else {
            imagealphablending($source, false);
            imagesavealpha($source, true);
        }

        ob_start();
        match ($format) {
            'png' => imagepng($source),
            'jpg' => imagejpeg($source, null, 90),
            'webp' => imagewebp($source, null, 85),
        };

        return (string) ob_get_clean();
    }

    private function narrower(GdImage $source, int $width): GdImage
    {
        $height = max(1, (int) round(imagesy($source) * $width / imagesx($source)));
        $scaled = imagecreatetruecolor($width, $height);
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        imagefill($scaled, 0, 0, imagecolorallocatealpha($scaled, 0, 0, 0, 127));
        imagecopyresampled($scaled, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        return $scaled;
    }
}
