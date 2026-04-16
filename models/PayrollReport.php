<?php
require_once 'core/Database.php';
require_once __DIR__ . '/PayrollUpload.php';
require_once 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class PayrollReport extends Database
{
    // ── Column definitions (order matches Excel export) ───────────────────────
    private const EXPORT_KEYS = [
        'counter','doc_date','posting_date','doc_type','period',
        'co_code','currency','reference','doc_header_text',
        'account_type','account',
        'spgl_indicator','amount_in_dc','tax_code','payment_terms',
        'baseline_date','value_date','payment_method',
        'cost_center','profit_center','assignment','text',
        'reference_key_1','reference_key_2','reference_key_3',
        'base_uom','quantity','amount_in_lc',
    ];

    private const EXPORT_HEADERS = [
        'COUNTER','DOC DATE','POSTING DATE','DOC TYPE','PERIOD',
        'CO CODE','CURRENCY','REFERENCE','DOC HEADER TEXT',
        'ACCOUNT TYPE','ACCOUNT',
        'SPGL INDICATOR','AMOUNT IN DC','TAX CODE','PAYMENT TERMS',
        'BASELINE DATE','VALUE DATE','PAYMENT METHOD',
        'COST CENTER','PROFIT CENTER','ASSIGNMENT','TEXT',
        'REFERENCE KEY 1','REFERENCE KEY 2','REFERENCE KEY 3',
        'BASE UNIT OF MEASURE','QUANTITY','AMOUNT IN LC',
    ];

    // ── Public API ────────────────────────────────────────────────────────────

    public function getSummaries(): array
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT ps.summary_id,
                    ps.month_period,
                    ps.period_cover,
                    ps.payroll_classification,
                    ps.run_type,
                    ps.uploaded_at,
                    cc.company_name,
                    cc.company_code,
                    cc.code_id AS company_code_id
               FROM tbl_payroll_summary ps
               LEFT JOIN tbl_company_code cc ON cc.code_id = ps.company_code_id
              ORDER BY ps.uploaded_at DESC"
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Returns uploaded/source payroll data for a saved summary.
     * Used by Payroll Report and Accrual pages for accounting preview.
     */
    public function getUploadedPreview(int $summaryId): array
    {
        if ($summaryId <= 0) {
            return [
                'header'     => [],
                'register'   => [],
                'deductions' => [],
                'meta'       => ['departments_without_cost_center' => 0],
            ];
        }

        $conn = $this->connect();

        $hStmt = $conn->prepare(
            "SELECT ps.summary_id,
                    ps.company_code_id,
                    ps.month_period,
                    ps.period_cover,
                    ps.payroll_classification,
                    ps.run_type,
                    ps.uploaded_at,
                    cc.company_name,
                    cc.company_code
               FROM tbl_payroll_summary ps
               LEFT JOIN tbl_company_code cc ON cc.code_id = ps.company_code_id
              WHERE ps.summary_id = :sid
              LIMIT 1"
        );
        $hStmt->bindValue(':sid', $summaryId, PDO::PARAM_INT);
        $hStmt->execute();
        $header = $hStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $companyCodeId = (int)($header['company_code_id'] ?? 0);
        if ($companyCodeId > 0) {
            $this->backfillCostCentersForSummary($summaryId, $companyCodeId, $conn);
        }

        $rStmt = $conn->prepare(
            "SELECT pd.detail_id,
                    COALESCE(
                        NULLIF(TRIM(vcc.department), ''),
                        apd.department,
                        NULLIF(TRIM(pd.department_name), ''),
                        ''
                    ) AS department,
                    COALESCE(vcc.cost_center, '') AS cost_center,
                    pd.manning,
                    pd.overtime,
                    pd.gross_income,
                    pd.sss,
                    pd.sss_mpf,
                    pd.phic,
                    pd.hdmf,
                    pd.additional_hdmf,
                    pd.wtax,
                    pd.sss_cal_loan_total,
                    pd.hdmf_cal_loan_total,
                    pd.other_loan_deductions,
                    pd.total_deductions,
                    pd.net_pay,
                    pd.sss_ec_share,
                    pd.sss_er_share,
                    pd.sss_mpf_er,
                    pd.phic_er_share,
                    pd.hdmf_er_share
               FROM tbl_payroll_details pd
               LEFT JOIN vw_cost_center vcc ON vcc.cc_id = pd.cc_id
               LEFT JOIN tbl_department pd_dep ON pd_dep.department_id = pd.department_id
               LEFT JOIN db_appraisal.tbl_department apd ON apd.id = pd_dep.central_dept_id
              WHERE pd.summary_id = :sid
              ORDER BY pd.detail_id ASC"
        );
        $rStmt->bindValue(':sid', $summaryId, PDO::PARAM_INT);
        $rStmt->execute();
        $registerRows = $rStmt->fetchAll(PDO::FETCH_ASSOC);

        $dStmt = $conn->prepare(
            "SELECT pa.ec_id,
                    pa.description,
                    pa.amount,
                    ec.vendor_code,
                    ec.customer_code,
                    e.empid,
                    TRIM(CONCAT(
                        COALESCE(e.firstname,''), ' ',
                        COALESCE(NULLIF(TRIM(e.middlename),''),''), ' ',
                        COALESCE(e.lastname,'')
                    )) AS employee_name,
                    COALESCE(ga.account_name, c.category_name, 'ADJUSTMENT') AS label
               FROM tbl_payroll_adjustments pa
               LEFT JOIN tbl_employee_codes ec ON ec.ec_id = pa.ec_id
               LEFT JOIN db_appraisal.tbl_employeelist e ON e.id = ec.employee_id
               LEFT JOIN tbl_category_items ci ON ci.cat_item_id = pa.cat_item_id
               LEFT JOIN tbl_gl_accounts ga ON ga.account_id = ci.account_id
               LEFT JOIN tbl_category c ON c.category_id = ci.category_id
              WHERE pa.summary_id = :sid
              ORDER BY pa.ec_id ASC, pa.adjustment_id ASC"
        );
        $dStmt->bindValue(':sid', $summaryId, PDO::PARAM_INT);
        $dStmt->execute();
        $rawDed = $dStmt->fetchAll(PDO::FETCH_ASSOC);

        $dedMap = [];
        foreach ($rawDed as $row) {
            $ecId = (string)($row['ec_id'] ?? '0');
            if (!isset($dedMap[$ecId])) {
                $empId = trim((string)($row['empid'] ?? ''));
                if ($empId === '') $empId = trim((string)($row['customer_code'] ?? ''));
                if ($empId === '') $empId = trim((string)($row['vendor_code'] ?? ''));

                $dedMap[$ecId] = [
                    'employee_id'      => $empId,
                    'employee_name'    => trim((string)($row['employee_name'] ?? '')),
                    'total_deductions' => 0.0,
                    'deductions'       => [],
                ];
            }

            $amt = (float)($row['amount'] ?? 0);
            $dedMap[$ecId]['total_deductions'] += $amt;
            $dedMap[$ecId]['deductions'][] = [
                'label'           => trim((string)($row['label'] ?? 'ADJUSTMENT')),
                'adjustment_name' => trim((string)($row['description'] ?? '')),
                'from_gl'         => true,
                'amount'          => $amt,
            ];
        }

        $meta = [
            'departments_without_cost_center' => $this->countDistinctDepartmentsMissingCostCenter($registerRows),
        ];

        return [
            'header'     => $header,
            'register'   => array_values($registerRows),
            'deductions' => array_values($dedMap),
            'meta'       => $meta,
        ];
    }

    /**
     * For rows still missing cc_id, try current cost-center maintenance and persist cc_id when unique match.
     */
    private function backfillCostCentersForSummary(int $summaryId, int $companyCodeId, PDO $conn): void
    {
        if ($companyCodeId <= 0 || $summaryId <= 0) {
            return;
        }

        $upload = new PayrollUpload();
        $sel    = $conn->prepare(
            "SELECT pd.detail_id,
                    COALESCE(
                        NULLIF(TRIM(vcc.department), ''),
                        apd.department,
                        NULLIF(TRIM(pd.department_name), ''),
                        ''
                    ) AS department_label
               FROM tbl_payroll_details pd
               LEFT JOIN vw_cost_center vcc ON vcc.cc_id = pd.cc_id
               LEFT JOIN tbl_department pd_dep ON pd_dep.department_id = pd.department_id
               LEFT JOIN db_appraisal.tbl_department apd ON apd.id = pd_dep.central_dept_id
              WHERE pd.summary_id = :sid
                AND (pd.cc_id IS NULL OR pd.cc_id = 0)"
        );
        $sel->bindValue(':sid', $summaryId, PDO::PARAM_INT);
        $sel->execute();

        $upd = $conn->prepare(
            'UPDATE tbl_payroll_details SET cc_id = :cc_id WHERE detail_id = :did AND summary_id = :sid'
        );

        foreach ($sel->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $label = trim((string)($row['department_label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $resolved = $upload->tryResolveCostCenter($companyCodeId, $label);
            if ($resolved === null) {
                continue;
            }
            $upd->bindValue(':cc_id', $resolved['cc_id'], PDO::PARAM_INT);
            $upd->bindValue(':did', (int)$row['detail_id'], PDO::PARAM_INT);
            $upd->bindValue(':sid', $summaryId, PDO::PARAM_INT);
            $upd->execute();
        }
    }

    /**
     * Distinct department labels that still have no cost center code on the row (after backfill).
     *
     * @param list<array<string, mixed>> $registerRows
     */
    private function countDistinctDepartmentsMissingCostCenter(array $registerRows): int
    {
        $seen = [];
        foreach ($registerRows as $r) {
            $cc = trim((string)($r['cost_center'] ?? ''));
            if ($cc !== '') {
                continue;
            }
            $d = trim((string)($r['department'] ?? ''));
            if ($d === '') {
                continue;
            }
            $seen[$d] = true;
        }

        return count($seen);
    }

    /**
     * Build all report rows for the given summary IDs.
     * Each summary expands into multiple line-item rows.
     * Rows carry a _type meta-field ('header_row'|'line_row'|'total_row')
     * and _group_label for preview rendering (stripped before Excel export).
     */
    public function generateRows(array $summaryIds): array
    {
        if (empty($summaryIds)) return [];

        $conn         = $this->connect();
        $placeholders = implode(',', array_fill(0, count($summaryIds), '?'));

        $stmt = $conn->prepare(
            "SELECT ps.summary_id,
                    ps.month_period,
                    ps.period_cover,
                    ps.payroll_classification,
                    cc.company_code,
                    cc.company_name,
                    cc.code_id AS company_code_id
               FROM tbl_payroll_summary ps
               LEFT JOIN tbl_company_code cc ON cc.code_id = ps.company_code_id
              WHERE ps.summary_id IN ({$placeholders})
              ORDER BY ps.uploaded_at ASC"
        );
        $stmt->execute(array_values($summaryIds));

        $glMap = $this->loadGlMap($conn);
        $all   = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $summary) {
            $sid = (int)($summary['summary_id'] ?? 0);
            $cid = (int)($summary['company_code_id'] ?? 0);
            if ($sid > 0 && $cid > 0) {
                $this->backfillCostCentersForSummary($sid, $cid, $conn);
            }
            $lines = $this->buildLineItems($summary, $conn, $glMap);
            foreach ($lines as $row) {
                $all[] = $row;
            }
        }

        return $all;
    }

    /**
     * Export rows to a single-sheet .xlsx and stream to browser.
     */
    public function exportToExcel(array $rows, string $filename = 'payroll_report'): void
    {
        while (ob_get_level()) ob_end_clean();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(11);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Report');
        $this->writeSheetFromRows($sheet, $rows);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"{$filename}.xlsx\"");
        header('Cache-Control: max-age=0');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    /**
     * Export GL-report rows + accrual rows as a 2-sheet .xlsx and stream to browser.
     * Sheet 1 = "GL Report", Sheet 2 = "Accrual".
     */
    public function exportToExcelCombined(array $reportRows, array $accrualRows, string $filename = 'payroll_combined'): void
    {
        while (ob_get_level()) ob_end_clean();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(11);

        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('GL Report');
        $this->writeSheetFromRows($sheet1, $reportRows);

        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Accrual');
        $this->writeSheetFromRows($sheet2, $accrualRows);

        $spreadsheet->setActiveSheetIndex(0);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"{$filename}.xlsx\"");
        header('Cache-Control: max-age=0');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    /**
     * Writes report rows (header + data + styling) onto the given worksheet.
     * Used by both single-sheet and combined exports.
     */
    private function writeSheetFromRows(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, array $rows): void
    {
        // ── Column headers ────────────────────────────────────────────────────
        foreach (self::EXPORT_HEADERS as $i => $label) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$col}1", $label);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count(self::EXPORT_HEADERS));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11, 'name' => 'Arial'],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '000000']],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center'],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(18);

        // ── Data rows ─────────────────────────────────────────────────────────
        foreach ($rows as $ri => $row) {
            $rowNum = $ri + 2;
            foreach (self::EXPORT_KEYS as $ci => $key) {
                $val = $row[$key] ?? '';
                if ($val !== '' && $val !== null) {
                    $col = Coordinate::stringFromColumnIndex($ci + 1);
                    $sheet->setCellValue("{$col}{$rowNum}", $val);
                }
            }
        }

        // ── Per-row / per-cell colour rules ───────────────────────────────────
        $accountCol    = Coordinate::stringFromColumnIndex(array_search('account',       self::EXPORT_KEYS, true) + 1);
        $costCenterCol = Coordinate::stringFromColumnIndex(array_search('cost_center',   self::EXPORT_KEYS, true) + 1);
        $profitCtrCol  = Coordinate::stringFromColumnIndex(array_search('profit_center', self::EXPORT_KEYS, true) + 1);
        $amtDcCol      = Coordinate::stringFromColumnIndex(array_search('amount_in_dc',  self::EXPORT_KEYS, true) + 1);
        $amtLcCol      = Coordinate::stringFromColumnIndex(array_search('amount_in_lc',  self::EXPORT_KEYS, true) + 1);

        foreach ($rows as $ri => $row) {
            $rowNum   = $ri + 2;
            $styleTag = (string)($row['_style_tag'] ?? '');
            $amt      = (float)($row['amount_in_dc'] ?? 0);

            if ($amt > 0) {
                foreach (self::EXPORT_KEYS as $ci => $key) {
                    $val = $row[$key] ?? '';
                    if ($val === '' || $val === null) continue;
                    $col = Coordinate::stringFromColumnIndex($ci + 1);
                    $sheet->getStyle("{$col}{$rowNum}")->getFill()
                          ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFF99');
                }
            }

            if ($amt < 0) {
                $sheet->getStyle("{$amtDcCol}{$rowNum}")->getFill()
                      ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('538DD5');
                $sheet->getStyle("{$amtLcCol}{$rowNum}")->getFill()
                      ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('538DD5');
            }

            $accountFill = '';
            switch ($styleTag) {
                case 'salary':
                    $accountFill = '92D050';
                    if (trim((string)($row['cost_center'] ?? '')) !== '') {
                        $sheet->getStyle("{$costCenterCol}{$rowNum}")->getFill()
                              ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('92D050');
                    }
                    if (trim((string)($row['profit_center'] ?? '')) !== '') {
                        $sheet->getStyle("{$profitCtrCol}{$rowNum}")->getFill()
                              ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('92D050');
                    }
                    break;
                case 'salary_ot':     $accountFill = '00B050'; break;
                case 'sss_er':        $accountFill = 'FF9800'; break;
                case 'phic_er':       $accountFill = 'E26B0A'; break;
                case 'hdmf_er':       $accountFill = '974706'; break;
                case 'premium':       $accountFill = '538DD5'; break;
                case 'wtax':          $accountFill = 'FF0000'; break;
                case 'loan_deduction':$accountFill = 'FF00FF'; break;
                case 'tendo_pay':     $accountFill = 'FCD5B4'; break;
                case 'customer_vendor':$accountFill = '000000'; break;
                case 'bdo_total':     $accountFill = 'FFC000'; break;
            }

            if ($accountFill !== '') {
                $sheet->getStyle("{$accountCol}{$rowNum}")->getFill()
                      ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($accountFill);
                if ($accountFill === '000000') {
                    $sheet->getStyle("{$accountCol}{$rowNum}")->getFont()->getColor()->setRGB('FFFFFF');
                }
            }
        }

        // ── Alignment ─────────────────────────────────────────────────────────
        $lastDataRow = count($rows) + 1;
        if ($lastDataRow >= 2) {
            $centerKeys = ['doc_date','posting_date','doc_type','period','co_code','account_type','spgl_indicator'];
            foreach ($centerKeys as $key) {
                $col = Coordinate::stringFromColumnIndex(array_search($key, self::EXPORT_KEYS, true) + 1);
                $sheet->getStyle("{$col}2:{$col}{$lastDataRow}")
                      ->getAlignment()->setHorizontal('center')->setVertical('center');
            }
        }

        // ── Column widths ─────────────────────────────────────────────────────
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

    // ── Protected hook methods (overridable by subclasses like Accrual) ──────

    /**
     * Build the base document-header row for a summary.
     * Subclasses should override getDocType / buildReference / getDocHeaderText
     * to customise the output without duplicating date/counter logic.
     */
    protected function buildRow(array $summary, PDO $conn): array
    {
        $monthPeriod    = strtoupper(trim((string)($summary['month_period']           ?? '')));
        $periodCover    = strtoupper(trim((string)($summary['period_cover']           ?? '')));
        $classRaw       = strtoupper(trim((string)($summary['payroll_classification'] ?? '')));
        $classification = $this->expandClassification($classRaw);
        $companyCodeId  = (int)($summary['company_code_id'] ?? 0);
        $companyCode    = trim((string)($summary['company_code'] ?? ''));

        $is1st    = $this->is1stPeriod($monthPeriod);
        $monthNum = $this->extractMonthNumber($monthPeriod . ' ' . $periodCover);
        $year     = $this->extractYear($periodCover . ' ' . $monthPeriod);
        $day      = $is1st ? 15 : 30;
        $docDate  = sprintf('%02d/%02d/%04d', $monthNum > 0 ? $monthNum : 1, $day, $year);
        $counter  = $this->resolveCounter($companyCodeId, $is1st, $classification, $conn);

        $row = $this->blankRow();
        $row['counter']         = $counter;
        $row['doc_date']        = $docDate;
        $row['posting_date']    = $docDate;
        $row['doc_type']        = $this->getDocType();
        $row['period']          = $monthNum > 0 ? (string)$monthNum : '';
        $row['co_code']         = $companyCode;
        $row['currency']        = 'PHP';
        $row['reference']       = $this->buildReference($is1st, $monthNum, $year);
        $row['doc_header_text'] = $this->getDocHeaderText($classification);
        return $row;
    }

    protected function getDocType(): string
    {
        return 'AB';
    }

    protected function buildReference(bool $is1st, int $monthNum, int $year): string
    {
        return $is1st ? 'PAYROLL 1ST HALF' : 'PAYROLL 2ND HALF';
    }

    protected function getDocHeaderText(string $classification): string
    {
        return 'PAYROLL ' . $classification;
    }

    /**
     * Format a month number + year into a short reference string.
     * e.g. (11, 2025) → "NOV-2025"
     */
    protected function formatMonthYearReference(int $monthNum, int $year): string
    {
        $months = ['', 'JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN',
                       'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
        $mon = ($monthNum >= 1 && $monthNum <= 12) ? $months[$monthNum] : 'UNK';
        return "{$mon}-{$year}";
    }

    // ── Private: main line-item builder ──────────────────────────────────────

    private function buildLineItems(array $summary, PDO $conn, array $glMap): array
    {
        $summaryId      = (int)$summary['summary_id'];
        $monthPeriod    = strtoupper(trim((string)($summary['month_period']           ?? '')));
        $periodCover    = strtoupper(trim((string)($summary['period_cover']           ?? '')));
        $classRaw       = strtoupper(trim((string)($summary['payroll_classification'] ?? '')));
        $classification = $this->expandClassification($classRaw);
        $companyCodeId  = (int)($summary['company_code_id'] ?? 0);
        $companyCode    = trim((string)($summary['company_code'] ?? ''));
        $companyName    = trim((string)($summary['company_name'] ?? ''));

        $is1st    = $this->is1stPeriod($monthPeriod);
        $monthNum = $this->extractMonthNumber($monthPeriod . ' ' . $periodCover);
        $year     = $this->extractYear($periodCover . ' ' . $monthPeriod);
        $day      = $is1st ? 15 : 30;
        $docDate  = sprintf('%02d/%02d/%04d', $monthNum > 0 ? $monthNum : 1, $day, $year);
        $counter  = $this->resolveCounter($companyCodeId, $is1st, $classification, $conn);
        $reference = $is1st ? 'PAYROLL 1ST HALF' : 'PAYROLL 2ND HALF';

        $docHeader = [
            'counter'         => $counter,
            'doc_date'        => $docDate,
            'posting_date'    => $docDate,
            'doc_type'        => 'AB',
            'period'          => $monthNum > 0 ? (string)$monthNum : '',
            'co_code'         => $companyCode,
            'currency'        => 'PHP',
            'reference'       => $reference,
            'doc_header_text' => 'PAYROLL ' . $classification,
        ];

        $groupLabel = "Summary #{$summaryId} — {$companyName} | {$summary['month_period']}";
        $details    = $this->loadDetails($summaryId, $conn);
        $adjustments = $this->loadAdjustments($summaryId, $conn);
        $textValue   = $this->buildPostingText($periodCover, $docDate);

        $rows      = [];
        $firstRow  = true;
        $totalAmt  = 0.0;
        $lineNum   = 0;   // sequential across all line items in this document

        $makeGlMeta = function (?array $gl, string $fallbackType = 'S'): array {
            $type = strtoupper(trim((string)($gl['account_type'] ?? $fallbackType)));
            if ($type === '') $type = $fallbackType;
            return [
                'account_type'    => $type,
                'spgl_indicator'  => trim((string)($gl['spgl_indicator'] ?? '')),
                'reference_key_3' => trim((string)($gl['reference_key'] ?? '')),
                'account_number'  => trim((string)($gl['account_number'] ?? '')),
                'assignment'      => trim((string)($gl['assignment'] ?? '')),
                'account_name'    => trim((string)($gl['account_name'] ?? '')),
            ];
        };

        // Closure that appends one line-item row
        $addRow = function(
            array  $glMeta,
            string $account,
               $amount,
            string $costCenter   = '',
            string $profitCenter = '',
            string $assignment   = '',
            string $rowType      = 'line_row',
            string $styleTag     = ''
        ) use (&$rows, &$firstRow, &$totalAmt, &$lineNum, $docHeader, $groupLabel, $textValue) {

            $row = $this->blankRow();
            $lineNum++;

            // All rows carry the document header fields
            foreach ($docHeader as $k => $v) $row[$k] = $v;

            if ($firstRow) {
                $firstRow     = false;
                $row['_type'] = 'header_row';
            } else {
                $row['_type'] = $rowType;
            }

            $row['_group_label']    = $groupLabel;
            $row['account_type']    = $glMeta['account_type'] ?? 'S';
            $row['account']         = $account;
            $row['spgl_indicator']  = $glMeta['spgl_indicator'] ?? '';
            $row['cost_center']     = $costCenter;
            $row['profit_center']   = $profitCenter;
            $row['assignment']      = $assignment;
            $row['reference_key_3'] = $glMeta['reference_key_3'] ?? '';
            $row['text']            = $textValue;
            $row['_style_tag']      = $styleTag;

            if ($amount !== '' && $amount !== null) {
                $amt = round((float)$amount, 2);
                $row['amount_in_dc'] = $amt;
                $row['amount_in_lc'] = $amt;
                $totalAmt += $amt;
            }

            $rows[] = $row;
        };

        // ══════════════════════════════════════════════════════════════════
        // GROUP 1 — Per-department items (from tbl_payroll_details)
        // ══════════════════════════════════════════════════════════════════

        // 1. Salaries
        $salGl = $this->findGlByCategory($glMap, ['BASIC SALARY','SALARIES','SALARY'], ['OT','OVERTIME']);
        if ($salGl) {
            $salMeta = $makeGlMeta($salGl, 'S');
            foreach ($details as $d) {
                $amt = (float)$d['gross_income'] - (float)$d['overtime'];
                $addRow($salMeta, $salMeta['account_number'], $amt,
                    $d['cost_center'] ?? '', (string)($d['profit_center'] ?? ''),
                    (string)($d['manning'] ?? ''), 'line_row', 'salary');
            }
        }

        // 2. Salary OT (only departments with OT > 0)
        $otGl = $this->findGlByCategory($glMap, ['SALARY OT','OVERTIME',' OT'], []);
        if ($otGl) {
            $otMeta = $makeGlMeta($otGl, 'S');
            foreach ($details as $d) {
                $ot = (float)$d['overtime'];
                if ($ot > 0.001) {
                    $addRow($otMeta, $otMeta['account_number'], $ot,
                        $d['cost_center'] ?? '', (string)($d['profit_center'] ?? ''),
                        (string)($d['manning'] ?? ''), 'line_row', 'salary_ot');
                }
            }
        }

        // 3. SSS ER per department (sss_er_share + sss_mpf_er + sss_ec_share)
        $sssErGl = $this->findGlByCategory($glMap, ['SSS ER','SSS EMPLOYER'], []);
        if ($sssErGl) {
            $sssErMeta = $makeGlMeta($sssErGl, 'S');
            foreach ($details as $d) {
                $amt = (float)$d['sss_er_share'] + (float)$d['sss_mpf_er'] + (float)$d['sss_ec_share'];
                if (abs($amt) > 0.001) {
                    $addRow($sssErMeta, $sssErMeta['account_number'], $amt,
                        $d['cost_center'] ?? '', (string)($d['profit_center'] ?? ''), $sssErMeta['assignment'],
                        'line_row', 'sss_er');
                }
            }
        }

        // 4. PHIC ER per department
        $phicErGl = $this->findGlByCategory($glMap, ['PHIC ER','PHIC EMPLOYER','PHILHEALTH ER'], []);
        if ($phicErGl) {
            $phicErMeta = $makeGlMeta($phicErGl, 'S');
            foreach ($details as $d) {
                $amt = (float)$d['phic_er_share'];
                if (abs($amt) > 0.001) {
                    $addRow($phicErMeta, $phicErMeta['account_number'], $amt,
                        $d['cost_center'] ?? '', (string)($d['profit_center'] ?? ''), $phicErMeta['assignment'],
                        'line_row', 'phic_er');
                }
            }
        }

        // 5. HDMF ER per department
        $hdmfErGl = $this->findGlByCategory($glMap, ['HDMF ER','HDMF EMPLOYER','PAGIBIG ER'], []);
        if ($hdmfErGl) {
            $hdmfErMeta = $makeGlMeta($hdmfErGl, 'S');
            foreach ($details as $d) {
                $amt = (float)$d['hdmf_er_share'];
                if (abs($amt) > 0.001) {
                    $addRow($hdmfErMeta, $hdmfErMeta['account_number'], $amt,
                        $d['cost_center'] ?? '', (string)($d['profit_center'] ?? ''), $hdmfErMeta['assignment'],
                        'line_row', 'hdmf_er');
                }
            }
        }

        // ══════════════════════════════════════════════════════════════════
        // GROUP 2 — Totals across all departments (employee contributions)
        // ══════════════════════════════════════════════════════════════════

        // 6. SSS Premium: -(sum of sss + sss_mpf across all depts)
        $sssPremGl = $this->findGlByCategory($glMap, ['SSS EE','SSS PREMIUM','SSS EMPLOYEE'], []);
        if ($sssPremGl) {
            $sssPremMeta = $makeGlMeta($sssPremGl, 'S');
            $total = 0.0;
            foreach ($details as $d) $total += (float)$d['sss'] + (float)$d['sss_mpf'];
            if (abs($total) > 0.001) {
                $addRow($sssPremMeta, $sssPremMeta['account_number'], -$total,
                    '', '', $sssPremMeta['assignment'], 'line_row', 'premium');
            }
        }

        // 7. PHIC Premium: -(sum of phic across all depts)
        $phicPremGl = $this->findGlByCategory($glMap, ['PHIC EE','PHIC PREMIUM','PHIC EMPLOYEE','PHILHEALTH EE'], []);
        if ($phicPremGl) {
            $phicPremMeta = $makeGlMeta($phicPremGl, 'S');
            $total = 0.0;
            foreach ($details as $d) $total += (float)$d['phic'];
            if (abs($total) > 0.001) {
                $addRow($phicPremMeta, $phicPremMeta['account_number'], -$total,
                    '', '', $phicPremMeta['assignment'], 'line_row', 'premium');
            }
        }

        // 8. HDMF Premium: -(sum of hdmf + additional_hdmf across all depts)
        $hdmfPremGl = $this->findGlByCategory($glMap, ['HDMF EE','HDMF PREMIUM','HDMF EMPLOYEE','PAGIBIG EE'], []);
        if ($hdmfPremGl) {
            $hdmfPremMeta = $makeGlMeta($hdmfPremGl, 'S');
            $total = 0.0;
            foreach ($details as $d) $total += (float)$d['hdmf'] + (float)$d['additional_hdmf'];
            if (abs($total) > 0.001) {
                $addRow($hdmfPremMeta, $hdmfPremMeta['account_number'], -$total,
                    '', '', $hdmfPremMeta['assignment'], 'line_row', 'premium');
            }
        }

        // 9. WTax: -(sum of wtax across all depts), only if figures exist
        $wtaxGl = $this->findGlByCategory($glMap, ['WTAX','WITHHOLDING TAX','W. TAX','COMPENSATION TAX'], ['REFUND']);
        if ($wtaxGl) {
            $wtaxMeta = $makeGlMeta($wtaxGl, 'S');
            $total = 0.0;
            foreach ($details as $d) $total += (float)$d['wtax'];
            if (abs($total) > 0.001) {
                $addRow($wtaxMeta, $wtaxMeta['account_number'], -$total,
                    '', '', $wtaxMeta['assignment'], 'line_row', 'wtax');
            }
        }

        // ══════════════════════════════════════════════════════════════════
        // GROUP 3 — Deduction-register adjustments (tbl_payroll_adjustments)
        // ══════════════════════════════════════════════════════════════════
        $this->addAdjustmentRows($adjustments, $addRow, $makeGlMeta);

        // ══════════════════════════════════════════════════════════════════
        // TOTAL row — Account 1030610, Assignment BDO, Amount = -sum
        // ══════════════════════════════════════════════════════════════════
        $totalRow = $this->blankRow();
        foreach ($docHeader as $k => $v) $totalRow[$k] = $v;
        $totalRow['_type']        = 'total_row';
        $totalRow['_group_label'] = $groupLabel;
        $totalRow['_style_tag']   = 'bdo_total';
        $bdoGl                    = $this->findGlByAccountNumber($glMap, '1030610');
        $bdoMeta                  = $makeGlMeta($bdoGl, 'S');
        $totalRow['account_type'] = $bdoMeta['account_type'];
        $totalRow['account']      = $bdoMeta['account_number'] !== '' ? $bdoMeta['account_number'] : '1030610';
        $totalRow['spgl_indicator'] = $bdoMeta['spgl_indicator'];
        $totalRow['assignment']   = 'BDO';
        $totalRow['reference_key_3'] = $bdoMeta['reference_key_3'];
        $totalRow['text']         = $textValue;
        $totalRow['amount_in_dc'] = round(-$totalAmt, 2);
        $totalRow['amount_in_lc'] = $totalRow['amount_in_dc'];
        $rows[] = $totalRow;

        return $rows;
    }

    // ── Private: adjustment rows (deduction register) ─────────────────────────

    /**
     * Processes tbl_payroll_adjustments into report rows.
     *
     * Grouping logic:
     *   Account type S (GL) → one total row per category  × -1
     *   Account type D (Customer) / K (Vendor) → one row per employee × -1
     */
    private function addAdjustmentRows(array $adjustments, callable $addRow, callable $makeGlMeta): void
    {
        if (empty($adjustments)) return;

        $loanGroups      = [];
        $customerVendor  = [];
        $otherIncomeDept = [];

        foreach ($adjustments as $adj) {
            $amount = (float)($adj['amount'] ?? 0);
            if (abs($amount) <= 0.001) continue;

            $gl = [
                'account_type'   => $adj['account_type']   ?? '',
                'spgl_indicator' => $adj['spgl_indicator'] ?? '',
                'reference_key'  => $adj['reference_key']  ?? '',
                'account_number' => $adj['account_number'] ?? '',
                'assignment'     => $adj['gl_assignment']  ?? '',
                'account_name'   => $adj['account_name']   ?? '',
            ];

            $acctType = $this->resolveAccountType(
                (string)($adj['category_name'] ?? ''),
                (string)($adj['gl_assignment'] ?? ''),
                (string)($adj['account_type'] ?? '')
            );

            $meta = $makeGlMeta($gl, $acctType);
            $meta['account_type'] = $acctType;

            $account = '';
            if ($acctType === 'D') {
                $account = trim((string)($adj['customer_code'] ?? ''));
            } elseif ($acctType === 'K') {
                $account = trim((string)($adj['vendor_code'] ?? ''));
                if ($account === '') $account = trim((string)($adj['empid'] ?? ''));
            } else {
                $account = trim((string)($adj['account_number'] ?? ''));
            }
            if ($account === '') continue;

            $assignment = trim((string)($adj['gl_assignment'] ?? ''));
            $isTendo = stripos((string)($adj['account_name'] ?? ''), 'TENDO') !== false
                    || stripos((string)($adj['category_name'] ?? ''), 'TENDO') !== false
                    || preg_match('/^TP\d+$/i', trim((string)($adj['description'] ?? ''))) === 1;

            if ($isTendo) {
                $assignment = trim((string)($adj['first_last_name'] ?? ''));
                $addRow($meta, $account, -$amount, '', '', $assignment, 'line_row', 'tendo_pay');
                continue;
            }

            $categoryName    = (string)($adj['category_name'] ?? '');
            $isLoanDeduction = $this->isLoanDeductionCategory($categoryName);
            $isOtherIncome   = $this->isOtherIncomeCategory($categoryName);

            // Customer/Vendor: total same transaction + employee code.
            if ($acctType === 'D' || $acctType === 'K') {
                $groupKey = implode('|', [
                    $acctType,
                    (string)($adj['cat_item_id'] ?? ''),
                    $account,
                ]);
                if (!isset($customerVendor[$groupKey])) {
                    $customerVendor[$groupKey] = [
                        'meta'       => $meta,
                        'account'    => $account,
                        'amount'     => 0.0,
                        'assignment' => $assignment,
                    ];
                }
                $customerVendor[$groupKey]['amount'] += $amount;
                continue;
            }

            // Loan deduction GL accounts: total overall per GL account.
            if ($isLoanDeduction) {
                $groupKey = implode('|', [
                    (string)($adj['account_number'] ?? ''),
                    (string)($meta['account_type'] ?? 'S'),
                ]);
                if (!isset($loanGroups[$groupKey])) {
                    $loanGroups[$groupKey] = [
                        'meta'       => $meta,
                        'account'    => $account,
                        'amount'     => 0.0,
                        'assignment' => $assignment,
                    ];
                }
                $loanGroups[$groupKey]['amount'] += $amount;
                continue;
            }

            // Other income GL accounts: total per department.
            if ($isOtherIncome) {
                $department = trim((string)($adj['employee_department'] ?? ''));
                if ($department === '') $department = $assignment;

                $groupKey = implode('|', [
                    (string)($adj['account_number'] ?? ''),
                    strtoupper($department),
                ]);
                if (!isset($otherIncomeDept[$groupKey])) {
                    $otherIncomeDept[$groupKey] = [
                        'meta'       => $meta,
                        'account'    => $account,
                        'amount'     => 0.0,
                        'assignment' => $department,
                    ];
                }
                $otherIncomeDept[$groupKey]['amount'] += $amount;
                continue;
            }

            // Default S-type behavior: keep per line item.
            $addRow($meta, $account, -$amount, '', '', $assignment);
        }

        foreach ($loanGroups as $g) {
            if (abs((float)$g['amount']) <= 0.001) continue;
            $addRow($g['meta'], $g['account'], -(float)$g['amount'], '', '', (string)$g['assignment'], 'line_row', 'loan_deduction');
        }

        foreach ($otherIncomeDept as $g) {
            if (abs((float)$g['amount']) <= 0.001) continue;
            $addRow($g['meta'], $g['account'], -(float)$g['amount'], '', '', (string)$g['assignment'], 'line_row', 'other_income');
        }

        foreach ($customerVendor as $g) {
            if (abs((float)$g['amount']) <= 0.001) continue;
            $addRow($g['meta'], $g['account'], -(float)$g['amount'], '', '', (string)$g['assignment'], 'line_row', 'customer_vendor');
        }
    }

    // ── Private: data loaders ─────────────────────────────────────────────────

    private function loadDetails(int $summaryId, PDO $conn): array
    {
        $stmt = $conn->prepare(
            "SELECT pd.*,
                    vcc.cost_center,
                    COALESCE(
                        NULLIF(TRIM(vcc.department), ''),
                        apd.department,
                        NULLIF(TRIM(pd.department_name), ''),
                        ''
                    ) AS department
               FROM tbl_payroll_details pd
               LEFT JOIN vw_cost_center vcc ON vcc.cc_id = pd.cc_id
               LEFT JOIN tbl_department pd_dep ON pd_dep.department_id = pd.department_id
               LEFT JOIN db_appraisal.tbl_department apd ON apd.id = pd_dep.central_dept_id
              WHERE pd.summary_id = :sid
              ORDER BY pd.detail_id ASC"
        );
        $stmt->bindValue(':sid', $summaryId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function loadAdjustments(int $summaryId, PDO $conn): array
    {
        $deptSelect = $this->buildEmployeeDepartmentSelect($conn);

        $stmt = $conn->prepare(
            "SELECT pa.ec_id,
                    pa.cat_item_id,
                    pa.description,
                    pa.amount,
                    ec.vendor_code,
                    ec.customer_code,
                    ga.account_number,
                    ga.account_name,
                    ga.account_type,
                    ga.spgl_indicator,
                    ga.assignment  AS gl_assignment,
                    ga.reference_key,
                    c.category_name,
                    e.empid,
                    {$deptSelect}
                    TRIM(CONCAT(
                        COALESCE(e.firstname,''), ' ',
                        COALESCE(e.lastname,'')
                    )) AS first_last_name,
                    TRIM(CONCAT(
                        COALESCE(e.firstname,''), ' ',
                        COALESCE(NULLIF(TRIM(e.middlename),''),''), ' ',
                        COALESCE(e.lastname,'')
                    )) AS full_name
               FROM tbl_payroll_adjustments pa
               LEFT JOIN tbl_employee_codes ec ON ec.ec_id = pa.ec_id
               LEFT JOIN db_appraisal.tbl_employeelist e ON e.id = ec.employee_id
               LEFT JOIN tbl_category_items ci ON ci.cat_item_id = pa.cat_item_id
               LEFT JOIN tbl_gl_accounts ga ON ga.account_id = ci.account_id
               LEFT JOIN tbl_category c ON c.category_id = ci.category_id
              WHERE pa.summary_id = :sid
              ORDER BY c.category_name ASC, pa.ec_id ASC"
        );
        $stmt->bindValue(':sid', $summaryId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function buildEmployeeDepartmentSelect(PDO $conn): string
    {
        $candidates = ['department', 'dept', 'department_name'];
        foreach ($candidates as $col) {
            try {
                $stmt = $conn->prepare(
                    "SELECT COUNT(*)
                       FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = 'db_appraisal'
                        AND TABLE_NAME = 'tbl_employeelist'
                        AND COLUMN_NAME = :col"
                );
                $stmt->bindValue(':col', $col);
                $stmt->execute();
                if ((int)$stmt->fetchColumn() > 0) {
                    return "e.{$col} AS employee_department,";
                }
            } catch (Throwable $e) {
                // best-effort only
            }
        }
        return "'' AS employee_department,";
    }

    /**
     * Loads all active GL accounts joined with their latest category item.
     */
    private function loadGlMap(PDO $conn): array
    {
        $stmt = $conn->query(
            "SELECT ga.account_id,
                    ga.account_number,
                    ga.account_name,
                    ga.account_type,
                    ga.spgl_indicator,
                    ga.assignment,
                    ga.reference_key,
                    c.category_id,
                    c.category_name
               FROM tbl_gl_accounts ga
               LEFT JOIN (
                   SELECT ci1.*
                     FROM tbl_category_items ci1
                    INNER JOIN (
                        SELECT account_id, MAX(cat_item_id) AS max_id
                          FROM tbl_category_items
                         GROUP BY account_id
                    ) latest ON latest.max_id = ci1.cat_item_id
               ) ci ON ci.account_id = ga.account_id
               LEFT JOIN tbl_category c ON c.category_id = ci.category_id
              WHERE ga.account_status = 1"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Private: GL / account-type resolution ─────────────────────────────────

    /**
     * Searches the GL map for the first account whose category_name or
     * account_name contains at least one include keyword and no exclude keyword.
     */
    private function findGlByCategory(array $glMap, array $include, array $exclude): ?array
    {
        foreach ($glMap as $gl) {
            $hayRaw = strtoupper(
                trim((string)($gl['category_name'] ?? '')) . ' ' .
                trim((string)($gl['account_name']  ?? '')) . ' ' .
                trim((string)($gl['reference_key'] ?? ''))
            );
            $hay = $this->normalizeSearchToken($hayRaw);

            $hit = false;
            foreach ($include as $kw) {
                $kwNorm = $this->normalizeSearchToken($kw);
                if ($kwNorm !== '' && strpos($hay, $kwNorm) !== false) { $hit = true; break; }
            }
            if (!$hit) continue;

            foreach ($exclude as $kw) {
                $kwNorm = $this->normalizeSearchToken($kw);
                if ($kwNorm !== '' && strpos($hay, $kwNorm) !== false) { $hit = false; break; }
            }
            if ($hit) return $gl;
        }
        return null;
    }

    private function normalizeSearchToken(string $text): string
    {
        $up = strtoupper(trim($text));
        return (string)preg_replace('/[^A-Z0-9]/', '', $up);
    }

    /**
     * Determines SAP account type (S/D/K) from category name and GL assignment.
     *
     *   D = Customer (debit side: pay item, ATD/LBR, car insurance, HMO)
     *   K = Vendor   (credit side: vale)
     *   S = GL       (everything else)
     *
     * GL assignment field ("Customer" / "Vendor") is checked first as it is
     * the most authoritative source.
     */
    private function resolveAccountType(string $categoryName, string $glAssignment, string $glAccountType = ''): string
    {
        $type = strtoupper(trim($glAccountType));
        if (in_array($type, ['S', 'D', 'K'], true)) return $type;

        $assign = strtoupper(trim($glAssignment));
        if (in_array($assign, ['S', 'D', 'K'], true)) return $assign;
        if (strpos($assign, 'CUSTOMER') !== false) return 'D';
        if (strpos($assign, 'VENDOR')   !== false) return 'K';

        $cat = strtoupper(trim($categoryName));
        if (strpos($cat, 'PAY ITEM')      !== false) return 'D';
        if (strpos($cat, 'PAYITEM')       !== false) return 'D';
        if (strpos($cat, 'VALE')          !== false) return 'K';
        if (strpos($cat, 'ATD')           !== false) return 'D';
        if (strpos($cat, 'LBR')           !== false) return 'D';
        if (strpos($cat, 'CAR INSURANCE') !== false) return 'D';
        if (strpos($cat, 'CAR INS')       !== false) return 'D';
        if (strpos($cat, 'HMO')           !== false) return 'D';

        return 'S';
    }

    private function findGlByAccountNumber(array $glMap, string $accountNumber): ?array
    {
        $needle = trim($accountNumber);
        if ($needle === '') return null;

        foreach ($glMap as $gl) {
            if (trim((string)($gl['account_number'] ?? '')) === $needle) {
                return $gl;
            }
        }
        return null;
    }

    private function isLoanDeductionCategory(string $categoryName): bool
    {
        $cat = strtoupper(trim($categoryName));
        if ($cat === '') return false;
        return strpos($cat, 'LOAN DEDUCTION') !== false
            || strpos($cat, 'LOAN DEDUCTIONS') !== false
            || strpos($cat, 'LOANS') !== false;
    }

    private function isOtherIncomeCategory(string $categoryName): bool
    {
        $cat = strtoupper(trim($categoryName));
        if ($cat === '') return false;
        return strpos($cat, 'OTHER INCOME') !== false;
    }

    // ── Private: row template ─────────────────────────────────────────────────

    private function blankRow(): array
    {
        $row = [];
        foreach (self::EXPORT_KEYS as $k) $row[$k] = '';
        $row['_type']        = 'line_row';
        $row['_group_label'] = '';
        $row['_style_tag']   = '';
        return $row;
    }

    // ── Private: classification expansion ────────────────────────────────────

    /**
     * Format a "MM/DD/YYYY" doc_date into "MMM DD" for the TEXT FTP suffix.
     * Example: "10/30/2025" → "OCT 30"
     */
    private function formatPayoutDate(string $docDate): string
    {
        $months = [
            '01'=>'JAN','02'=>'FEB','03'=>'MAR','04'=>'APR',
            '05'=>'MAY','06'=>'JUN','07'=>'JUL','08'=>'AUG',
            '09'=>'SEP','10'=>'OCT','11'=>'NOV','12'=>'DEC',
        ];
        $parts = explode('/', $docDate);
        if (count($parts) < 2) return $docDate;
        $mon = $months[str_pad($parts[0], 2, '0', STR_PAD_LEFT)] ?? $parts[0];
        $day = ltrim($parts[1], '0') ?: '0';
        return "{$mon} {$day}";
    }

    private function buildPostingText(string $periodCover, string $docDate): string
    {
        $cover = strtoupper(trim(str_replace(',', '', $periodCover)));
        if ($cover === '') $cover = strtoupper($this->formatPayoutDate($docDate));
        $payoutDateText = $this->formatPayoutDate($docDate);
        return "SALARY FTP {$cover} | {$payoutDateText} PAYOUT";
    }

    private function expandClassification(string $classification): string
    {
        $map = [
            'WHSE'      => 'WAREHOUSE', 'WH'    => 'WAREHOUSE',
            'WRHS'      => 'WAREHOUSE', 'MGR'   => 'MANAGER',
            'MNGR'      => 'MANAGER',   'MGMT'  => 'MANAGER',
            'PRO'       => 'PROMO',     'OFC'   => 'OFFICE',
            'OFF'       => 'OFFICE',    'OFFICE' => 'OFFICE',
            'MANAGER'   => 'MANAGER',   'WAREHOUSE' => 'WAREHOUSE',
            'PROMO'     => 'PROMO',
        ];
        return $map[strtoupper(trim($classification))] ?? strtoupper(trim($classification));
    }

    // ── Private: counter resolution ───────────────────────────────────────────

    private function resolveCounter(int $companyCodeId, bool $is1st, string $classification, PDO $conn): string
    {
        if ($companyCodeId <= 0) return '';

        $classification = $this->expandClassification($classification);
        $periodKw       = $is1st ? '1ST' : '2ND';
        $baseWhere      = "WHERE company_code_id = :cid";

        // Strategy 1 & 2: company + period + classification (with/without status filter)
        if ($classification !== '') {
            foreach ([true, false] as $activeOnly) {
                $sql = "SELECT counter_code FROM tbl_counter {$baseWhere}
                          AND UPPER(counter_name) LIKE :period
                          AND UPPER(counter_name) LIKE :class"
                     . ($activeOnly ? " AND counter_status = 1" : "")
                     . " ORDER BY counter_code ASC LIMIT 1";
                $stmt = $conn->prepare($sql);
                $stmt->bindValue(':cid',    $companyCodeId, PDO::PARAM_INT);
                $stmt->bindValue(':period', "%{$periodKw}%");
                $stmt->bindValue(':class',  "%{$classification}%");
                $stmt->execute();
                $val = $stmt->fetchColumn();
                if ($val !== false) return (string)$val;
            }

            // Strategy 3: company + classification only
            $stmt = $conn->prepare(
                "SELECT counter_code FROM tbl_counter {$baseWhere}
                   AND UPPER(counter_name) LIKE :class
                 ORDER BY counter_code ASC LIMIT 1"
            );
            $stmt->bindValue(':cid',   $companyCodeId, PDO::PARAM_INT);
            $stmt->bindValue(':class', "%{$classification}%");
            $stmt->execute();
            $val = $stmt->fetchColumn();
            if ($val !== false) return (string)$val;
        }

        // Strategy 4: company + period only
        $stmt = $conn->prepare(
            "SELECT counter_code FROM tbl_counter {$baseWhere}
               AND UPPER(counter_name) LIKE :period
             ORDER BY counter_code ASC LIMIT 1"
        );
        $stmt->bindValue(':cid',    $companyCodeId, PDO::PARAM_INT);
        $stmt->bindValue(':period', "%{$periodKw}%");
        $stmt->execute();
        $val = $stmt->fetchColumn();
        return $val !== false ? (string)$val : '';
    }

    // ── Private: date helpers ─────────────────────────────────────────────────

    private function is1stPeriod(string $text): bool
    {
        return stripos($text, '1ST') !== false
            || preg_match('/-\s*1\b/', $text) === 1
            || preg_match('/\bPERIOD\s+1\b/i', $text) === 1;
    }

    private function extractMonthNumber(string $text): int
    {
        $upper = strtoupper($text);
        $map   = [
            'JANUARY'  => 1,  'FEBRUARY'  => 2,  'MARCH'    => 3,
            'APRIL'    => 4,  'MAY'       => 5,  'JUNE'     => 6,
            'JULY'     => 7,  'AUGUST'    => 8,  'SEPTEMBER'=> 9,
            'OCTOBER'  => 10, 'NOVEMBER'  => 11, 'DECEMBER' => 12,
            'JAN'      => 1,  'FEB'       => 2,  'MAR'      => 3,
            'APR'      => 4,  'JUN'       => 6,  'JUL'      => 7,
            'AUG'      => 8,  'SEP'       => 9,  'OCT'      => 10,
            'NOV'      => 11, 'DEC'       => 12,
        ];
        foreach ($map as $name => $num) {
            if (strpos($upper, $name) !== false) return $num;
        }
        return 0;
    }

    private function extractYear(string $text): int
    {
        if (preg_match('/\b(20\d{2})\b/', $text, $m)) return (int)$m[1];
        return (int)date('Y');
    }

    // ── Debug helper ──────────────────────────────────────────────────────────

    public function getDebugInfo(int $summaryId): array
    {
        $conn = $this->connect();

        $stmt = $conn->prepare(
            "SELECT ps.summary_id, ps.month_period, ps.period_cover,
                    ps.payroll_classification,
                    cc.company_code, cc.code_id AS company_code_id
               FROM tbl_payroll_summary ps
               LEFT JOIN tbl_company_code cc ON cc.code_id = ps.company_code_id
              WHERE ps.summary_id = :id"
        );
        $stmt->bindValue(':id', $summaryId, PDO::PARAM_INT);
        $stmt->execute();
        $summary = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$summary) return ['error' => "Summary ID {$summaryId} not found."];

        $monthPeriod       = strtoupper(trim((string)($summary['month_period']           ?? '')));
        $periodCover       = strtoupper(trim((string)($summary['period_cover']           ?? '')));
        $classificationRaw = strtoupper(trim((string)($summary['payroll_classification'] ?? '')));
        $classification    = $this->expandClassification($classificationRaw);
        $companyCodeId     = (int)($summary['company_code_id'] ?? 0);
        $is1st             = $this->is1stPeriod($monthPeriod);

        $stmt2 = $conn->prepare(
            "SELECT counter_id, counter_code, counter_name, company_code_id, counter_status
               FROM tbl_counter WHERE company_code_id = :cid ORDER BY counter_code ASC"
        );
        $stmt2->bindValue(':cid', $companyCodeId, PDO::PARAM_INT);
        $stmt2->execute();

        return [
            'summary'              => $summary,
            'derived'              => [
                'month_period_upper'  => $monthPeriod,
                'period_cover_upper'  => $periodCover,
                'classification_raw'  => $classificationRaw,
                'classification_used' => $classification,
                'is_1st_period'       => $is1st,
                'period_keyword'      => $is1st ? '1ST' : '2ND',
                'company_code_id'     => $companyCodeId,
            ],
            'counters_for_company' => $stmt2->fetchAll(PDO::FETCH_ASSOC),
            'resolved_counter'     => $this->resolveCounter($companyCodeId, $is1st, $classification, $conn),
        ];
    }
}
?>
