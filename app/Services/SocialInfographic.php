<?php

namespace App\Services;

use App\Models\SocialPost;
use App\Services\Social\Canvas;
use App\Services\Social\Icons;
use App\Support\PdfStyle;
use Illuminate\Validation\Rule;

/** Draws a post's one infographic: a bold, branded 4:5 PNG that shows a single feature. */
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

    /** Icon, colour and card tint per status. */
    private const STATUSES = ['ok' => ['check', '#15803d', '#f0fdf4'], 'flag' => ['alert', '#b45309', '#fffbeb'], 'no' => ['cross', '#b91c1c', '#fef2f2']];

    private const MUTED = '#5b6573';

    private const LINE = '#dfe3e9';

    private Canvas $canvas;

    /** @var array{band: string, ink: string, accent: string, link: string, tint: string} */
    private array $colors;

    private string $onAccent;

    /** The page colour: the brand tint, washed out. */
    private string $page;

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
        $this->page = $this->mix($this->colors['tint'], '#ffffff', 0.55);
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
        $ink = $this->colors['ink'];
        $accent = $this->colors['accent'];
        $this->canvas->rect(0, 0, self::WIDTH, self::HEIGHT, $this->page);

        // Soft shapes of the brand colour drift behind the content.
        $this->canvas->blob(-40, 1010, 250, $this->mix($this->page, $accent, 0.07), 1.3);
        $this->canvas->blob(1090, 760, 200, $this->mix($this->page, $accent, 0.06), 4.1);

        // A dark hero in the brand's ink, ending in two waves and holding blobs of its accent.
        $this->canvas->wave(446, 12, 0.6, $accent);
        $this->canvas->wave(430, 12, 2.4, $ink);
        $this->canvas->blob(1000, 70, 300, $this->mix($ink, $accent, 0.14), 0.8);
        $this->canvas->blob(1020, 50, 190, $this->mix($ink, $accent, 0.26), 2.9, 0.2);
        $this->canvas->blob(960, 330, 70, $this->mix($ink, $accent, 0.2), 5.2, 0.2);
        $this->canvas->blob(820, 400, 26, $this->mix($ink, $accent, 0.34), 1.1, 0.2);
        $this->canvas->blob(40, 395, 60, $this->mix($ink, $accent, 0.12), 3.3, 0.2);

        // A logo drawn for a dark band keeps one; the others sit on a white chip.
        $logo = resource_path("images/pdf/{$style->value}.png");
        [$width, $height] = getimagesize($logo);
        $chip = $style->onBand() === '#ffffff' ? $this->colors['band'] : '#ffffff';
        $drawn = $width * 40 / $height;
        $wordmark = $style->wordmark() ? 14 + $this->canvas->widthOf($style->wordmark(), 30, $this->bold) : 0;
        $this->canvas->rect(72, 52, $drawn + $wordmark + 32, 64, $chip, 32);
        $this->canvas->picture($logo, 88, 64, 40);
        if ($style->wordmark()) {
            $this->canvas->text($style->wordmark(), 88 + $drawn + 14, 64, 400, 40, 30, $this->bold, $ink, valign: 'middle');
        }
        $this->canvas->text($style->domain(), 608, 64, 400, 40, 26, $this->bold, '#ffffff', 'right', 'middle');

        $kicker = mb_strtoupper($graphic['kicker']);
        $pill = min(936, $this->canvas->widthOf($kicker, 23, $this->bold) + 44);
        $this->canvas->rect(72, 150, $pill, 44, $accent, 22);
        $this->canvas->text($kicker, 94, 150, $pill - 44, 44, 23, $this->bold, $this->onAccent, valign: 'middle');
        $titleHeight = $this->canvas->text($graphic['title'], 72, 218, 936, 150, 62, $this->bold, '#ffffff');
        if (filled($graphic['text'] ?? null)) {
            $this->canvas->text($graphic['text'], 72, 218 + $titleHeight + 12, 936, 58, 28, $this->regular, $this->mix($ink, '#ffffff', 0.78));
        }
    }

    /** The takeaway on a filled banner, with an arrow that says there is more. */
    private function footer(string $takeaway): void
    {
        $this->canvas->rect(72, 1198, 936, 112, $this->colors['ink'], 56);
        $this->canvas->text($takeaway, 116, 1208, 760, 92, 36, $this->bold, '#ffffff', valign: 'middle');
        $this->canvas->circle(942, 1254, 38, $this->colors['accent']);
        $this->canvas->icon('arrow', 942, 1254, 40, $this->onAccent, 4);
    }

    /** A white panel with generous corners, a hairline border and a soft shadow. */
    private function card(float $x, float $y, float $width, float $height, string $border = self::LINE, string $fill = '#ffffff'): void
    {
        $radius = min(36, $height / 2 - 2);
        $this->canvas->rect($x, $y + 6, $width, $height, $this->mix($this->colors['ink'], '#ffffff', 0.9), $radius);
        $this->canvas->rect($x, $y, $width, $height, $border, $radius);
        $this->canvas->rect($x + 2, $y + 2, $width - 4, $height - 4, $fill, $radius - 2);
    }

    /** An icon on a solid accent blob, centred on the point. */
    private function tile(string $icon, float $x, float $y, float $size = 84): void
    {
        $this->canvas->blob($x, $y, $size * 0.56, $this->colors['accent'], $x + $y, 0.07);
        $this->canvas->icon($icon, $x, $y, $size * 0.52, $this->onAccent);
    }

    /** Numbered steps joined from top to bottom. */
    private function flow(array $items): void
    {
        $row = 690 / count($items);
        $centre = fn (int $i) => 466 + $row * $i + $row / 2;
        $this->canvas->line([[100, $centre(0)], [100, $centre(count($items) - 1)]], $this->colors['accent'], 4, 10);

        foreach ($items as $i => $item) {
            $y = $centre($i);
            $this->canvas->circle(100, $y, 31, $this->page);
            $this->canvas->circle(100, $y, 27, $this->colors['ink']);
            $this->canvas->text((string) ($i + 1), 72, $y - 24, 56, 48, 28, $this->bold, '#ffffff', 'center', 'middle');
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

        $this->canvas->circle(540, 811, 68, $this->page);
        $this->canvas->circle(540, 811, 56, $this->colors['ink']);
        $this->canvas->icon($icon, 540, 811, 54, $this->colors['accent']);
    }

    /** The old way beside the new one. */
    private function compare(array $left, array $right): void
    {
        foreach ([[72, $left, false], [550, $right, true]] as [$x, $side, $better]) {
            $this->card($x, 466, 458, 690, $better ? $this->colors['accent'] : self::LINE);
            $this->canvas->rect($x + 24, 488, 410, 66, $better ? $this->colors['accent'] : '#e5e8ed', 33);
            $this->canvas->text($side['heading'], $x + 50, 488, 360, 66, 31, $this->bold, $better ? $this->onAccent : self::MUTED, valign: 'middle');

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
            [$icon, $color, $tint] = self::STATUSES[$item['status']];
            $y = 466 + $row * $i + 9;
            $middle = $y + ($row - 18) / 2;
            $this->card(72, $y, 936, $row - 18, $color, $tint);
            $this->canvas->circle(142, $middle, 34, $color);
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
            $this->canvas->rect(268, $y + 8, 740, $question, $this->colors['ink'], min(34, $question / 2));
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
            $this->canvas->rect($x, $y, $width, $height, self::LINE, 34);
            $this->canvas->rect($x + 2, $y + 2, $width - 4, $height - 4, $this->page, 32);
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

    /** The colour that is the given share of the way from the first hex colour to the second. */
    private function mix(string $from, string $to, float $share): string
    {
        $channels = fn (string $hex) => array_map('hexdec', str_split(ltrim($hex, '#'), 2));

        return '#'.collect(array_map(fn (int $a, int $b) => (int) round($a + ($b - $a) * $share), $channels($from), $channels($to)))
            ->map(fn (int $value) => str_pad(dechex($value), 2, '0', STR_PAD_LEFT))->implode('');
    }

    private function font(string $family, string $weight): string
    {
        $name = ['ubuntu' => 'Ubuntu', 'noto-sans' => 'NotoSans', 'plus-jakarta-sans' => 'PlusJakartaSans', 'ibm-plex-mono' => 'IBMPlexMono'][$family];

        return resource_path("fonts/{$family}/{$name}-{$weight}.ttf");
    }
}
