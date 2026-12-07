<?php

namespace App\Services\Bookkeeping;

use Dompdf\Dompdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

/** Turns a Blade view into a downloaded PDF. Dompdf's defaults stay: it fetches nothing remote and runs no PHP in the page. */
class Pdf
{
    /**
     * Options for views set in the brand fonts under resources/fonts.
     *
     * @return array<string, string>
     */
    public static function brandFontOptions(): array
    {
        // Dompdf writes font metrics while rendering; its own folder in vendor/ is not writable by the web server.
        $cache = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($cache);

        return ['chroot' => resource_path('fonts'), 'fontDir' => $cache, 'fontCache' => $cache];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $options
     * @param  string|array<int, int>  $paper
     */
    public function render(string $view, array $data, array $options = [], string|array $paper = 'A4'): Dompdf
    {
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view($view, $data)->render());
        $pdf->setPaper($paper);
        $pdf->render();

        return $pdf;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $options  Dompdf options on top of its defaults
     * @param  string|array<int, int>  $paper  a paper name, or [0, 0, width, height] in points
     */
    public function download(string $view, array $data, string $filename, array $options = [], string|array $paper = 'A4'): Response
    {
        return response($this->render($view, $data, $options, $paper)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
