<?php

namespace App\Services;

use App\Models\SocialPost;
use App\Services\Social\Canvas;
use App\Services\Social\Icons;
use App\Support\PdfStyle;
use Illuminate\Validation\Rule;

/** Draws a post's one infographic: a branded 4:5 PNG that shows a single feature. */
class SocialInfographic
{
    public const WIDTH = 1080;

    public const HEIGHT = 1350;

    /** What each layout draws, and how many items it takes. */
    public const LAYOUTS = [
        'flow' => [2, 4],
        'hub' => [4, 4],
        'compare' => [0, 0],
        'checks' => [2, 4],
        'chat' => [2, 3],
        'map' => [3, 4],
    ];

    private const STATUSES = ['ok' => ['check', '#15803d'], 'flag' => ['alert', '#b45309'], 'no' => ['cross', '#b91c1c']];

    private const MUTED = '#52606d';

    private Canvas $canvas;

    /** @var array{band: string, ink: string, accent: string, link: string, tint: string} */
    private array $colors;

    private string $onAccent;

    private string $bold;

    private string $regular;

    /**
     * Text that is too long for its place is drawn smaller; the limits keep it readable.
     *
     * @param  mixed  $layout  The layout being validated, which decides how many items there may be.
     * @return array<string, array<int, mixed>>
     */
    public static function rules(mixed $layout = null): array
    {
        [$min, $max] = is_string($layout) ? self::LAYOUTS[$layout] ?? [0, 4] : [0, 4];

        $icon = Rule::in(array_keys(Icons::SHAPES));
        $sides = [];
        foreach (['left', 'right'] as $side) {
            $sides += [
                "graphic.{$side}" => ['required_if:graphic.layout,compare', 'array'],
                "graphic.{$side}.heading" => ["required_with:graphic.{$side}", 'string', 'max:20'],
                "graphic.{$side}.items" => ["required_with:graphic.{$side}", 'array', 'min:2', 'max:4'],
                "graphic.{$side}.items.*.icon" => ['required', $icon],
                "graphic.{$side}.items.*.label" => ['required', 'string', 'max:34'],
            ];
        }

        return [
            'graphic' => ['array'],
            'graphic.layout' => ['required', Rule::in(array_keys(self::LAYOUTS))],
            'graphic.kicker' => ['required', 'string', 'max:34'],
            'graphic.title' => ['required', 'string', 'max:60'],
            'graphic.text' => ['nullable', 'string', 'max:100'],
            'graphic.takeaway' => ['required', 'string', 'max:80'],
            'graphic.icon' => ['required_if:graphic.layout,hub', $icon],
            'graphic.items' => ['required_unless:graphic.layout,compare', 'array', 'min:'.$min, 'max:'.($max ?: 4)],
            'graphic.items.*.icon' => ['required_if:graphic.layout,flow,hub,map', $icon],
            'graphic.items.*.status' => ['required_if:graphic.layout,checks', Rule::in(array_keys(self::STATUSES))],
            'graphic.items.*.label' => ['required', 'string', 'max:40'],
            'graphic.items.*.detail' => ['required_if:graphic.layout,chat', 'nullable', 'string', 'max:70'],
        ] + $sides;
    }

    /** What the picture says, for people who cannot see it. */
    public function altText(SocialPost $post): string
    {
        $graphic = $post->graphic;
        $labels = collect($graphic['items'] ?? [])
            ->merge($graphic['left']['items'] ?? [])->merge($graphic['right']['items'] ?? [])
            ->map(fn (array $item) => trim($item['label'].' '.($item['detail'] ?? '')))->implode('; ');

        return str("{$graphic['title']}. {$labels}. {$graphic['takeaway']}")->limit(4000)->value();
    }

    public function render(SocialPost $post): string
    {
        $style = $post->style();
        $graphic = $post->graphic;
        $fonts = $style->fonts();
        $this->colors = $style->colors();
        $this->onAccent = $style->onAccent();
        $this->bold = $this->font($fonts['heading'], 'Bold');
        $this->regular = $this->font($fonts['body'], 'Regular');
        $this->canvas = new Canvas(self::WIDTH, self::HEIGHT);

        $this->header($style, $graphic);
        match ($graphic['layout']) {
            'flow' => $this->flow($graphic['items']),
            'hub' => $this->hub($graphic['icon'], $graphic['items']),
            'compare' => $this->compare($graphic['left'], $graphic['right']),
            'checks' => $this->checks($graphic['items']),
            'chat' => $this->chat($graphic['items']),
            'map' => $this->map($graphic['items']),
        };
        $this->footer($style, $graphic['takeaway']);

        return $this->canvas->png();
    }

