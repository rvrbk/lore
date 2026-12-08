<?php

namespace App\Services;

use App\Models\SocialPost;
use App\Services\Social\Canvas;
use App\Services\Social\Icons;
use App\Support\PdfStyle;
use Illuminate\Validation\Rule;

/** Draws a post's one infographic: a quiet, branded 4:5 PNG that shows a single feature. */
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

    private const MUTED = '#5b6573';

    private const PAGE = '#f7f8fa';

    private const LINE = '#dfe3e9';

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
        $this->footer($graphic['takeaway']);

        return $this->canvas->png();
    }

    /** @param array<string, mixed> $graphic */
    private function header(PdfStyle $style, array $graphic): void
    {
        $this->canvas->rect(0, 0, self::WIDTH, self::HEIGHT, self::PAGE);
        $this->canvas->rect(0, 0, self::WIDTH, 10, $this->colors['accent']);

        // A logo drawn for a dark band keeps one; the others sit on the page itself.
        $logo = resource_path("images/pdf/{$style->value}.png");
        $left = 72;
        if ($style->onBand() === '#ffffff') {
            [$width, $height] = getimagesize($logo);
            $this->canvas->rect($left, 52, $width * 40 / $height + 32, 64, $this->colors['band'], 10);
            $left += 16;
        }
        $drawn = $this->canvas->picture($logo, $left, 64, 40);
        if ($style->wordmark()) {
            $this->canvas->text($style->wordmark(), $left + $drawn + 14, 64, 400, 40, 30, $this->bold, $this->colors['ink'], valign: 'middle');
        }
        $this->canvas->text($style->domain(), 608, 64, 400, 40, 24, $this->regular, self::MUTED, 'right', 'middle');

        $this->canvas->rect(72, 177, 36, 4, $this->colors['accent']);
        $this->canvas->text(mb_strtoupper($graphic['kicker']), 124, 163, 884, 32, 23, $this->bold, $this->colors['link']);
        $titleHeight = $this->canvas->text($graphic['title'], 72, 212, 936, 164, 64, $this->bold, $this->colors['ink']);
        if (filled($graphic['text'] ?? null)) {
            $this->canvas->text($graphic['text'], 72, 212 + $titleHeight + 14, 936, 72, 28, $this->regular, self::MUTED);
        }
    }

    private function footer(string $takeaway): void
    {
        $this->canvas->rect(72, 1194, 936, 2, self::LINE);
        $this->canvas->rect(72, 1228, 6, 76, $this->colors['accent'], 3);
        $this->canvas->text($takeaway, 104, 1222, 904, 88, 34, $this->bold, $this->colors['ink'], valign: 'middle');
    }

    /** A white panel with a hairline border and a soft shadow. */
    private function card(float $x, float $y, float $width, float $height, string $border = self::LINE, string $fill = '#ffffff'): void
    {
        $this->canvas->rect($x, $y + 5, $width, $height, '#eceef2', 18);
        $this->canvas->rect($x, $y, $width, $height, $border, 18);
        $this->canvas->rect($x + 2, $y + 2, $width - 4, $height - 4, $fill, 16);
    }

    /** An icon on a small tinted square, centred on the point. */
    private function tile(string $icon, float $x, float $y, float $size = 84): void
    {
        $this->canvas->rect($x - $size / 2, $y - $size / 2, $size, $size, $this->colors['tint'], 16);
        $this->canvas->icon($icon, $x, $y, $size * 0.52, $this->colors['link']);
    }

    /** Numbered steps joined from top to bottom. */
    private function flow(array $items): void
    {
        $row = 690 / count($items);
        $centre = fn (int $i) => 466 + $row * $i + $row / 2;
        $this->canvas->line([[100, $centre(0)], [100, $centre(count($items) - 1)]], self::LINE, 3);

        foreach ($items as $i => $item) {
            $y = $centre($i);
            $this->canvas->circle(100, $y, 28, $this->colors['accent']);
            $this->canvas->circle(100, $y, 25, '#ffffff');
            $this->canvas->text((string) ($i + 1), 72, $y - 24, 56, 48, 26, $this->bold, $this->colors['ink'], 'center', 'middle');
            $this->card(156, $y - $row / 2 + 9, 852, $row - 18);
            $this->tile($item['icon'], 230, $y);
            $this->labelled($item, 304, $y - $row / 2 + 20, 676, $row - 40);
        }
    }

    /** Four things around one centre. */
    private function hub(string $icon, array $items): void
    {
        foreach ($items as $i => $item) {
            $x = 72 + ($i % 2) * 478;
            $y = 466 + intdiv($i, 2) * 354;
            $this->card($x, $y, 458, 336);
            $this->tile($item['icon'], $x + 82, $y + 82);
            $this->canvas->text($item['label'], $x + 40, $y + 152, 378, 80, 32, $this->bold, $this->colors['ink']);
            if (filled($item['detail'] ?? null)) {
                $this->canvas->text($item['detail'], $x + 40, $y + 236, 378, 76, 26, $this->regular, self::MUTED);
            }
        }

        $this->canvas->circle(540, 811, 62, self::PAGE);
        $this->canvas->circle(540, 811, 50, $this->colors['accent']);
        $this->canvas->icon($icon, 540, 811, 50, $this->onAccent);
    }

    /** The old way beside the new one. */
    private function compare(array $left, array $right): void
    {
        foreach ([[72, $left, false], [550, $right, true]] as [$x, $side, $better]) {
            $this->card($x, 466, 458, 690, $better ? $this->colors['accent'] : self::LINE);
            $this->canvas->text($side['heading'], $x + 34, 486, 390, 70, 31, $this->bold, $better ? $this->colors['link'] : self::MUTED, valign: 'middle');
            $this->canvas->rect($x + 34, 566, 390, 2, self::LINE);

            $row = 570 / count($side['items']);
            foreach ($side['items'] as $i => $item) {
                $y = 572 + $row * $i;
                $this->canvas->icon($item['icon'], $x + 56, $y + $row / 2, 40, $better ? $this->colors['link'] : '#8a94a3');
                $this->canvas->text($item['label'], $x + 100, $y + 8, 328, $row - 16, 27, $this->regular, $this->colors['ink'], valign: 'middle');
                if ($i > 0) {
                    $this->canvas->rect($x + 34, $y, 390, 2, '#eef0f3');
                }
            }
        }
    }

    /** Statements, each passed, flagged or refused. */
    private function checks(array $items): void
    {
        $row = 690 / count($items);
        foreach ($items as $i => $item) {
            [$icon, $color] = self::STATUSES[$item['status']];
            $y = 466 + $row * $i + 9;
            $middle = $y + ($row - 18) / 2;
            $this->card(72, $y, 936, $row - 18);
            $this->canvas->circle(142, $middle, 32, $color);
            $this->canvas->icon($icon, 142, $middle, 32, '#ffffff', 4);
            $this->labelled($item, 208, $y + 12, 766, $row - 42);
        }
    }

    /** Questions on the right, answers on the left. */
    private function chat(array $items): void
    {
        $row = 690 / count($items);
        foreach ($items as $i => $item) {
            $y = 466 + $row * $i;
            $question = $row * 0.36;
            $this->canvas->rect(268, $y + 8, 740, $question, $this->colors['ink'], 18);
            $this->canvas->text($item['label'], 302, $y + 12, 672, $question - 8, 30, $this->bold, '#ffffff', valign: 'middle');

            $answerTop = $y + $question + 22;
            $height = $row - $question - 36;
            $this->tile('spark', 104, $answerTop + $height / 2, 64);
            $this->card(156, $answerTop, 740, $height);
            $this->canvas->text($item['detail'], 190, $answerTop + 8, 672, $height - 16, 29, $this->regular, $this->colors['ink'], valign: 'middle');
        }
    }

    /** A terminal floor plan with a route past the places named. */
    private function map(array $items): void
    {
        $this->card(72, 466, 936, 690);
        foreach ([[104, 498, 280, 116], [400, 498, 280, 116], [696, 498, 280, 116], [400, 758, 280, 150], [104, 1052, 206, 72], [326, 1052, 206, 72], [548, 1052, 206, 72], [770, 1052, 206, 72]] as [$x, $y, $width, $height]) {
            $this->canvas->rect($x, $y, $width, $height, self::LINE, 10);
            $this->canvas->rect($x + 2, $y + 2, $width - 4, $height - 4, self::PAGE, 8);
        }
        $this->canvas->icon('plane', 540, 833, 72, '#a5adba');

        // The route visits them in the order given.
        $order = [[232, 938], [232, 698], [848, 698], [848, 938]];
        $this->canvas->line([[540, 972], ...array_slice($order, 0, count($items))], $this->colors['accent'], 4, 12);
        $this->canvas->circle(540, 972, 14, $this->colors['ink']);
        $this->canvas->circle(540, 972, 5, '#ffffff');

        foreach ($items as $i => $item) {
            [$x, $y] = $order[$i];
            $this->canvas->circle($x, $y, 46, $this->colors['accent']);
            $this->canvas->circle($x, $y, 43, '#ffffff');
            $this->canvas->icon($item['icon'], $x, $y, 42, $this->colors['link']);
            $this->card($x - 124, $y + 52, 248, 48);
            $this->canvas->text($item['label'], $x - 112, $y + 52, 224, 48, 25, $this->bold, $this->colors['ink'], 'center', 'middle');
        }
    }

    /** A bold label with its detail underneath, centred in the box as one block. */
    private function labelled(array $item, float $x, float $y, float $width, float $height): void
    {
        if (blank($item['detail'] ?? null)) {
            $this->canvas->text($item['label'], $x, $y, $width, $height, 32, $this->bold, $this->colors['ink'], valign: 'middle');

            return;
        }

        // Either may run to a second line; it must not be shrunk to stay on one.
        $labelHeight = $this->canvas->widthOf($item['label'], 32, $this->bold) > $width ? 82 : 42;
        $detailHeight = $this->canvas->widthOf($item['detail'], 27, $this->regular) > $width ? 70 : 36;
        $top = $y + max(0, ($height - $labelHeight - $detailHeight - 8) / 2);
        $this->canvas->text($item['label'], $x, $top, $width, $labelHeight, 32, $this->bold, $this->colors['ink']);
        $this->canvas->text($item['detail'], $x, $top + $labelHeight + 8, $width, $detailHeight, 27, $this->regular, self::MUTED);
    }

    private function font(string $family, string $weight): string
    {
        $name = ['ubuntu' => 'Ubuntu', 'noto-sans' => 'NotoSans', 'plus-jakarta-sans' => 'PlusJakartaSans', 'ibm-plex-mono' => 'IBMPlexMono'][$family];

        return resource_path("fonts/{$family}/{$name}-{$weight}.ttf");
    }
}
