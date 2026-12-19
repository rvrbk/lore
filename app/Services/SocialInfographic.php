<?php

namespace App\Services;

use App\Models\SocialPost;
use App\Services\Social\Canvas;
use App\Services\Social\Icons;
use App\Support\PdfStyle;
use Illuminate\Support\Str;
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
        'arena' => [0, 0],
    ];

    /** Icon and colour per status. */
    private const STATUSES = ['ok' => ['check', '#22c55e'], 'flag' => ['alert', '#f59e0b'], 'no' => ['cross', '#ef4444']];

    private Canvas $canvas;

    /** @var array{band: string, ink: string, accent: string, link: string, tint: string} */
    private array $colors;

    private string $onAccent;

    /** The page colour: the brand's ink, darkened. */
    private string $page;

    /** Secondary text, hairlines and the accent made light enough to read on the dark. */
    private string $muted;

    private string $line;

    private string $bright;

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
            'graphic.items' => ['required_unless:graphic.layout,compare,arena', 'array', 'min:'.$min, 'max:'.($max ?: 4)],
            'graphic.items.*.icon' => ['required_if:graphic.layout,flow,hub,map', $icon],
            'graphic.items.*.status' => ['required_if:graphic.layout,checks', Rule::in(array_keys(self::STATUSES))],
            'graphic.items.*.label' => ['required', 'string', 'max:40'],
            'graphic.items.*.detail' => ['required_if:graphic.layout,chat', 'nullable', 'string', 'max:70'],
            'graphic.banner' => ['nullable', 'string', 'max:28'],
            'graphic.fighters' => ['required_if:graphic.layout,arena', 'array', 'size:2'],
            'graphic.fighters.*.name' => ['required', 'string', 'max:28'],
            'graphic.fighters.*.character' => ['required', 'string', 'max:60', fn (string $attribute, mixed $value, \Closure $fail) => is_file(self::portrait($value, 'a')) ?: $fail('No portrait for this Showdown character.')],
            'graphic.fighters.*.hp' => ['required', 'integer', 'between:0,100'],
            'graphic.fighters.*.detail' => ['nullable', 'string', 'max:44'],
        ] + $sides;
    }

    /** The portrait of a Showdown character (as its roster name or key) on the warm (a) or the cool (b) panel. */
    public static function portrait(string $character, string $side): string
    {
        return resource_path('images/showdown/'.Str::slug($character)."-{$side}.png");
    }

    /** What the picture says, for people who cannot see it. */
    public function altText(SocialPost $post): string
    {
        $graphic = $post->graphic;
        $labels = collect($graphic['items'] ?? [])
            ->merge($graphic['left']['items'] ?? [])->merge($graphic['right']['items'] ?? [])
            ->merge(collect($graphic['fighters'] ?? [])->map(fn (array $fighter) => ['label' => "{$fighter['name']}, {$fighter['hp']} health", 'detail' => $fighter['detail'] ?? '']))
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
        $this->page = $this->mix($this->colors['ink'], '#000000', 0.4);
        $this->muted = $this->mix($this->colors['ink'], '#ffffff', 0.68);
        $this->line = $this->mix($this->colors['ink'], '#ffffff', 0.16);
        $this->bright = $this->mix($this->colors['accent'], '#ffffff', 0.22);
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
            'arena' => $this->arena($graphic['fighters'], $graphic['banner'] ?? null),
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
        $this->weave(470, 1190, 0, 0.1, $this->page, false);

        // The hero is the brand's ink, with the woven texture of the website flowing in from the right.
        $this->canvas->rect(0, 0, self::WIDTH, 440, $ink);
        $this->weave(0, 440, 300, 0.42, $ink);
        $this->canvas->rect(0, 440, self::WIDTH, 10, $accent);

        // A logo drawn for a dark band keeps one; the others sit on a white chip.
        $logo = resource_path("images/pdf/{$style->value}.png");
        [$width, $height] = getimagesize($logo);
        $chip = $style->onBand() === '#ffffff' ? $this->colors['band'] : '#ffffff';
        $drawn = $width * 40 / $height;
        $wordmark = $style->wordmark() ? 14 + $this->canvas->widthOf($style->wordmark(), 30, $this->bold) : 0;
        $this->canvas->rect(72, 52, $drawn + $wordmark + 32, 64, $chip, 6);
        $this->canvas->picture($logo, 88, 64, 40);
        if ($style->wordmark()) {
            $this->canvas->text($style->wordmark(), 88 + $drawn + 14, 64, 400, 40, 30, $this->bold, $chip === '#ffffff' ? $ink : '#ffffff', valign: 'middle');
        }
        $this->canvas->text($style->domain(), 608, 64, 400, 40, 26, $this->bold, '#ffffff', 'right', 'middle');

        // The label with its short line, and the lead in an accent-edged quote, as on the website.
        $this->canvas->rect(72, 169, 44, 3, $accent);
        $this->canvas->text(mb_strtoupper($graphic['kicker']), 132, 154, 876, 32, 24, $this->bold, $this->bright);
        $titleHeight = $this->canvas->text($graphic['title'], 72, 212, 936, 150, 62, $this->bold, '#ffffff');
        if (filled($graphic['text'] ?? null)) {
            $top = 212 + $titleHeight + 16;
            $height = $this->canvas->text($graphic['text'], 96, $top, 912, 58, 28, $this->regular, $this->mix($ink, '#ffffff', 0.8));
            $this->canvas->rect(72, $top + 2, 4, $height - 4, $accent);
        }
    }

    /**
     * The website's woven texture, but flowing: wavy lines crossed by wavy verticals, fading out to the left.
     *
     * @param  float  $from  The x the texture starts to appear at.
     * @param  float  $strength  How much of the accent shows at its strongest.
     */
    private function weave(float $top, float $bottom, float $from, float $strength, string $ground, bool $crossed = true): void
    {
        $accent = $this->colors['accent'];
        $fade = fn (float $x) => max(0, min(1, ($x - $from) / (self::WIDTH - $from))) ** 1.3;
        $draw = function (array $points, string $target, float $level) use ($fade, $ground): void {
            foreach (array_chunk($points, 7, true) as $chunk) {
                $chunk = array_values($chunk);
                $chunk[] = $chunk[array_key_last($chunk)];
                $this->canvas->line($chunk, $this->mix($ground, $target, $level * $fade($chunk[intdiv(count($chunk), 2)][0])), 2);
            }
        };

        $gap = $crossed ? 28 : 40;
        for ($i = 0, $y0 = $top + 14; $y0 < $bottom; $i++, $y0 += $gap) {
            $points = [];
            for ($x = $from; $x <= self::WIDTH + 6; $x += 6) {
                $y = $y0 + 11 * sin($x / 58 + $i * 0.55) + 7 * sin($x / 150 + $i * 0.9);
                $points[] = [$x, max($top, min($bottom, $y))];
            }
            $draw($points, $accent, $strength);
        }

        if (! $crossed) {
            return;
        }
        for ($j = 0, $x0 = $from + 70; $x0 < self::WIDTH + 40; $j++, $x0 += 72) {
            $points = [];
            for ($y = $top; $y <= $bottom; $y += 6) {
                $points[] = [$x0 + 12 * sin($y / 64 + $j * 0.8), $y];
            }
            $draw($points, '#a9b7c6', $strength * 0.3);
        }
    }

    /** The takeaway on an accent bar, like the website's call to action. */
    private function footer(string $takeaway): void
    {
        $this->canvas->rect(72, 1198, 936, 112, $this->colors['accent'], 4);
        $this->canvas->text($takeaway, 108, 1208, 780, 92, 36, $this->bold, $this->onAccent, valign: 'middle');
        $this->canvas->rect(922, 1226, 56, 56, $this->colors['ink'], 4);
        $this->canvas->icon('arrow', 950, 1254, 34, '#ffffff', 4);
    }

    /** A square-cornered panel in the brand's ink with a hairline border and a short accent bar on top. */
    private function card(float $x, float $y, float $width, float $height, ?string $border = null, ?string $fill = null, bool $bar = true): void
    {
        $this->canvas->rect($x, $y, $width, $height, $border ?? $this->line, 5);
        $this->canvas->rect($x + 2, $y + 2, $width - 4, $height - 4, $fill ?? $this->colors['ink'], 3);
        if ($bar) {
            $this->canvas->rect($x, $y, 56, 5, $this->colors['accent']);
        }
    }

    /** An icon in an accent-edged square, like the website's tags, centred on the point. */
    private function tile(string $icon, float $x, float $y, float $size = 84): void
    {
        $this->canvas->rect($x - $size / 2, $y - $size / 2, $size, $size, $this->mix($this->colors['ink'], $this->colors['accent'], 0.55), 5);
        $this->canvas->rect($x - $size / 2 + 2, $y - $size / 2 + 2, $size - 4, $size - 4, $this->mix($this->colors['ink'], $this->colors['accent'], 0.18), 3);
        $this->canvas->icon($icon, $x, $y, $size * 0.52, $this->bright);
    }

    /** Numbered steps joined from top to bottom. */
    private function flow(array $items): void
    {
        $row = 690 / count($items);
        $centre = fn (int $i) => 466 + $row * $i + $row / 2;
        $this->canvas->line([[100, $centre(0)], [100, $centre(count($items) - 1)]], $this->colors['accent'], 3);

        foreach ($items as $i => $item) {
            $y = $centre($i);
            $this->canvas->rect(70, $y - 30, 60, 60, $this->page, 6);
            $this->canvas->rect(74, $y - 26, 52, 52, $this->colors['accent'], 4);
            $this->canvas->text((string) ($i + 1), 74, $y - 26, 52, 52, 28, $this->bold, $this->onAccent, 'center', 'middle');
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
            $this->canvas->text($item['label'], $x + 40, $y + 152, 378, 80, 32, $this->bold, '#ffffff');
            if (filled($item['detail'] ?? null)) {
                $this->canvas->text($item['detail'], $x + 40, $y + 236, 378, 76, 26, $this->regular, $this->muted);
            }
        }

        $this->canvas->rect(480, 751, 120, 120, $this->page, 8);
        $this->canvas->rect(486, 757, 108, 108, $this->colors['accent'], 5);
        $this->canvas->icon($icon, 540, 811, 54, $this->onAccent);
    }

    /** The old way beside the new one. */
    private function compare(array $left, array $right): void
    {
        foreach ([[72, $left, false], [550, $right, true]] as [$x, $side, $better]) {
            $this->card($x, 466, 458, 690, $better ? $this->colors['accent'] : $this->line, null, $better);
            $this->canvas->rect($x + 34, 527, 28, 3, $better ? $this->colors['accent'] : $this->muted);
            $this->canvas->text(mb_strtoupper($side['heading']), $x + 76, 486, 350, 70, 28, $this->bold, $better ? $this->bright : $this->muted, valign: 'middle');
            $this->canvas->rect($x + 34, 566, 390, 2, $this->line);

            $row = 570 / count($side['items']);
            foreach ($side['items'] as $i => $item) {
                $y = 572 + $row * $i;
                $this->canvas->icon($item['icon'], $x + 56, $y + $row / 2, 40, $better ? $this->bright : $this->muted);
                $this->canvas->text($item['label'], $x + 100, $y + 8, 328, $row - 16, 27, $this->regular, $better ? '#ffffff' : $this->muted, valign: 'middle');
                if ($i > 0) {
                    $this->canvas->rect($x + 34, $y, 390, 2, $this->line);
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
            $this->card(72, $y, 936, $row - 18, $color, $this->mix($this->colors['ink'], $color, 0.13), false);
            $this->canvas->rect(110, $middle - 32, 64, 64, $color, 5);
            $this->canvas->icon($icon, 142, $middle, 32, $this->colors['ink'], 4);
            $this->labelled($item, 208, $y + 12, 766, $row - 42);
        }
    }

    /** Questions on the right in the accent, answers on the left in white, as in a chat. */
    private function chat(array $items): void
    {
        $row = 690 / count($items);
        foreach ($items as $i => $item) {
            $y = 466 + $row * $i;
            $question = $row * 0.36;
            $this->canvas->rect(268, $y + 8, 740, $question, $this->colors['accent'], min(18, $question / 2));
            $this->canvas->text($item['label'], 302, $y + 12, 672, $question - 8, 30, $this->bold, $this->onAccent, valign: 'middle');

            $answerTop = $y + $question + 22;
            $height = $row - $question - 36;
            $this->tile('spark', 104, $answerTop + $height / 2, 64);
            $this->canvas->rect(156, $answerTop, 740, $height, '#ffffff', 18);
            $this->canvas->text($item['detail'], 190, $answerTop + 8, 672, $height - 16, 29, $this->regular, $this->colors['ink'], valign: 'middle');
        }
    }

    /** A terminal floor plan with a route past the places named. */
    private function map(array $items): void
    {
        $this->card(72, 466, 936, 690);
        foreach ([[104, 498, 280, 116], [400, 498, 280, 116], [696, 498, 280, 116], [400, 758, 280, 150], [104, 1052, 206, 72], [326, 1052, 206, 72], [548, 1052, 206, 72], [770, 1052, 206, 72]] as [$x, $y, $width, $height]) {
            $this->canvas->rect($x, $y, $width, $height, $this->line, 5);
            $this->canvas->rect($x + 2, $y + 2, $width - 4, $height - 4, $this->page, 3);
        }
        $this->canvas->icon('plane', 540, 833, 72, $this->muted);

        // The route visits them in the order given.
        $order = [[232, 938], [232, 698], [848, 698], [848, 938]];
        $this->canvas->line([[540, 972], ...array_slice($order, 0, count($items))], $this->colors['accent'], 4, 12);
        $this->canvas->circle(540, 972, 14, '#ffffff');
        $this->canvas->circle(540, 972, 5, $this->colors['ink']);

        foreach ($items as $i => $item) {
            [$x, $y] = $order[$i];
            $this->canvas->circle($x, $y, 46, $this->colors['accent']);
            $this->canvas->circle($x, $y, 43, $this->colors['ink']);
            $this->canvas->icon($item['icon'], $x, $y, 42, $this->bright);
            $this->card($x - 124, $y + 52, 248, 48, $this->line, $this->page, false);
            $this->canvas->text($item['label'], $x - 112, $y + 52, 224, 48, 25, $this->bold, '#ffffff', 'center', 'middle');
        }
    }

    /** Two Showdown characters facing each other, as in the game: portraits, health bars and the move that just landed. */
    private function arena(array $fighters, ?string $banner): void
    {
        $gold = '#f6c445';
        $height = 420;
        $width = 0;

        foreach ($fighters as $i => $fighter) {
            $side = $i === 0 ? 'a' : 'b';
            $portrait = self::portrait($fighter['character'], $side);
            $width = (float) getimagesize($portrait)[0] * $height / getimagesize($portrait)[1];
            $x = $i === 0 ? 72 : 1008 - $width;
            $hp = (int) $fighter['hp'];

            $this->canvas->picture($portrait, $x, 486, $height);
            $this->canvas->text($fighter['name'], $x - 20, 922, $width + 40, 48, 36, $this->bold, '#ffffff', 'center', 'middle');

            $this->canvas->rect($x, 984, $width, 22, $this->line, 5);
            if ($hp > 0) {
                $this->canvas->rect($x + 2, 986, max(10, ($width - 4) * $hp / 100), 18, $i === 0 ? $this->colors['accent'] : '#5aa6e0', 3);
            }
            $this->canvas->text($hp > 0 ? "{$hp} HP" : 'K.O.', $x, 1014, $width, 30, 24, $this->bold, $hp > 0 ? $this->muted : '#ef4444', 'center');

            if (filled($fighter['detail'] ?? null)) {
                $this->canvas->text($fighter['detail'], $x - 20, 1054, $width + 40, 70, 25, $this->regular, $this->muted, 'center');
            }
        }

        $gap = 1008 - 72 - 2 * $width;
        $middle = 72 + $width + $gap / 2;
        $this->canvas->text('VS', $middle - 100, 560, 200, 110, 96, $this->bold, $gold, 'center', 'middle');

        if (filled($banner)) {
            $this->canvas->rect($middle - $gap / 2 + 12, 700, $gap - 24, 96, $this->colors['accent'], 6);
            $this->canvas->text(mb_strtoupper($banner), $middle - $gap / 2 + 24, 704, $gap - 48, 88, 32, $this->bold, $this->onAccent, 'center', 'middle');
        }
    }

    /** A bold label with its detail underneath, centred in the box as one block. */
    private function labelled(array $item, float $x, float $y, float $width, float $height): void
    {
        if (blank($item['detail'] ?? null)) {
            $this->canvas->text($item['label'], $x, $y, $width, $height, 32, $this->bold, '#ffffff', valign: 'middle');

            return;
        }

        // Either may run to a second line; it must not be shrunk to stay on one.
        $labelHeight = $this->canvas->widthOf($item['label'], 32, $this->bold) > $width ? 82 : 42;
        $detailHeight = $this->canvas->widthOf($item['detail'], 27, $this->regular) > $width ? 70 : 36;
        $top = $y + max(0, ($height - $labelHeight - $detailHeight - 8) / 2);
        $this->canvas->text($item['label'], $x, $top, $width, $labelHeight, 32, $this->bold, '#ffffff');
        $this->canvas->text($item['detail'], $x, $top + $labelHeight + 8, $width, $detailHeight, 27, $this->regular, $this->muted);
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
        $name = ['ubuntu' => 'Ubuntu', 'inter' => 'Inter', 'noto-sans' => 'NotoSans', 'plus-jakarta-sans' => 'PlusJakartaSans', 'ibm-plex-mono' => 'IBMPlexMono'][$family];

        return resource_path("fonts/{$family}/{$name}-{$weight}.ttf");
    }
}
