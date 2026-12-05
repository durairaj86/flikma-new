<?php

namespace App\Exports\Customer;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Customer statement as a sheet to keep or send: a title band, the customer's details, summary cards (opening, debits,
 * credits, closing; overdue, credit, advance, last payment), the open invoices by age, then the transactions with a running
 * balance. The sheet is built cell by cell after the (empty) collection, so the layout is under one roof.
 */
class CustomerStatementReportExport implements FromCollection, WithEvents, WithTitle
{
    private const LAST = 'H';

    protected $transactions;
    protected $summary;

    public function __construct($transactions, $summary)
    {
        $this->transactions = $transactions;
        $this->summary = $summary;
    }

    public function title(): string
    {
        return 'Statement';
    }

    public function collection()
    {
        return collect();
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => $this->build($event->sheet->getDelegate())];
    }

    /** Type of a ledger line as a reader would say it. */
    private function typeLabel(?string $type): string
    {
        return match ($type) {
            'invoice' => 'Invoice',
            'payment' => 'Payment received',
            'credit_note' => 'Credit note',
            'opening_balance' => 'Opening balance',
            'journal' => 'Journal voucher',
            default => ucfirst(str_replace('_', ' ', (string) $type)),
        };
    }

    private function build(Worksheet $sheet): void
    {
        $s = $this->summary;
        $cur = $s['base_currency'] ?? 'SAR';
        $ins = $s['insight'] ?? [];
        $last = self::LAST;
        $num = '#,##0.00;[Red]-#,##0.00';
        $widths = ['A' => 14, 'B' => 18, 'C' => 17, 'D' => 34, 'E' => 24, 'F' => 16, 'G' => 16, 'H' => 18];
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
        $sheet->setShowGridlines(false);

        $fill = fn (string $range, string $rgb) => $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
        $box = fn (string $range, string $rgb = 'CBD5E1') => $sheet->getStyle($range)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB($rgb);

        // ── title band ──
        $sheet->setCellValue('A1', $s['company'] ?? '');
        $sheet->setCellValue('A2', 'CUSTOMER STATEMENT OF ACCOUNT');
        $period = Carbon::parse($s['start_date'])->format('d-m-Y') . '  to  ' . Carbon::parse($s['end_date'])->format('d-m-Y');
        if (($s['start_date'] ?? '') === '2000-01-01' && ($s['end_date'] ?? '') === '2099-12-31') {
            $period = 'All transactions';
        }
        $sheet->setCellValue('A3', "Period: $period     |     Currency: $cur     |     Generated: " . now()->format('d-m-Y H:i'));
        foreach ([1, 2, 3] as $r) {
            $sheet->mergeCells("A$r:$last$r");
        }
        $fill("A1:{$last}3", '0F4C81');
        $sheet->getStyle("A1:{$last}3")->getFont()->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(15);
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A3')->getFont()->setSize(9);
        $sheet->getStyle("A1:{$last}3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER)->setIndent(1);
        $sheet->getRowDimension(1)->setRowHeight(26);

        // ── customer details (left) and terms (right) ──
        $sheet->setCellValue('A5', 'CUSTOMER');
        $sheet->setCellValue('E5', 'ACCOUNT');
        $left = [
            [$s['name'] ?? '', true],
            ['Code: ' . ($s['customer_code'] ?? ''), false],
            [($s['contact_person'] ?? '') !== '' ? 'Contact: ' . $s['contact_person'] : '', false],
            [trim(($s['phone'] ?? '') . (($s['phone'] ?? '') && ($s['email'] ?? '') ? '   |   ' : '') . ($s['email'] ?? '')), false],
            [($s['address'] ?? '') !== '' ? $s['address'] : '', false],
        ];
        $row = 6;
        foreach ($left as [$text, $bold]) {
            $sheet->setCellValue("A$row", $text);
            $sheet->mergeCells("A$row:D$row");
            $sheet->getStyle("A$row")->getFont()->setBold($bold)->setSize($bold ? 12 : 10);
            $row++;
        }
        $right = [
            ['Customer currency', $s['currency'] ?? ''],
            ['VAT number', $s['vat_number'] ?? ''],
            ['Credit limit', ($s['credit_limit'] ?? 0) > 0 ? number_format((float) $s['credit_limit'], 2) . " $cur" : 'No limit'],
            ['Credit terms', ($s['credit_days'] ?? 0) ? $s['credit_days'] . ' days' : '—'],
            ['Salesperson', $s['salesperson'] ?? '—'],
        ];
        $row = 6;
        foreach ($right as [$k, $v]) {
            $sheet->setCellValue("E$row", $k);
            $sheet->setCellValueExplicit("G$row", (string) $v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);   // text, so a VAT number stays as typed
            $sheet->mergeCells("E$row:F$row");
            $sheet->mergeCells("G$row:$last$row");
            $sheet->getStyle("E$row")->getFont()->getColor()->setRGB('64748B');
            $sheet->getStyle("G$row")->getFont()->setBold(true);
            $sheet->getStyle("G$row")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $row++;
        }
        $sheet->mergeCells('A5:D5');
        $sheet->mergeCells("E5:{$last}5");
        $sheet->getStyle("A5:{$last}5")->getFont()->setBold(true)->setSize(9)->getColor()->setRGB('0F4C81');
        $sheet->getStyle("A5:{$last}5")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB('0F4C81');
        $box('A5:D10');
        $box("E5:{$last}10");
        $sheet->getStyle("A6:{$last}10")->getAlignment()->setIndent(1)->setVertical(Alignment::VERTICAL_CENTER);

        // ── summary cards: two rows of four ──
        $cards = [
            [
                ['OPENING BALANCE', (float) ($s['opening'] ?? 0), 'F1F5F9', '334155', 'brought forward'],
                ['TOTAL DEBITS', (float) ($s['total_debit'] ?? 0), 'FEF2F2', '991B1B', 'invoiced in the period'],
                ['TOTAL CREDITS', (float) ($s['total_credit'] ?? 0), 'F0FDF4', '166534', 'received and credited'],
                ['CLOSING BALANCE', (float) ($s['closing'] ?? 0), 'E0F2FE', '075985', 'owed at period end'],
            ],
            [
                ['OVERDUE', (float) ($ins['overdue'] ?? 0), 'FEF2F2', '991B1B', ($ins['open_count'] ?? 0) . ' open invoice(s)'],
                ['CREDIT USED', ($s['credit_limit'] ?? 0) > 0 ? round(max((float) ($s['closing'] ?? 0), 0) / (float) $s['credit_limit'] * 100, 1) . '%' : 'No limit', 'FFFBEB', '92400E', ($s['credit_limit'] ?? 0) > 0 ? 'of ' . number_format((float) $s['credit_limit'], 2) : 'no credit limit set'],
                ['UNUSED ADVANCE', (float) ($ins['advance'] ?? 0), 'F0FDF4', '166534', 'paid more than invoiced'],
                ['LAST PAYMENT', isset($ins['last_collection']) && $ins['last_collection'] ? (float) $ins['last_collection']['amount'] : '—', 'F1F5F9', '334155', isset($ins['last_collection']) && $ins['last_collection'] ? $ins['last_collection']['date'] : 'none yet'],
            ],
        ];
        $pairs = [['A', 'B'], ['C', 'D'], ['E', 'F'], ['G', 'H']];
        $top = 12;
        foreach ($cards as $cardRow) {
            foreach ($cardRow as $i => [$label, $value, $bg, $fg, $note]) {
                [$c1, $c2] = $pairs[$i];
                $sheet->setCellValue("{$c1}$top", $label);
                $sheet->setCellValue("{$c1}" . ($top + 1), $value);
                $sheet->setCellValue("{$c1}" . ($top + 2), $note);
                foreach ([0, 1, 2] as $d) {
                    $sheet->mergeCells("{$c1}" . ($top + $d) . ":{$c2}" . ($top + $d));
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
        // $top is now 20

        // ── open invoices by age ──
        $sheet->setCellValue('A20', 'OPEN INVOICES BY AGE');
        $sheet->mergeCells("A20:{$last}20");
        $sheet->getStyle('A20')->getFont()->setBold(true)->setSize(9)->getColor()->setRGB('0F4C81');
        $sheet->getStyle("A20:{$last}20")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB('0F4C81');
        $buckets = $ins['buckets'] ?? ['current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'over90' => 0];
        $age = [['Not due', 'current', 'F0FDF4', '166534'], ['1-30 days', 'd30', 'FFFBEB', '92400E'], ['31-60 days', 'd60', 'FFF7ED', '9A3412'], ['61-90 days', 'd90', 'FEF2F2', '991B1B'], ['Over 90 days', 'over90', 'FEE2E2', '7F1D1D']];
        $cols = [['A', 'B'], ['C', 'C'], ['D', 'D'], ['E', 'E'], ['F', 'G']];
        foreach ($age as $i => [$label, $key, $bg, $fg]) {
            [$c1, $c2] = $cols[$i];
            $sheet->setCellValue("{$c1}21", $label);
            $sheet->setCellValue("{$c1}22", (float) ($buckets[$key] ?? 0));
            if ($c1 !== $c2) {
                $sheet->mergeCells("{$c1}21:{$c2}21");
                $sheet->mergeCells("{$c1}22:{$c2}22");
            }
            $range = "{$c1}21:{$c2}22";
            $fill($range, $bg);
            $box($range, $fg);
            $sheet->getStyle($range)->getFont()->getColor()->setRGB($fg);
            $sheet->getStyle("{$c1}21")->getFont()->setBold(true)->setSize(8);
            $sheet->getStyle("{$c1}22")->getFont()->setBold(true)->setSize(12);
            $sheet->getStyle("{$c1}22")->getNumberFormat()->setFormatCode($num);
            $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        }
        $sheet->setCellValue("{$last}21", 'Total open');
        $sheet->setCellValue("{$last}22", (float) array_sum($buckets));
        $fill("{$last}21:{$last}22", 'E0F2FE');
        $box("{$last}21:{$last}22", '075985');
        $sheet->getStyle("{$last}21:{$last}22")->getFont()->getColor()->setRGB('075985');
        $sheet->getStyle("{$last}21")->getFont()->setBold(true)->setSize(8);
        $sheet->getStyle("{$last}22")->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle("{$last}22")->getNumberFormat()->setFormatCode($num);
        $sheet->getStyle("{$last}21:{$last}22")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(22)->setRowHeight(22);

        // ── transactions ──
        $head = 24;
        $sheet->setCellValue("A$head", 'TRANSACTIONS');
        $sheet->mergeCells("A$head:{$last}$head");
        $sheet->getStyle("A$head")->getFont()->setBold(true)->setSize(9)->getColor()->setRGB('0F4C81');
        $headRow = $head + 1;
        foreach (['Date', 'Reference', 'Type', 'Description', 'FCY Amount', 'Debit', 'Credit', 'Balance'] as $i => $h) {
            $sheet->setCellValue(chr(65 + $i) . $headRow, $h);
        }
        $sheet->getStyle("A$headRow:$last$headRow")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $fill("A$headRow:$last$headRow", '0369A1');
        $sheet->getStyle("A$headRow:$last$headRow")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        $sheet->getStyle("F$headRow:{$last}$headRow")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getRowDimension($headRow)->setRowHeight(22);

        $running = (float) ($s['opening'] ?? 0);
        $row = $headRow + 1;
        $sheet->setCellValue("B$row", 'Balance brought forward');
        $sheet->setCellValue("H$row", $running);
        $sheet->mergeCells("B$row:G$row");
        $fill("A$row:$last$row", 'E0F2FE');
        $sheet->getStyle("A$row:$last$row")->getFont()->setBold(true);
        $first = $row + 1;
        $i = 0;
        foreach ($this->transactions as $txn) {
            $row++;
            $running += (float) $txn->debit - (float) $txn->credit;
            $fcy = ($txn->fcy_amount ?? null) !== null
                ? $txn->currency . ' ' . number_format($txn->fcy_amount, 2, '.', ',') . '  @ ' . number_format((float) $txn->currency_rate, 4, '.', '')
                : '';
            $sheet->setCellValue("A$row", $txn->display_date);
            $sheet->setCellValue("B$row", $txn->reference);
            $sheet->setCellValue("C$row", $this->typeLabel($txn->type));
            $sheet->setCellValue("D$row", (string) $txn->description);
            $sheet->setCellValue("E$row", $fcy);
            $sheet->setCellValue("F$row", (float) $txn->debit ?: null);
            $sheet->setCellValue("G$row", (float) $txn->credit ?: null);
            $sheet->setCellValue("H$row", $running);
            if (($txn->days_overdue ?? 0) > 0) {
                $rt = new RichText();
                $rt->createText($txn->display_date . "\n");
                $run = $rt->createTextRun('Overdue ' . $txn->days_overdue . ' ' . ($txn->days_overdue == 1 ? 'day' : 'days'));
                $run->getFont()->setBold(true)->setColor(new Color('FFDC2626'))->setSize(8);
                $sheet->getCell("A$row")->setValue($rt);
            }
            if ($i % 2 === 1) {
                $fill("A$row:$last$row", 'F8FAFC');
            }
            $sheet->getStyle("G$row")->getFont()->getColor()->setRGB('166534');
            $sheet->getStyle("F$row")->getFont()->getColor()->setRGB('991B1B');
            $sheet->getStyle("H$row")->getFont()->setBold(true);
            $i++;
        }
        $lastTxn = $row;
        if ($lastTxn < $first) {
            $row++;
            $sheet->setCellValue("A$row", 'No transactions in this period.');
            $sheet->mergeCells("A$row:$last$row");
            $sheet->getStyle("A$row")->getFont()->setItalic(true)->getColor()->setRGB('64748B');
            $lastTxn = $row;
        }
        $row++;
        $sheet->setCellValue("D$row", 'CLOSING TOTALS');
        $sheet->setCellValue("F$row", (float) ($s['total_debit'] ?? 0));
        $sheet->setCellValue("G$row", (float) ($s['total_credit'] ?? 0));
        $sheet->setCellValue("H$row", (float) ($s['closing'] ?? 0));
        $fill("A$row:$last$row", 'DBEAFE');
        $sheet->getStyle("A$row:$last$row")->getFont()->setBold(true)->setSize(11);
        $sheet->getStyle("A$row:$last$row")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB('0369A1');
        $sheet->getStyle("D$row")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $closingRow = $row;

        $sheet->getStyle('F' . ($headRow + 1) . ":$last$closingRow")->getNumberFormat()->setFormatCode($num);
        $sheet->getStyle("F" . ($headRow + 1) . ":$last$closingRow")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("A" . ($headRow + 1) . ":$last$closingRow")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $sheet->getStyle("A" . ($headRow + 1) . ":E$closingRow")->getAlignment()->setIndent(1);
        $sheet->getStyle("A$headRow:$last$lastTxn")->getBorders()->getInside()->setBorderStyle(Border::BORDER_HAIR)->getColor()->setRGB('CBD5E1');
        $sheet->getStyle("A$headRow:$last$closingRow")->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('0369A1');

        // ── signatures ──
        $row += 3;
        foreach ([['A', 'C', 'Prepared by'], ['D', 'E', 'Verified by'], ['F', $last, 'Customer signature']] as [$c1, $c2, $text]) {
            $sheet->setCellValue("{$c1}$row", $text);
            $sheet->mergeCells("{$c1}$row:{$c2}$row");
            $sheet->getStyle("{$c1}$row:{$c2}$row")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('94A3B8');
            $sheet->getStyle("{$c1}$row")->getFont()->setSize(9)->getColor()->setRGB('64748B');
            $sheet->getStyle("{$c1}$row")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $row += 2;
        $sheet->setCellValue("A$row", 'This is a system generated statement. Please report any discrepancy within 15 days of receipt.');
        $sheet->mergeCells("A$row:$last$row");
        $sheet->getStyle("A$row")->getFont()->setSize(8)->setItalic(true)->getColor()->setRGB('64748B');

        // ── use of the sheet: filter and frozen header, one-page-wide landscape print with the header repeated ──
        $sheet->setAutoFilter("A$headRow:$last$lastTxn");
        $sheet->freezePane('A' . ($headRow + 1));
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headRow, $headRow);
        $sheet->getSheetView()->setZoomScale(90);
        $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.5);
    }
}