    /** @param array<string, mixed> $graphic */
    private function header(PdfStyle $style, array $graphic): void
    {
        $this->canvas->rect(0, 0, self::WIDTH, 460, $this->colors['accent']);

        $logo = resource_path("images/pdf/{$style->value}.png");
        [$width, $height] = getimagesize($logo);
        $logoWidth = $width * 44 / $height + ($style->wordmark() ? $this->canvas->widthOf($style->wordmark(), 32, $this->bold) + 14 : 0);
        $this->canvas->rect(54, 40, $logoWidth + 32, 70, $this->colors['band'], 14);
        $drawn = $this->canvas->picture($logo, 70, 53, 44);
        if ($style->wordmark()) {
            $this->canvas->text($style->wordmark(), 70 + $drawn + 14, 53, 400, 44, 32, $this->bold, $style->onBand(), valign: 'middle');
        }

        $this->canvas->text(mb_strtoupper($graphic['kicker']), 70, 150, 940, 34, 25, $this->bold, $this->onAccent);
        $titleHeight = $this->canvas->text($graphic['title'], 70, 194, 940, 168, 66, $this->bold, $this->onAccent);
        if (filled($graphic['text'] ?? null)) {
            $this->canvas->text($graphic['text'], 70, 194 + $titleHeight + 12, 940, 76, 29, $this->regular, $this->onAccent);
        }
    }

    private function footer(PdfStyle $style, string $takeaway): void
    {
        $this->canvas->rect(54, 1158, 972, 120, $this->colors['ink'], 22);
        $this->canvas->text($takeaway, 96, 1170, 888, 96, 34, $this->bold, '#ffffff', 'center', 'middle');
        $this->canvas->text($style->domain(), 54, 1296, 972, 36, 26, $this->bold, $this->colors['link'], 'center');
    }

    /** Numbered stations joined from top to bottom. */
    private function flow(array $items): void
    {
        $row = 650 / count($items);
        $centre = fn (int $i) => 490 + $row * $i + $row / 2;
        $this->canvas->line([[140, $centre(0)], [140, $centre(count($items) - 1)]], $this->colors['accent'], 8);

        foreach ($items as $i => $item) {
            $y = $centre($i);
            $this->canvas->rect(230, $y - $row / 2 + 10, 796, $row - 20, $this->colors['tint'], 20);
            $this->canvas->circle(140, $y, 62, '#ffffff');
            $this->canvas->circle(140, $y, 54, $this->colors['accent']);
            $this->canvas->icon($item['icon'], 140, $y, 54, $this->onAccent);
            $this->labelled($item, 264, $y - $row / 2 + 16, 730, $row - 32);
        }
    }

    /** Four things around one centre. */
    private function hub(string $icon, array $items): void
    {
        foreach ($items as $i => $item) {
            $x = 54 + ($i % 2) * 496;
            $y = 492 + intdiv($i, 2) * 330;
            $this->canvas->rect($x, $y, 476, 314, $this->colors['tint'], 24);
            $this->canvas->icon($item['icon'], $x + 238, $y + ($i < 2 ? 70 : 100), 80, $this->colors['link']);
            $top = $y + ($i < 2 ? 128 : 150);
            $this->canvas->text($item['label'], $x + 30, $top, 416, 76, 32, $this->bold, $this->colors['ink'], 'center');
            if (filled($item['detail'] ?? null)) {
                $this->canvas->text($item['detail'], $x + 40, $top + 78, 396, 70, 27, $this->regular, self::MUTED, 'center');
            }
        }

        $this->canvas->circle(540, 814, 92, '#ffffff');
        $this->canvas->circle(540, 814, 76, $this->colors['accent']);
        $this->canvas->icon($icon, 540, 814, 80, $this->onAccent);
    }

    /** The old way beside the new one. */
    private function compare(array $left, array $right): void
    {
        foreach ([[54, $left, '#eceef1', '#7b8794', '#ffffff'], [550, $right, $this->colors['tint'], $this->colors['accent'], $this->onAccent]] as [$x, $side, $fill, $badge, $onBadge]) {
            $this->canvas->rect($x, 492, 476, 646, $fill, 24);
            $this->canvas->rect($x + 24, 512, 428, 64, $badge, 32);
            $this->canvas->text($side['heading'], $x + 40, 512, 396, 64, 31, $this->bold, $onBadge, 'center', 'middle');

            $row = 540 / count($side['items']);
            foreach ($side['items'] as $i => $item) {
                $y = 590 + $row * $i;
                $this->canvas->icon($item['icon'], $x + 238, $y + $row / 2 - 30, 56, $badge === '#7b8794' ? $badge : $this->colors['link']);
                $this->canvas->text($item['label'], $x + 24, $y + $row / 2 + 6, 428, $row / 2 - 10, 27, $this->regular, $this->colors['ink'], 'center');
            }
        }
        $this->canvas->circle(540, 814, 40, $this->colors['ink']);
        $this->canvas->line([[522, 814], [556, 814]], '#ffffff', 6);
        $this->canvas->line([[543, 800], [558, 814], [543, 828]], '#ffffff', 6);
    }

