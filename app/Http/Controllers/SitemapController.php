<?php

namespace App\Http\Controllers;

use App\Models\BookingType;
use Illuminate\Http\Response;

/**
 * The public sitemap: the landing page, the login page, the privacy page and every active Pointy booking page.
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = [
            ['loc' => url('/'), 'priority' => '1.0'],
            ['loc' => route('login'), 'priority' => '0.3'],
            ['loc' => route('privacy'), 'priority' => '0.3'],
        ];

        foreach (BookingType::where('is_active', true)->orderBy('slug')->get() as $type) {
            $urls[] = ['loc' => route('pointy.show', $type->slug), 'priority' => '0.8', 'lastmod' => $type->updated_at?->toDateString()];
        }

        return response()->view('sitemap', ['urls' => $urls])->header('Content-Type', 'application/xml');
    }
}
