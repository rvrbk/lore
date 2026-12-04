<?php

namespace App\Services\Bookkeeping;

use Dompdf\Dompdf;
use Illuminate\Http\Response;

/** Turns a Blade view into a downloaded PDF. Dompdf's defaults stay: it fetches nothing remote and runs no PHP in the page. */
class Pdf
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $options  Dompdf options on top of its defaults
     */
    public function download(string $view, array $data, string $filename, array $options = []): Response
    {
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view($view, $data)->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
