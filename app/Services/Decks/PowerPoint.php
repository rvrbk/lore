<?php

namespace App\Services\Decks;

use App\Models\Deck;
use App\Support\PdfStyle;
use App\Support\SlideRenderer;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpPresentation\DocumentLayout;
use PhpOffice\PhpPresentation\IOFactory;
use PhpOffice\PhpPresentation\PhpPresentation;
use PhpOffice\PhpPresentation\Shape\Drawing\File as Picture;
use PhpOffice\PhpPresentation\Shape\RichText;
use PhpOffice\PhpPresentation\Slide;
use PhpOffice\PhpPresentation\Slide\Background\Color as Background;
use PhpOffice\PhpPresentation\Style\Bullet;
use PhpOffice\PhpPresentation\Style\Color;
use PhpOffice\PhpPresentation\Style\Fill;

/**
 * An editable .pptx of a deck, drawn from the same rendered HTML as the web slides. It resembles them
 * without matching them: heights are estimated and text that does not fit is not shrunk.
 */
class PowerPoint
{
    /** The 16:9 canvas, in pixels. */
    private const WIDTH = 960;

    private const HEIGHT = 540;

    private const MARGIN = 56;

    private const FONTS = ['ubuntu' => 'Ubuntu', 'noto-sans' => 'Noto Sans', 'plus-jakarta-sans' => 'Plus Jakarta Sans', 'ibm-plex-mono' => 'IBM Plex Mono'];

    private PdfStyle $style;

    /** @var array<int, string> converted pictures to remove once the file is written */
    private array $temporary = [];

    /** @return string path of a temporary .pptx */
    public function build(Deck $deck): string
    {
        $this->style = $deck->style;
        $presentation = new PhpPresentation;
        $presentation->getLayout()->setDocumentLayout(DocumentLayout::LAYOUT_SCREEN_16X9);

        $slides = SlideRenderer::render($deck) ?: [['layout' => 'text', 'intro' => '<p>This deck has no slides yet.</p>', 'sections' => []]];
        foreach ($slides as $index => $data) {
            $this->slide($index === 0 ? $presentation->getActiveSlide() : $presentation->createSlide(), $data);
        }

        $path = tempnam(sys_get_temp_dir(), 'lore-deck-');
        IOFactory::createWriter($presentation, 'PowerPoint2007')->save($path);
        array_map(unlink(...), $this->temporary);
        $this->temporary = [];

        return $path;
    }

    /** @param  array{layout: string, intro: string, sections: array<int, string>}  $data */
    private function slide(Slide $slide, array $data): void
    {
        $color = $this->style->colors();
        $layout = $data['layout'];
        [$background, $ink] = match ($layout) {
            'cover' => [$color['band'], $this->style->onBand()],
            'statement' => [$color['accent'], $this->style->onAccent()],
            default => ['#ffffff', $color['ink']],
        };
        $fill = new Background;
        $fill->setColor($this->color($background));
        $slide->setBackground($fill);

        $width = self::WIDTH - 2 * self::MARGIN;
        if ($layout === 'cover') {
            $this->brand($slide, self::MARGIN, self::MARGIN, 52, $ink);
            $this->flow($slide, $this->blocks($data['intro']), self::MARGIN, 220, $width, $ink, 1.4);
            $this->address($slide, $ink);

            return;
        }

        $bottom = $this->flow($slide, $this->blocks($data['intro']), self::MARGIN, $layout === 'statement' ? 150 : 48, $width, $ink, $layout === 'statement' ? 1.15 : 1.0);

        $perRow = $layout === 'columns' ? 2 : 4;
        $y = $bottom + 16;
        foreach (array_chunk($data['sections'], $perRow) as $row) {
            $column = intdiv($width - 16 * (count($row) - 1), count($row));
            $lowest = $y;
            foreach ($row as $i => $section) {
                $x = self::MARGIN + $i * ($column + 16);
                $bar = $slide->createRichTextShape()->setOffsetX($x)->setOffsetY($y)->setWidth($column)->setHeight(5);
                $bar->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor($this->color($color['accent']));
                $blocks = $this->blocks($section);
                if ($layout === 'steps') {
                    array_unshift($blocks, ['type' => 'heading', 'level' => 2, 'runs' => [['text' => (string) ($i + 1)]]]);
                }
                $lowest = max($lowest, $this->flow($slide, $blocks, $x, $y + 12, $column, $ink, 0.85));
            }
            $y = $lowest + 16;
        }

        if ($layout !== 'statement') {
            $edge = $slide->createRichTextShape()->setOffsetX(0)->setOffsetY(0)->setWidth(12)->setHeight(self::HEIGHT);
            $edge->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor($this->color($color['accent']));
        }
        $this->brand($slide, self::MARGIN, self::HEIGHT - 40, 20, $ink);
    }