    /** Statements, each passed, flagged or refused. */
    private function checks(array $items): void
    {
        $row = 650 / count($items);
        foreach ($items as $i => $item) {
            [$icon, $color] = self::STATUSES[$item['status']];
            $y = 490 + $row * $i + 8;
            $this->canvas->rect(54, $y, 972, $row - 16, $color, 20);
            $this->canvas->rect(68, $y, 958, $row - 16, '#f6f7f8', 20);
            $this->canvas->circle(144, $y + ($row - 16) / 2, 44, $color);
            $this->canvas->icon($icon, 144, $y + ($row - 16) / 2, 46, '#ffffff', 6);
            $this->labelled($item, 224, $y + 6, 774, $row - 28);
        }
    }

    /** Questions on the right, answers on the left. */
    private function chat(array $items): void
    {
        $row = 650 / count($items);
        foreach ($items as $i => $item) {
            $y = 490 + $row * $i;
            $question = $row * 0.4;
            $this->canvas->rect(250, $y + 8, 776, $question, $this->colors['accent'], 30);
            $this->canvas->text($item['label'], 286, $y + 12, 704, $question - 8, 32, $this->bold, $this->onAccent, 'right', 'middle');

            $answerTop = $y + $question + 20;
            $height = $row - $question - 32;
            $this->canvas->circle(100, $answerTop + $height / 2, 40, $this->colors['ink']);
            $this->canvas->icon('spark', 100, $answerTop + $height / 2, 44, '#ffffff');
            $this->canvas->rect(160, $answerTop, 760, $height, $this->colors['tint'], 30);
            $this->canvas->text($item['detail'], 196, $answerTop + 4, 688, $height - 8, 29, $this->regular, $this->colors['ink'], valign: 'middle');
        }
    }

    /** A terminal floor plan with a route past the places named. */
    private function map(array $items): void
    {
        $this->canvas->rect(54, 490, 972, 650, $this->colors['tint'], 36);
        foreach ([[90, 526, 250, 120], [370, 526, 340, 120], [740, 526, 250, 120], [370, 760, 340, 150], [90, 1010, 200, 94], [330, 1010, 200, 94], [570, 1010, 200, 94], [810, 1010, 180, 94]] as [$x, $y, $width, $height]) {
            $this->canvas->rect($x, $y, $width, $height, '#ffffff', 16);
        }
        $this->canvas->icon('plane', 540, 835, 100, $this->colors['accent']);

        $spots = [[214, 710], [866, 710], [866, 940], [214, 940]];
        $this->canvas->line([[540, 970], [214, 940], ...array_slice([[214, 710], [866, 710], [866, 940]], 0, count($items) - 1)], $this->colors['ink'], 7, 18);
        $this->canvas->circle(540, 970, 22, '#ffffff');
        $this->canvas->circle(540, 970, 15, $this->colors['ink']);

        // The route visits them in the order given.
        $order = [$spots[3], $spots[0], $spots[1], $spots[2]];
        foreach ($items as $i => $item) {
            [$x, $y] = $order[$i];
            $this->canvas->circle($x, $y, 58, '#ffffff');
            $this->canvas->circle($x, $y, 50, $this->colors['accent']);
            $this->canvas->icon($item['icon'], $x, $y, 52, $this->onAccent);
            $this->canvas->rect($x - 140, $y + 56, 280, 50, $this->colors['ink'], 25);
            $this->canvas->text($item['label'], $x - 124, $y + 56, 248, 50, 28, $this->bold, '#ffffff', 'center', 'middle');
        }
    }

    /** A bold label with its detail underneath, centred in the box as one block. */
    private function labelled(array $item, float $x, float $y, float $width, float $height): void
    {
        if (blank($item['detail'] ?? null)) {
            $this->canvas->text($item['label'], $x, $y, $width, $height, 34, $this->bold, $this->colors['ink'], valign: 'middle');

            return;
        }

        $this->canvas->text($item['label'], $x, $y, $width, $height * 0.52, 36, $this->bold, $this->colors['ink'], valign: 'middle');
        $this->canvas->text($item['detail'], $x, $y + $height * 0.52, $width, $height * 0.48, 29, $this->regular, self::MUTED);
    }

    private function font(string $family, string $weight): string
    {
        $name = ['ubuntu' => 'Ubuntu', 'noto-sans' => 'NotoSans', 'plus-jakarta-sans' => 'PlusJakartaSans', 'ibm-plex-mono' => 'IBMPlexMono'][$family];

        return resource_path("fonts/{$family}/{$name}-{$weight}.ttf");
    }
}
