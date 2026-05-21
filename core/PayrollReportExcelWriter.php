<?php

require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * SAP-style payroll GL export layout (single worksheet: headers, styling, column widths).
 */
final class PayrollReportExcelWriter
{
    public const EXPORT_KEYS = [
        'counter', 'doc_date', 'posting_date', 'doc_type', 'period',
        'co_code', 'currency', 'reference', 'doc_header_text',
        'account_type', 'account',
        'spgl_indicator', 'amount_in_dc', 'tax_code', 'payment_terms',
        'baseline_date', 'value_date', 'payment_method',
        'cost_center', 'profit_center', 'assignment', 'text',
        'reference_key_1', 'reference_key_2', 'reference_key_3',
        'base_uom', 'quantity', 'amount_in_lc',
    ];

    public const EXPORT_HEADERS = [
        'COUNTER', 'DOC DATE', 'POSTING DATE', 'DOC TYPE', 'PERIOD',
        'CO CODE', 'CURRENCY', 'REFERENCE', 'DOC HEADER TEXT',
        'ACCOUNT TYPE', 'ACCOUNT',
        'SPGL INDICATOR', 'AMOUNT IN DC', 'TAX CODE', 'PAYMENT TERMS',
        'BASELINE DATE', 'VALUE DATE', 'PAYMENT METHOD',
        'COST CENTER', 'PROFIT CENTER', 'ASSIGNMENT', 'TEXT',
        'REFERENCE KEY 1', 'REFERENCE KEY 2', 'REFERENCE KEY 3',
        'BASE UNIT OF MEASURE', 'QUANTITY', 'AMOUNT IN LC',
    ];

    public static function blankRow(): array
    {
        $row = [];
        foreach (self::EXPORT_KEYS as $k) {
            $row[$k] = '';
        }
        $row['_type'] = 'line_row';
        $row['_group_label'] = '';
        $row['_style_tag'] = '';

        return $row;
    }