    /**
     * Place blocks under each other.
     *
     * @param  array<int, array<string, mixed>>  $blocks
     * @return int the y position below the last block
     */
    private function flow(Slide $slide, array $blocks, int $x, int $y, int $width, string $ink, float $scale): int
    {
        foreach ($blocks as $block) {
            $y = match ($block['type']) {
                'image' => $this->picture($slide, $block['path'], $x, $y, $width, 200),
                'table' => $this->table($slide, $block['rows'], $x, $y, $width, $ink),
                default => $this->text($slide, $block, $x, $y, $width, $ink, $scale),
            } + 8;
        }

        return $y;
    }

    /** @param  array<string, mixed>  $block */
    private function text(Slide $slide, array $block, int $x, int $y, int $width, string $ink, float $scale): int
    {
        $heading = $block['type'] === 'heading';
        $size = (int) round(match (true) {
            $heading => [1 => 40, 2 => 32, 3 => 20][$block['level']] ?? 18,
            $block['type'] === 'code' => 13,
            default => 17,
        } * $scale);
        $items = $block['type'] === 'list' ? $block['items'] : [$block['runs']];
        $font = self::FONTS[$this->style->fonts()[$heading ? 'heading' : 'body']];
        $font = $block['type'] === 'code' ? 'Courier New' : $font;

        $lineHeight = (int) ceil($size * 1.75);
        $perLine = max(1, (int) floor($width / ($size * 0.7)));
        $lines = 0;
        foreach ($items as $runs) {
            foreach (explode("\n", implode('', array_column($runs, 'text'))) as $line) {
                $lines += max(1, (int) ceil(mb_strlen($line) / $perLine));
            }
        }
        $height = $lines * $lineHeight + 8;

        $shape = $slide->createRichTextShape()->setOffsetX($x)->setOffsetY($y)->setWidth($width)->setHeight($height);
        $shape->setAutoFit(RichText::AUTOFIT_NOAUTOFIT);
        foreach ($items as $index => $runs) {
            $paragraph = $index === 0 ? $shape->getActiveParagraph() : $shape->createParagraph();
            if ($block['type'] === 'list') {
                $paragraph->getAlignment()->setMarginLeft(18)->setIndent(-18);
                $bullet = $paragraph->getBulletStyle()->setBulletColor($this->color($ink));
                $block['ordered']
                    ? $bullet->setBulletType(Bullet::TYPE_NUMERIC)->setBulletNumericStyle(Bullet::NUMERIC_ARABICPERIOD)->setBulletNumericStartAt(1)
                    : $bullet->setBulletType(Bullet::TYPE_BULLET)->setBulletChar('•');
            }
            foreach ($runs as $run) {
                foreach (explode("\n", $run['text']) as $n => $line) {
                    if ($n > 0) {
                        $paragraph->createBreak();
                    }
                    if ($line === '') {
                        continue;
                    }
                    $element = $paragraph->createTextRun($line);
                    $element->getFont()->setName($font)->setSize($size)->setColor($this->color($ink))
                        ->setBold($heading || ! empty($run['bold']))->setItalic(! empty($run['italic']));
                    if (! empty($run['link'])) {
                        // Without this PowerPoint paints links blue, which cannot be read on the dark bands.
                        $element->getHyperlink()->setUrl($run['link'])->setIsTextColorUsed(true);
                    }
                }
            }
        }

        return $y + $height;
    }

