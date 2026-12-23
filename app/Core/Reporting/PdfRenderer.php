<?php

namespace App\Core\Reporting;

use Barryvdh\DomPDF\PDF;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Turns a view into a PDF file. Every page receives its number and the total.
 */
final class PdfRenderer
{
    private const FOOTER_SIZE = 8;

    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data, bool $isLandscape = false): string
    {
        File::ensureDirectoryExists(config('dompdf.options.font_cache'));

        $pdf = app(PDF::class)->loadView($view, $data)->setPaper('a4', $isLandscape ? 'landscape' : 'portrait');
        $pdf->render();

        $canvas = $pdf->getDomPDF()->getCanvas();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('helvetica');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 34, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, self::FOOTER_SIZE, [0.33, 0.39, 0.38]);

        return $pdf->output();
    }

    public static function response(string $content, string $name): Response
    {
        return response($content, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($name).'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
