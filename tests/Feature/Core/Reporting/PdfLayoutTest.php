<?php

namespace Tests\Feature\Core\Reporting;

use Barryvdh\DomPDF\PDF;
use Illuminate\Support\Facades\Blade;
use Tests\ReadsPdf;
use Tests\TestCase;

class PdfLayoutTest extends TestCase
{
    use ReadsPdf;

    public function test_the_head_of_a_table_is_never_alone_at_the_bottom_of_a_page(): void
    {
        // Wherever the table starts on the page, also right at the end of it.
        foreach (range(560, 660, 10) as $height) {
            $html = Blade::render(<<<'BLADE'
                @extends('pdf.layout', ['title' => 'Uji'])
                @section('content')
                    <div style="height: {{ $height }}pt"></div>
                    <h2>Pembayaran</h2>
                    <table><thead><tr><th>Kolom</th></tr></thead><tbody><tr><td>Pertama</td></tr><tr><td>Kedua</td></tr></tbody></table>
                @endsection
                BLADE, ['height' => $height]);

            $pages = array_values(array_filter($this->pagesOf(app(PDF::class)->loadHTML($html)->output()), fn (string $page): bool => str_contains($page, 'Pembayaran')));

            $this->assertCount(1, $pages);
            $this->assertStringContainsString('Kolom', $pages[0], "Table at {$height} pt");
            $this->assertStringContainsString('Pertama', $pages[0], "Table at {$height} pt");
        }
    }

    /**
     * @return list<string>
     */
    private function pagesOf(string $pdf): array
    {
        return array_map($this->textOf(...), preg_split('/(?<=endstream)/', $pdf) ?: []);
    }
}