    /** @param  array<int, array<int, array<int, array<string, mixed>>>>  $rows */
    private function table(Slide $slide, array $rows, int $x, int $y, int $width, string $ink): int
    {
        $columns = max(array_map('count', $rows));
        $table = $slide->createTableShape($columns);
        $table->setOffsetX($x)->setOffsetY($y)->setWidth($width);
        foreach ($rows as $index => $cells) {
            $row = $table->createRow();
            $row->setHeight(28);
            for ($i = 0; $i < $columns; $i++) {
                $cell = $row->nextCell();
                $cell->setWidth(intdiv($width, $columns));
                $text = implode('', array_column($cells[$i] ?? [], 'text'));
                $cell->createTextRun($text === '' ? ' ' : $text)->getFont()->setSize(12)->setBold($index === 0)->setColor($this->color($ink));
            }
        }

        return $y + 28 * count($rows);
    }

    private function picture(Slide $slide, string $path, int $x, int $y, int $width, int $maxHeight): int
    {
        $size = @getimagesize($path);
        if (! $size || ($size['mime'] === 'image/webp' && ! function_exists('imagecreatefromwebp'))) {
            return $y;
        }
        // Older PowerPoint cannot show WebP.
        if ($size['mime'] === 'image/webp') {
            // GD cannot decode every WebP (animated ones, for instance); such a picture is left out.
            $image = rescue(fn () => imagecreatefromwebp($path), false, false);
            if ($image === false) {
                return $y;
            }
            $png = tempnam(sys_get_temp_dir(), 'lore-img-');
            rename($png, $png .= '.png');
            imagepng($image, $png);
            $this->temporary[] = $png;
            $path = $png;
        }

        $scale = min($width / $size[0], $maxHeight / $size[1], 1);
        $picture = new Picture;
        $picture->setPath($path);
        $picture->setResizeProportional(false);
        $picture->setWidth(max(1, (int) ($size[0] * $scale)))->setHeight(max(1, (int) ($size[1] * $scale)))->setOffsetX($x)->setOffsetY($y);
        $slide->addShape($picture);

        return $y + $picture->getHeight();
    }

    private function brand(Slide $slide, int $x, int $y, int $height, string $ink): void
    {
        $path = resource_path("images/pdf/{$this->style->value}.png");
        $size = getimagesize($path);
        $width = (int) round($size[0] * $height / $size[1]);
        // The verbeek.ug and Lore logos are white, so they sit on their own band colour.
        $band = $slide->createRichTextShape()->setOffsetX($x - 6)->setOffsetY($y - 4)->setWidth($width + 12)->setHeight($height + 8);
        $band->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor($this->color($this->style->colors()['band']));
        $this->picture($slide, $path, $x, $y, $width, $height);

        if ($this->style->wordmark()) {
            $name = $slide->createRichTextShape()->setOffsetX($x + $width + 8)->setOffsetY($y - 4)->setWidth(240)->setHeight($height + 8);
            $name->createTextRun($this->style->wordmark())->getFont()->setBold(true)->setSize((int) ($height * 0.45))->setColor($this->color($ink));
        }
    }

    /** Plain text: PowerPoint paints hyperlinks in its own blue, which cannot be read on the dark bands. */
    private function address(Slide $slide, string $ink): void
    {
        $shape = $slide->createRichTextShape()->setOffsetX(self::MARGIN)->setOffsetY(self::HEIGHT - 56)->setWidth(400)->setHeight(32);
        $shape->createTextRun($this->style->domain())->getFont()->setSize(14)->setColor($this->color($ink));
    }

