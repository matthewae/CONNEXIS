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

    private const GREY = [0.33, 0.39, 0.38];

    private const RED = [0.7, 0.15, 0.12];

    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     * @param  string  $footer  text at the bottom left of every page
     */
    public function render(string $view, array $data, bool $isLandscape = false, string $footer = '', bool $isWarning = false): string
    {
        File::ensureDirectoryExists(config('dompdf.options.font_cache'));

        $pdf = app(PDF::class)->loadView($view, $data)->setPaper('a4', $isLandscape ? 'landscape' : 'portrait');
        $pdf->render();

        $canvas = $pdf->getDomPDF()->getCanvas();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('helvetica');
        $height = $canvas->get_height() - 34;
        $canvas->page_text($canvas->get_width() - 110, $height, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, self::FOOTER_SIZE, self::GREY);

        if ($footer !== '') {
            $canvas->page_text(42, $height, $footer, $font, self::FOOTER_SIZE, $isWarning ? self::RED : self::GREY);
        }

        return $pdf->output();
    }

    /**
     * @param  string  $name  may hold a document number, whose slashes become dashes
     */
    public static function response(string $content, string $name): Response
    {
        return self::file($content, Str::slug(str_replace('/', '-', $name)).'.pdf');
    }

    /**
     * @param  string  $fileName  letters, digits, dashes, and underscores, with the extension
     */
    public static function file(string $content, string $fileName): Response
    {
        return response($content, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$fileName}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
