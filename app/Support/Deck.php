<?php

namespace App\Support;

use App\Models\Page;

/**
 * A page read as slides. The first line is "deck: <style>", a line holding only "---" starts a new
 * slide, and a slide may open with "layout:" and "include:" settings.
 */
class Deck
{
    public const LAYOUTS = ['text', 'cover', 'statement', 'cards', 'steps', 'columns', 'gallery'];

    /** The layouts that put each "###" block side by side; the others keep subheadings in the running text. */
    private const SECTIONED = ['cards', 'steps', 'columns', 'gallery'];

    private function __construct(private readonly Page $page, public readonly PdfStyle $style, private readonly string $source) {}

    public static function from(Page $page): ?self
    {
        $body = str_replace(["\r\n", "\r"], "\n", $page->body ?? '');
        if (preg_match('/\Adeck:[ \t]*([^\n]*)(?:\n|\z)/', $body, $match) !== 1) {
            return null;
        }

        return new self($page, PdfStyle::tryFrom(trim($match[1])) ?? PdfStyle::VerbeekUg, substr($body, strlen($match[0])));
    }

    /**
     * @return array<int, array{layout: string, intro: string, sections: array<int, string>}>
     */
    public function slides(): array
    {
        $chunks = array_filter($this->split($this->source, '/\A---[ \t]*\z/', false), fn (string $chunk) => trim($chunk) !== '');

        return array_values(array_map($this->slide(...), $chunks));
    }

    /**
     * @return array{layout: string, intro: string, sections: array<int, string>}
     */
    private function slide(string $chunk): array
    {
        $settings = [];
        $lines = explode("\n", $chunk);
        while ($lines !== []) {
            if (preg_match('/\A(layout|include):\s*(.+)\z/', $lines[0], $match) === 1) {
                $settings[$match[1]] = trim($match[2]);
            } elseif (trim($lines[0]) !== '') {
                break;
            }
            array_shift($lines);
        }

        $markdown = implode("\n", $lines);
        if (isset($settings['include'])) {
            $markdown = $this->included($settings['include'])."\n\n".$markdown;
        }

        $layout = $settings['layout'] ?? 'text';
        $layout = in_array($layout, self::LAYOUTS, true) ? $layout : 'text';
        $parts = in_array($layout, self::SECTIONED, true) ? $this->split($markdown, '/\A###[ \t]/', true) : [$markdown];
        $html = fn (string $part) => Page::render($part, $this->page->space);

        return [
            'layout' => $layout,
            'intro' => $html(array_shift($parts)),
            'sections' => array_map($html, $parts),
        ];
    }

    private function included(string $title): string
    {
        $found = Page::whereRaw('lower(title) = ?', [mb_strtolower($title)])->orderBy('id')->get()
            ->sortBy(fn (Page $page) => $page->space_id === $this->page->space_id ? 0 : 1)
            ->first();
        if (! $found) {
            return "**Missing page: {$title}**";
        }

        $body = str_replace(["\r\n", "\r"], "\n", $found->body ?? '');
        $body = trim(preg_replace('/\Adeck:[^\n]*(\n|\z)/', '', $body));

        return preg_match('/\A##?[ \t]/', $body) === 1 ? $body : "## {$found->title}\n\n{$body}";
    }

    /**
     * Split at lines matching the pattern, ignoring lines inside code fences.
     *
     * @param  bool  $keep  whether the matching line opens the next part or is dropped
     * @return array<int, string> the first part is what precedes the first match
     */
    private function split(string $markdown, string $pattern, bool $keep): array
    {
        $parts = [[]];
        $fence = null;
        foreach (explode("\n", $markdown) as $line) {
            if (preg_match('/\A {0,3}(`{3,}|~{3,})/', $line, $match) === 1) {
                if ($fence === null) {
                    $fence = $match[1];
                } elseif (str_starts_with($match[1], $fence)) {
                    $fence = null;
                }
            } elseif ($fence === null && preg_match($pattern, $line) === 1) {
                $parts[] = $keep ? [$line] : [];

                continue;
            }
            $parts[array_key_last($parts)][] = $line;
        }

        return array_map(fn (array $lines) => implode("\n", $lines), $parts);
    }
}
