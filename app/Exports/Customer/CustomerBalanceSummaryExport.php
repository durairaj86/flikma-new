<?php

namespace App\Exports\Customer;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Customer balance summary as a sheet to keep or send: a title band, summary cards (customers, opening, invoiced, received;
 * closing, overdue, customers overdue, over the credit limit) and one line per customer with its overdue, credit limit and
 * last payment. Built cell by cell after the (empty) collection, like the customer statement sheet.
 */
class CustomerBalanceSummaryExport implements FromCollection, WithEvents, WithTitle
{
    private const LAST = 'J';

    /** @param array<int, array<string, mixed>> $rows  customer, opening, invoiced, received, closing, overdue, credit_limit, last_payment */
    public function __construct(private array $rows, private array $totals, private array $meta)
    {
    }

    public function title(): string
    {
        return 'Balance summary';
    }

    public function collection()
    {
        return collect();
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => $this->build($event->sheet->getDelegate())];
    }

    private function build(Worksheet $sheet): void
    {
        $m = $this->meta;
        $t = $this->totals;
        $cur = $m['currency'] ?? 'SAR';
        $last = self::LAST;
        $num = '#,##0.00;[Red]-#,##0.00';
        foreach (['A' => 30, 'B' => 11, 'C' => 16, 'D' => 16, 'E' => 17, 'F' => 17, 'G' => 16, 'H' => 16, 'I' => 11, 'J' => 14] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
        $sheet->setShowGridlines(false);
        $fill = fn (string $range, string $rgb) => $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
        $box = fn (string $range, string $rgb = 'CBD5E1') => $sheet->getStyle($range)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB($rgb);

        // ── title band ──
        $sheet->setCellValue('A1', $m['company'] ?? '');
        $sheet->setCellValue('A2', 'CUSTOMER BALANCE SUMMARY');
        $sheet->setCellValue('A3', 'Period: ' . Carbon::parse($m['start_date'])->format('d-m-Y') . '  to  ' . Carbon::parse($m['end_date'])->format('d-m-Y')
            . "     |     Currency: $cur     |     Generated: " . now()->format('d-m-Y H:i'));
        foreach ([1, 2, 3] as $r) {
            $sheet->mergeCells("A$r:$last$r");
        }
        $fill("A1:{$last}3", '0F4C81');
        $sheet->getStyle("A1:{$last}3")->getFont()->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(15);
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A3')->getFont()->setSize(9);
        $sheet->getStyle("A1:{$last}3")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setIndent(1);
        $sheet->getRowDimension(1)->setRowHeight(26);

        // ── figures behind the cards ──
        $rows = collect($this->rows);
        $overdueCustomers = $rows->filter(fn ($r) => (float) $r['overdue'] > 0)->count();
        $overLimit = $rows->filter(fn ($r) => (float) $r['credit_limit'] > 0 && (float) $r['closing'] > (float) $r['credit_limit'])->count();
        $overduePct = (float) $t['closing'] > 0 ? round((float) $t['overdue'] / (float) $t['closing'] * 100) . '% of closing' : '';

        $cards = [
            [
                ['CUSTOMERS', $rows->count(), 'F1F5F9', '334155', 'with a balance or movement'],
                ['OPENING BALANCE', (float) $t['opening'], 'F1F5F9', '334155', 'brought forward'],
                ['INVOICED', (float) $t['invoiced'], 'FEF2F2', '991B1B', 'in the period'],
                ['RECEIVED / ADJUSTED', (float) $t['received'], 'F0FDF4', '166534', 'receipts and credit notes'],
            ],
            [
                ['CLOSING BALANCE', (float) $t['closing'], 'E0F2FE', '075985', 'owed at period end'],
                ['OVERDUE', (float) $t['overdue'], 'FEF2F2', '991B1B', $overduePct],
                ['CUSTOMERS OVERDUE', $overdueCustomers, 'FFF7ED', '9A3412', 'of ' . $rows->count()],
                ['OVER CREDIT LIMIT', $overLimit, 'FFFBEB', '92400E', 'closing above the limit'],
            ],
        ];
        $pairs = [['A', 'B'], ['C', 'D'], ['E', 'F'], ['G', 'J']];
        $top = 5;
        foreach ($cards as $cardRow) {
            foreach ($cardRow as $i => [$label, $value, $bg, $fg, $note]) {
                [$c1, $c2] = $pairs[$i];
                $sheet->setCellValue("{$c1}$top", $label);
                $sheet->setCellValue("{$c1}" . ($top + 1), $value);
                $sheet->setCellValue("{$c1}" . ($top + 2), $note);
                foreach ([0, 1, 2] as $d) {
                    if ($c1 !== $c2) {
                        $sheet->mergeCells("{$c1}" . ($top + $d) . ":{$c2}" . ($top + $d));
                    }
                }
                $range = "{$c1}$top:{$c2}" . ($top + 2);
                $fill($range, $bg);
                $box($range, $fg);
                $sheet->getStyle($range)->getFont()->getColor()->setRGB($fg);
                $sheet->getStyle("{$c1}$top")->getFont()->setBold(true)->setSize(8);
                $sheet->getStyle("{$c1}" . ($top + 1))->getFont()->setBold(true)->setSize(15);
                $sheet->getStyle("{$c1}" . ($top + 2))->getFont()->setSize(8)->setItalic(true);
                $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
                if (is_float($value)) {
                    $sheet->getStyle("{$c1}" . ($top + 1))->getNumberFormat()->setFormatCode($num);
                }
            }
            $sheet->getRowDimension($top + 1)->setRowHeight(24);
            $top += 4;
        }
        // $top is 13

        // ── customers ──
        $sheet->setCellValue('A13', 'CUSTOMER BALANCES');
        $sheet->mergeCells("A13:{$last}13");
        $sheet->getStyle('A13')->getFont()->setBold(true)->setSize(9)->getColor()->setRGB('0F4C81');
        $headRow = 14;
        foreach (['Customer', 'Code', 'Opening balance', 'Invoiced', 'Received / adjusted', 'Closing balance', 'Overdue', 'Credit limit', 'Credit used', 'Last payment'] as $i => $h) {
            $sheet->setCellValue(chr(65 + $i) . $headRow, $h);
        }
        $sheet->getStyle("A$headRow:$last$headRow")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $fill("A$headRow:$last$headRow", '0369A1');
        $sheet->getStyle("A$headRow:$last$headRow")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true)->setIndent(1);
        $sheet->getStyle("C$headRow:{$last}$headRow")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getRowDimension($headRow)->setRowHeight(30);

        $row = $headRow;
        foreach ($this->rows as $i => $r) {
            $row++;
            $limit = (float) $r['credit_limit'];
            $sheet->setCellValue("A$row", $r['customer']->name_en);
            $sheet->setCellValueExplicit("B$row", (string) $r['customer']->row_no, DataType::TYPE_STRING);
            $sheet->setCellValue("C$row", (float) $r['opening']);
            $sheet->setCellValue("D$row", (float) $r['invoiced'] ?: null);
            $sheet->setCellValue("E$row", (float) $r['received'] ?: null);
            $sheet->setCellValue("F$row", (float) $r['closing']);
            $sheet->setCellValue("G$row", (float) $r['overdue'] ?: null);
            $sheet->setCellValue("H$row", $limit > 0 ? $limit : null);
            $sheet->setCellValue("I$row", $limit > 0 ? max((float) $r['closing'], 0) / $limit : null);
            $sheet->setCellValue("J$row", $r['last_payment'] ?? '');
            if ($i % 2 === 1) {
                $fill("A$row:$last$row", 'F8FAFC');
            }
            $sheet->getStyle("D$row")->getFont()->getColor()->setRGB('991B1B');
            $sheet->getStyle("E$row")->getFont()->getColor()->setRGB('166534');
            $sheet->getStyle("G$row")->getFont()->getColor()->setRGB('B91C1C');
            $sheet->getStyle("F$row")->getFont()->setBold(true);
            if ($limit > 0 && (float) $r['closing'] > $limit) {
                $sheet->getStyle("I$row")->getFont()->setBold(true)->getColor()->setRGB('DC2626');
            }
        }
        $lastRow = $row;
        if ($lastRow === $headRow) {
            $row++;
            $sheet->setCellValue("A$row", 'No customer balances found for this period.');
            $sheet->mergeCells("A$row:$last$row");
            $sheet->getStyle("A$row")->getFont()->setItalic(true)->getColor()->setRGB('64748B');
            $lastRow = $row;
        }
        $row++;
        $sheet->setCellValue("A$row", 'TOTAL (' . $rows->count() . ' customers)');
        $sheet->setCellValue("C$row", (float) $t['opening']);
        $sheet->setCellValue("D$row", (float) $t['invoiced']);
        $sheet->setCellValue("E$row", (float) $t['received']);
        $sheet->setCellValue("F$row", (float) $t['closing']);
        $sheet->setCellValue("G$row", (float) $t['overdue']);
        $fill("A$row:$last$row", 'DBEAFE');
        $sheet->getStyle("A$row:$last$row")->getFont()->setBold(true)->setSize(11);
        $sheet->getStyle("A$row:$last$row")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB('0369A1');
        $totalRow = $row;

        $sheet->getStyle("C" . ($headRow + 1) . ":H$totalRow")->getNumberFormat()->setFormatCode($num);
        $sheet->getStyle("I" . ($headRow + 1) . ":I$totalRow")->getNumberFormat()->setFormatCode('0%');
        $sheet->getStyle("C" . ($headRow + 1) . ":{$last}$totalRow")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("A" . ($headRow + 1) . ":{$last}$totalRow")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getStyle("A" . ($headRow + 1) . ":B$totalRow")->getAlignment()->setIndent(1);
        $sheet->getStyle("A$headRow:$last$lastRow")->getBorders()->getInside()->setBorderStyle(Border::BORDER_HAIR)->getColor()->setRGB('CBD5E1');
        $sheet->getStyle("A$headRow:$last$totalRow")->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('0369A1');

        // ── signatures ──
        $row += 3;
        foreach ([['A', 'B', 'Prepared by'], ['D', 'F', 'Verified by'], ['H', $last, 'Approved by']] as [$c1, $c2, $text]) {
            $sheet->setCellValue("{$c1}$row", $text);
            $sheet->mergeCells("{$c1}$row:{$c2}$row");
            $sheet->getStyle("{$c1}$row:{$c2}$row")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('94A3B8');
            $sheet->getStyle("{$c1}$row")->getFont()->setSize(9)->getColor()->setRGB('64748B');
            $sheet->getStyle("{$c1}$row")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $row += 2;
        $sheet->setCellValue("A$row", 'This is a system generated report. Balances are in the company currency, from the books (approved documents only).');
        $sheet->mergeCells("A$row:$last$row");
        $sheet->getStyle("A$row")->getFont()->setSize(8)->setItalic(true)->getColor()->setRGB('64748B');

        $sheet->setAutoFilter("A$headRow:$last$lastRow");
        $sheet->freezePane('A' . ($headRow + 1));
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headRow, $headRow);
        $sheet->getSheetView()->setZoomScale(90);
        $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.5);
    }
}
