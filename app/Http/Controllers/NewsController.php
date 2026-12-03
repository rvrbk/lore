<?php

namespace App\Http\Controllers;

use App\Services\NewsHeadlines;
use Illuminate\Http\JsonResponse;

class NewsController extends Controller
{
    /**
     * Ticker lines: the public feeds' headlines (several world, tech and science sources) and recent UFO sighting news mixed together, one lane per source and without repeats. The personal news nwsfd pushes is not shown.
     */
    public function __invoke(NewsHeadlines $fallback): JsonResponse
    {
        $headlines = collect($fallback->latest())->map(fn (string $text) => ['kind' => 'headline', 'tag' => null, 'text' => $text]);
        $world = collect($fallback->world())->map(fn (string $text) => ['kind' => 'headline', 'tag' => null, 'text' => $text]);
        $tech = collect($fallback->tech())->map(fn (string $text) => ['kind' => 'news', 'tag' => 'Tech', 'text' => $text]);
        $ufo = collect($fallback->ufo())->map(fn (string $text) => ['kind' => 'news', 'tag' => 'UFO', 'text' => $text]);
        $extras = collect($fallback->extras())->map(fn (array $feed) => collect($feed['headlines'])->map(fn (string $text) => ['kind' => $feed['tag'] === null ? 'headline' : 'news', 'tag' => $feed['tag'], 'text' => $text]));

        $lanes = collect([$headlines, $tech, $world, $ufo])->concat($extras);

        $mixed = [];
        $seen = [];
        foreach (range(0, max(0, $lanes->max(fn ($lane) => $lane->count()) - 1)) as $index) {
            foreach ($lanes as $lane) {
                $line = $lane->get($index);
                if ($line !== null && ! isset($seen[mb_strtolower($line['text'])])) {
                    $seen[mb_strtolower($line['text'])] = true;
                    $mixed[] = $line;
                }
            }
        }

        return response()->json(['items' => $mixed]);
    }
}
