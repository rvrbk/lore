<?php

namespace App\Services\Social;

use GdImage;

/**
 * A GD image drawn at twice its size and scaled down at the end, which smooths the edges. All coordinates and
 * sizes are those of the finished image.
 */
class Canvas
{
    private const SCALE = 2;

    private GdImage $image;

    public function __construct(private int $width, private int $height)
    {
        $this->image = imagecreatetruecolor($width * self::SCALE, $height * self::SCALE);
        imagealphablending($this->image, true);
        $this->rect(0, 0, $width, $height, '#ffffff');
    }

    public function rect(float $x, float $y, float $width, float $height, string $color, float $radius = 0): void
    {
        [$x1, $y1, $x2, $y2, $r] = array_map(fn (float $v) => (int) round($v * self::SCALE), [$x, $y, $x + $width, $y + $height, $radius]);
        $fill = $this->color($color);

        if ($r === 0) {
            imagefilledrectangle($this->image, $x1, $y1, $x2 - 1, $y2 - 1, $fill);

            return;
        }

        imagefilledrectangle($this->image, $x1 + $r, $y1, $x2 - $r, $y2 - 1, $fill);
        imagefilledrectangle($this->image, $x1, $y1 + $r, $x2 - 1, $y2 - $r, $fill);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r - 1, $y1 + $r], [$x1 + $r, $y2 - $r - 1], [$x2 - $r - 1, $y2 - $r - 1]] as [$cx, $cy]) {
            imagefilledellipse($this->image, $cx, $cy, $r * 2, $r * 2, $fill);
        }
    }

    public function circle(float $x, float $y, float $radius, string $color): void
    {
        $diameter = (int) round($radius * 2 * self::SCALE);
        imagefilledellipse($this->image, (int) round($x * self::SCALE), (int) round($y * self::SCALE), $diameter, $diameter, $this->color($color));
    }

    /** A soft, uneven round shape; the same seed always draws the same one. */
    public function blob(float $x, float $y, float $radius, string $color, float $seed = 0, float $wobble = 0.14): void
    {
        $points = [];
        for ($i = 0; $i < 120; $i++) {
            $angle = 2 * M_PI * $i / 120;
            $reach = $radius * (1 + $wobble * (0.6 * sin(2 * $angle + $seed) + 0.3 * sin(3 * $angle + 2 * $seed) + 0.1 * sin(5 * $angle + 3 * $seed)));
            $points[] = (int) round(($x + $reach * cos($angle)) * self::SCALE);
            $points[] = (int) round(($y + $reach * sin($angle)) * self::SCALE);
        }
        imagefilledpolygon($this->image, $points, $this->color($color));
    }

    /** Fills everything above a wavy edge that runs across the image. */
    public function wave(float $baseline, float $height, float $phase, string $color): void
    {
        $points = [0, 0, $this->width * self::SCALE, 0];
        for ($x = $this->width; $x >= 0; $x -= 6) {
            $y = $baseline + $height * (0.65 * sin($x / 170 + $phase) + 0.35 * sin($x / 71 + 2 * $phase));
            array_push($points, (int) round($x * self::SCALE), (int) round($y * self::SCALE));
        }
        imagefilledpolygon($this->image, $points, $this->color($color));
    }

    /**
     * A line with round ends through the points.
     *
     * @param  list<array{float, float}>  $points
     */
    public function line(array $points, string $color, float $width, float $dash = 0): void
    {
        $travelled = 0;
        for ($i = 1; $i < count($points); $i++) {
            [$ax, $ay] = $points[$i - 1];
            [$bx, $by] = $points[$i];
            $length = hypot($bx - $ax, $by - $ay);
            $steps = max(1, (int) ceil($length * self::SCALE));

            for ($step = 0; $step <= $steps; $step++) {
                $at = $travelled + $length * $step / $steps;
                if ($dash > 0 && fmod($at, $dash * 2) > $dash) {
                    continue;
                }
                $this->circle($ax + ($bx - $ax) * $step / $steps, $ay + ($by - $ay) * $step / $steps, $width / 2, $color);
            }

            $travelled += $length;
        }
    }

    /** An icon from Icons, centred on the point. */
    public function icon(string $name, float $x, float $y, float $size, string $color, ?float $stroke = null): void
    {
        $unit = $size / 24;
        $stroke ??= max(2, $size / 14);
        $at = fn (float $px, float $py) => [$x + ($px - 12) * $unit, $y + ($py - 12) * $unit];
        $arc = fn (float $cx, float $cy, float $r, float $from, float $to) => array_map(
            fn (int $i) => $at($cx + $r * cos(deg2rad($from + ($to - $from) * $i / 40)), $cy + $r * sin(deg2rad($from + ($to - $from) * $i / 40))),
            range(0, 40),
        );

        foreach (Icons::SHAPES[$name] as $shape) {
            $kind = array_shift($shape);
            match ($kind) {
                'l' => $this->line(array_map(fn (array $p) => $at(...$p), array_chunk($shape, 2)), $color, $stroke),
                'c' => $this->line($arc($shape[0], $shape[1], $shape[2], 0, 360), $color, $stroke),
                'a' => $this->line($arc(...$shape), $color, $stroke),
                'd' => $this->circle(...[...$at($shape[0], $shape[1]), $shape[2] * $unit, $color]),
            };
        }
    }

    /**
     * Writes text inside a box, wrapped and made smaller until it fits.
     *
     * @param  'left'|'center'|'right'  $align
     * @param  'top'|'middle'  $valign
     * @return float The height the text took.
     */
    public function text(string $text, float $x, float $y, float $width, float $height, float $size, string $font, string $color, string $align = 'left', string $valign = 'top'): float
    {
        do {
            $lines = $this->wrap($text, $width, $size, $font);
            $lineHeight = $size * 1.28;
            $total = $lineHeight * count($lines);
            $tooBig = $total > $height || max(array_map(fn (string $line) => $this->widthOf($line, $size, $font), $lines)) > $width;
            $size -= 1;
        } while ($tooBig && $size >= 10);
        $size += 1;

        $top = $valign === 'middle' ? $y + ($height - $total) / 2 : $y;
        foreach ($lines as $index => $line) {
            $left = match ($align) {
                'left' => $x,
                'center' => $x + ($width - $this->widthOf($line, $size, $font)) / 2,
                'right' => $x + $width - $this->widthOf($line, $size, $font),
            };
            $baseline = $top + $index * $lineHeight + $size * 0.98;
            imagettftext($this->image, $size * self::SCALE * 0.75, 0, (int) round($left * self::SCALE), (int) round($baseline * self::SCALE), $this->color($color), $font, $line);
        }

        return $total;
    }

    public function widthOf(string $text, float $size, string $font): float
    {
        $box = imagettfbbox($size * self::SCALE * 0.75, 0, $font, $text);

        return ($box[2] - $box[0]) / self::SCALE;
    }

    /** A PNG file scaled to the given height, keeping its shape; returns the width it took. */
    public function picture(string $path, float $x, float $y, float $height): float
    {
        $picture = imagecreatefrompng($path);
        $width = imagesx($picture) * $height / imagesy($picture);
        imagecopyresampled($this->image, $picture, (int) ($x * self::SCALE), (int) ($y * self::SCALE), 0, 0, (int) ($width * self::SCALE), (int) ($height * self::SCALE), imagesx($picture), imagesy($picture));

        return $width;
    }

    public function png(): string
    {
        $final = imagecreatetruecolor($this->width, $this->height);
        imagecopyresampled($final, $this->image, 0, 0, 0, 0, $this->width, $this->height, imagesx($this->image), imagesy($this->image));
        ob_start();
        imagepng($final);

        return ob_get_clean();
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, float $width, float $size, string $font): array
    {
        $lines = [''];
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $candidate = ltrim(end($lines).' '.$word);
            if (end($lines) !== '' && $this->widthOf($candidate, $size, $font) > $width) {
                $lines[] = $word;
            } else {
                $lines[array_key_last($lines)] = $candidate;
            }
        }

        return $lines;
    }

    private function color(string $hex): int
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return imagecolorallocate($this->image, $r, $g, $b);
    }
}
