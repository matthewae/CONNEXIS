<?php

namespace App\Core\Reporting;

use Generator;
use Maatwebsite\Excel\Columns\Column;
use Maatwebsite\Excel\Columns\Date;
use Maatwebsite\Excel\Columns\Decimal;
use Maatwebsite\Excel\Columns\Text;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * Writes a report to an Excel file. The first rows say what it is and that it stays in the company.
 */
final readonly class SheetExport implements FromGenerator, WithColumns, WithCustomStartCell, WithEvents, WithFreezePane, WithTitle
{
    private const HEADING_ROW = 5;

    /** Excel hides digits it does not need, and shows separators as set on the computer of the reader. */
    private const QUANTITY_FORMAT = '#,##0.####';

    private const MONEY_FORMAT = '"Rp"#,##0.00;[Red]-"Rp"#,##0.00';

    public function __construct(
        private ReportSheet $sheet,
        private string $reportTitle,
        private string $subject,
    ) {}

    public function generator(): Generator
    {
        foreach ($this->sheet->rows as $row) {
            yield $row;
        }
    }

    /**
     * @return list<Column>
     */
    public function columns(): array
    {
        return array_map(fn (SheetColumn $column): Column => $this->columnOf($column)->width($column->width), $this->sheet->columns);
    }

    /**
     * Text stays text, also when a name starts with "=" and Excel would take it for a formula.
     */
    private function columnOf(SheetColumn $column): Column
    {
        return match ($column->type) {
            SheetColumnType::Text => Text::make($column->title, $column->key),
            SheetColumnType::Date => Date::make($column->title, $column->key)->nullable(),
            SheetColumnType::Quantity => Decimal::make($column->title, $column->key)->nullable()->format(self::QUANTITY_FORMAT),
            SheetColumnType::Money => Decimal::make($column->title, $column->key)->nullable()->format(self::MONEY_FORMAT),
        };
    }

    public function startCell(): string
    {
        return 'A'.self::HEADING_ROW;
    }

    public function freezePane(): string
    {
        return 'A'.(self::HEADING_ROW + 1);
    }

    public function title(): string
    {
        return ReportVersion::Internal->filePrefix();
    }

    /**
     * @return array<string, callable>
     */
    public function registerEvents(): array
    {
        return [AfterSheet::class => $this->finish(...)];
    }

    private function finish(AfterSheet $event): void
    {
        $sheet = $event->sheet->getDelegate();

        foreach ([$this->reportTitle, ReportPrinter::INTERNAL_MARK, $this->subject] as $index => $line) {
            $sheet->setCellValueExplicit('A'.($index + 1), $line, 's');
        }

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2')->getFont()->setBold(true)->getColor()->setRGB('B3261E');
        $sheet->getStyle(self::HEADING_ROW.':'.self::HEADING_ROW)->getFont()->setBold(true);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(self::HEADING_ROW, self::HEADING_ROW);
        $sheet->getHeaderFooter()->setOddFooter('&L'.ReportPrinter::INTERNAL_MARK.'&RHalaman &P dari &N');
    }
}
