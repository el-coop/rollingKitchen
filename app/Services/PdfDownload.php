<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Helpers;
use Illuminate\Support\Str;

class PdfDownload {

    public static function make(Dompdf $pdf, $name) {
        $filename = str_replace(["\n", "'"], '', basename($name, '.pdf')) . '.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => Str::after(Helpers::buildContentDispositionHeader('attachment', $filename), 'Content-Disposition: '),
        ]);
    }
}