    private function color(string $hex): Color
    {
        return new Color('FF'.strtoupper(ltrim($hex, '#')));
    }

    /**
     * Rendered slide HTML as a flat list of blocks.
     *
     * @return array<int, array<string, mixed>>
     */
    private function blocks(string $html): array
    {
        // Control characters are not allowed in XML and would leave a file PowerPoint cannot open.
        $html = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $html);
        if (trim($html) === '') {
            return [];
        }
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return $this->walk($document->getElementsByTagName('body')->item(0));
    }

    /** @return array<int, array<string, mixed>> */
    private function walk(DOMNode $parent): array
    {
        $blocks = [];
        foreach ($parent->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $tag = $node->nodeName;
            if (preg_match('/\Ah([1-6])\z/', $tag, $match) === 1) {
                $blocks[] = ['type' => 'heading', 'level' => (int) $match[1], 'runs' => $this->runs($node)];
            } elseif ($tag === 'ul' || $tag === 'ol') {
                $items = [];
                foreach ($node->getElementsByTagName('li') as $item) {
                    $items[] = $this->runs($item);
                }
                $blocks[] = ['type' => 'list', 'ordered' => $tag === 'ol', 'items' => $items];
            } elseif ($tag === 'table') {
                $rows = [];
                foreach ($node->getElementsByTagName('tr') as $row) {
                    $cells = [];
                    foreach ($row->childNodes as $cell) {
                        if ($cell instanceof DOMElement) {
                            $cells[] = $this->runs($cell);
                        }
                    }
                    $rows[] = $cells;
                }
                $blocks[] = ['type' => 'table', 'rows' => $rows];
            } elseif ($tag === 'pre') {
                $blocks[] = ['type' => 'code', 'runs' => [['text' => rtrim($node->textContent)]]];
            } elseif ($tag === 'blockquote') {
                array_push($blocks, ...$this->walk($node));
            } elseif ($tag === 'p') {
                $runs = $this->runs($node);
                if (trim(implode('', array_column($runs, 'text'))) !== '') {
                    $blocks[] = ['type' => 'paragraph', 'runs' => $runs];
                }
            }
            if (in_array($tag, ['p', 'ul', 'ol', 'table'], true) || str_starts_with($tag, 'h')) {
                foreach ($node->getElementsByTagName('img') as $image) {
                    if ($path = $this->upload($image->getAttribute('src'))) {
                        $blocks[] = ['type' => 'image', 'path' => $path];
                    }
                }
            }
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $format
     * @return array<int, array<string, mixed>>
     */
    private function runs(DOMNode $node, array $format = []): array
    {
        $runs = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                // Nested lists are listed as items of their own.
                if (in_array($child->nodeName, ['ul', 'ol'], true)) {
                    continue;
                }
                if ($child->nodeName === 'input') {
                    $runs[] = ['text' => $child->hasAttribute('checked') ? '☑' : '☐'] + $format;

                    continue;
                }
                $href = $child->getAttribute('href');
                array_push($runs, ...$this->runs($child, array_merge($format, array_filter([
                    'bold' => $child->nodeName === 'strong',
                    'italic' => $child->nodeName === 'em',
                    'link' => preg_match('/\A(https?:|mailto:)/', $href) === 1 ? $href : null,
                ]))));
            } else {
                $runs[] = ['text' => str_replace("\n", ' ', $child->textContent)] + $format;
            }
        }

        return $runs;
    }

    /** The local file behind a Lore upload; any other image is left out, so nothing is ever fetched. */
    private function upload(string $src): ?string
    {
        if (preg_match('/\/uploads\/([a-z0-9][a-z0-9._-]*)\z/', $src, $match) !== 1) {
            return null;
        }
        $disk = Storage::disk('local');

        return $disk->exists('uploads/'.$match[1]) ? $disk->path('uploads/'.$match[1]) : null;
    }
}
