<?php

namespace App\Support;

use App\Models\Deck;
use App\Models\DeckSlide;
use App\Models\Page;

/** Turns a deck's slides into rendered HTML, for the web view and the PowerPoint export alike. */
class SlideRenderer
{
    public const LAYOUTS = ['text', 'cover', 'statement', 'cards', 'steps', 'columns', 'gallery'];

    /** The layouts that put each "###" block side by side; the others keep subheadings in the running text. */
    public const SECTIONED = ['cards', 'steps', 'columns', 'gallery'];

    /**
     * @return array<int, array{layout: string, intro: string, sections: array<int, string>}>
     */
    public static function render(Deck $deck): array
    {
        return $deck->slides()->with('entry')->get()->map(self::slide(...))->all();
    }

    /**
     * @return array{layout: string, intro: string, sections: array<int, string>}
     */
    private static function slide(DeckSlide $slide): array
    {
        $markdown = self::normalise($slide->body);
        if ($slide->entry) {
            $entry = self::normalise($slide->entry->body);
            if (preg_match('/\A##?[ \t]/', $entry) !== 1) {
                $entry = "## {$slide->entry->title}\n\n{$entry}";
            }
            $markdown = trim($entry."\n\n".$markdown);
        }

        $parts = in_array($slide->layout, self::SECTIONED, true) ? self::sections($markdown) : [$markdown];
        $html = fn (string $part) => Page::render($part);

        return ['layout' => $slide->layout, 'intro' => $html(array_shift($parts)), 'sections' => array_map($html, $parts)];
    }

    private static function normalise(?string $markdown): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $markdown ?? ''));
    }

    /**
     * Split before every "###" heading that is not inside a code fence. Only a bare fence closes one.
     *
     * @return array<int, string> the first part is what precedes the first heading
     */
    private static function sections(string $markdown): array
    {
        $parts = [[]];
        $fence = null;
        foreach (explode("\n", $markdown) as $line) {
            if (preg_match('/\A {0,3}(`{3,}|~{3,})(.*)\z/', $line, $match) === 1) {
                if ($fence === null) {
                    $fence = $match[1];
                } elseif (str_starts_with($match[1], $fence) && trim($match[2]) === '') {
                    $fence = null;
                }
            } elseif ($fence === null && preg_match('/\A###[ \t]/', $line) === 1) {
                $parts[] = [];
            }
            $parts[array_key_last($parts)][] = $line;
        }

        return array_map(fn (array $lines) => implode("\n", $lines), $parts);
    }
}