    /**
     * Row tint only on “data” column bands (A–M, S–V, AB). Skips tax/ref/qty gutters so they stay white.
     */
    private static function applyExportRowTintBands(Worksheet $sheet, int $rowNum, string $rgb): void
    {
        $fill = [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => $rgb],
        ];
        $sheet->getStyle("A{$rowNum}:M{$rowNum}")->applyFromArray(['fill' => $fill]);
        $sheet->getStyle("S{$rowNum}:V{$rowNum}")->applyFromArray(['fill' => $fill]);
        $sheet->getStyle("AB{$rowNum}:AB{$rowNum}")->applyFromArray(['fill' => $fill]);
    }

    /**
     * Force white fill on gutter columns (no borders / no tint) for data rows.
     */
    private static function applyExportGutterWhite(Worksheet $sheet, int $firstDataRow, int $lastDataRow): void
    {
        if ($lastDataRow < $firstDataRow) {
            return;
        }
        $white = [
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FFFFFF'],
            ],
        ];
        $sheet->getStyle("N{$firstDataRow}:R{$lastDataRow}")->applyFromArray($white);
        $sheet->getStyle("W{$firstDataRow}:AA{$lastDataRow}")->applyFromArray($white);
    }

    /**
     * Writes report rows (header + data + styling) onto the given worksheet.
     */
    public static function writeSheetFromRows(Worksheet $sheet, array $rows): void
    {
        foreach (self::EXPORT_HEADERS as $i => $label) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$col}1", $label);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count(self::EXPORT_HEADERS));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11, 'name' => 'Arial'],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '000000']],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center'],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(18);

        $numericKeys = ['amount_in_dc', 'amount_in_lc', 'quantity'];
        foreach ($rows as $ri => $row) {
            $rowNum = $ri + 2;
            foreach (self::EXPORT_KEYS as $ci => $key) {
                $val = $row[$key] ?? '';
                if ($val === '' || $val === null) {
                    continue;
                }
                $col = Coordinate::stringFromColumnIndex($ci + 1);
                if (in_array($key, $numericKeys, true) && is_numeric($val)) {
                    $sheet->setCellValue("{$col}{$rowNum}", (float)$val);
                } else {
                    $sheet->setCellValue("{$col}{$rowNum}", $val);
                }
            }
        }

        $accountCol = Coordinate::stringFromColumnIndex(array_search('account', self::EXPORT_KEYS, true) + 1);
        $costCenterCol = Coordinate::stringFromColumnIndex(array_search('cost_center', self::EXPORT_KEYS, true) + 1);
        $profitCtrCol = Coordinate::stringFromColumnIndex(array_search('profit_center', self::EXPORT_KEYS, true) + 1);
        $amtDcCol = Coordinate::stringFromColumnIndex(array_search('amount_in_dc', self::EXPORT_KEYS, true) + 1);
        $amtLcCol = Coordinate::stringFromColumnIndex(array_search('amount_in_lc', self::EXPORT_KEYS, true) + 1);
        $ccPcGreen = '92D050';
        $rowYellow = 'FFFF99';
        $bdoRowGold = 'FFE699';

        foreach ($rows as $ri => $row) {
            $rowNum = $ri + 2;
            $styleTag = (string)($row['_style_tag'] ?? '');
            $amt = (float)($row['amount_in_dc'] ?? 0);

            if ($styleTag === 'bdo_total') {
                self::applyExportRowTintBands($sheet, $rowNum, $bdoRowGold);
            } elseif ($amt > 0) {
                self::applyExportRowTintBands($sheet, $rowNum, $rowYellow);
            } else {
                self::applyExportRowTintBands($sheet, $rowNum, $rowYellow);
                if ($amt < 0) {
                    $sheet->getStyle("{$amtDcCol}{$rowNum}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('538DD5');
                    $sheet->getStyle("{$amtLcCol}{$rowNum}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('538DD5');
                }
            }

            if (trim((string)($row['cost_center'] ?? '')) !== '') {
                $sheet->getStyle("{$costCenterCol}{$rowNum}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($ccPcGreen);
            }
            if (trim((string)($row['profit_center'] ?? '')) !== '') {
                $sheet->getStyle("{$profitCtrCol}{$rowNum}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($ccPcGreen);
            }

            if ($styleTag === 'bdo_total' && $amt < 0) {
                $sheet->getStyle("{$amtDcCol}{$rowNum}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('538DD5');
                $sheet->getStyle("{$amtLcCol}{$rowNum}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('538DD5');
            }

            $accountFill = '';
            switch ($styleTag) {
                case 'salary':
                    $accountFill = '92D050';
                    break;
                case 'salary_ot': $accountFill = '00B050'; break;
                case 'sss_er': $accountFill = 'FF9800'; break;
                case 'phic_er': $accountFill = 'E26B0A'; break;
                case 'hdmf_er': $accountFill = '974706'; break;
                case 'premium': $accountFill = '538DD5'; break;
                case 'wtax': $accountFill = 'FF0000'; break;
                case 'loan_deduction': $accountFill = 'FF00FF'; break;
                case 'tendo_pay': $accountFill = 'FCD5B4'; break;
                case 'customer_vendor': $accountFill = '000000'; break;
                case 'bdo_total': $accountFill = 'FFC000'; break;
            }

            if ($accountFill !== '') {
                $sheet->getStyle("{$accountCol}{$rowNum}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($accountFill);
                if ($accountFill === '000000') {
                    $sheet->getStyle("{$accountCol}{$rowNum}")->getFont()->getColor()->setRGB('FFFFFF');
                }
            }
        }

        $lastDataRow = count($rows) + 1;
        if ($lastDataRow >= 2) {
            self::applyExportGutterWhite($sheet, 2, $lastDataRow);
        }

        if ($lastDataRow >= 2) {
            $centerKeys = ['doc_date', 'posting_date', 'doc_type', 'period', 'co_code', 'account_type', 'spgl_indicator'];
            foreach ($centerKeys as $key) {
                $col = Coordinate::stringFromColumnIndex(array_search($key, self::EXPORT_KEYS, true) + 1);
                $sheet->getStyle("{$col}2:{$col}{$lastDataRow}")
                    ->getAlignment()->setHorizontal('center')->setVertical('center');
            }

            $twoDecFormat = '#,##0.00';
            $sheet->getStyle("{$amtDcCol}2:{$amtDcCol}{$lastDataRow}")->getNumberFormat()->setFormatCode($twoDecFormat);
            $sheet->getStyle("{$amtLcCol}2:{$amtLcCol}{$lastDataRow}")->getNumberFormat()->setFormatCode($twoDecFormat);
            $qtyCol = Coordinate::stringFromColumnIndex(array_search('quantity', self::EXPORT_KEYS, true) + 1);
            $sheet->getStyle("{$qtyCol}2:{$qtyCol}{$lastDataRow}")->getNumberFormat()->setFormatCode($twoDecFormat);
        }

        if ($lastDataRow >= 1) {
            $borderSpec = [
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => '000000'],
                    ],
                ],
            ];
            $sheet->getStyle("A1:M{$lastDataRow}")->applyFromArray($borderSpec);
            $sheet->getStyle("S1:V{$lastDataRow}")->applyFromArray($borderSpec);
            $sheet->getStyle("AB1:AB{$lastDataRow}")->applyFromArray($borderSpec);
        }

        $widthMap = [
            'counter' => 8, 'doc_date' => 10, 'posting_date' => 10, 'doc_type' => 5,
            'period' => 5, 'co_code' => 6, 'currency' => 6, 'reference' => 16,
            'doc_header_text' => 14, 'account_type' => 5, 'account' => 12,
            'spgl_indicator' => 5, 'amount_in_dc' => 12, 'tax_code' => 3,
            'payment_terms' => 3, 'baseline_date' => 3, 'value_date' => 3,
            'payment_method' => 3, 'cost_center' => 12, 'profit_center' => 10,
            'assignment' => 16, 'text' => 38, 'reference_key_1' => 3,
            'reference_key_2' => 3, 'reference_key_3' => 12,
            'base_uom' => 3, 'quantity' => 3, 'amount_in_lc' => 12,
        ];

        foreach (self::EXPORT_KEYS as $ci => $key) {
            $col = Coordinate::stringFromColumnIndex($ci + 1);
            $sheet->getColumnDimension($col)->setAutoSize(false);
            $sheet->getColumnDimension($col)->setWidth($widthMap[$key] ?? 10);
        }

        $sheet->freezePane('A2');
    }
}
