<?php
require_once 'core/Database.php';
require_once __DIR__ . '/PayrollUpload.php';
require_once 'vendor/autoload.php';
require_once __DIR__ . '/../core/PayrollReportPeriod.php';
require_once __DIR__ . '/../core/PayrollReportGl.php';
require_once __DIR__ . '/../core/PayrollReportCounter.php';
require_once __DIR__ . '/../core/PayrollReportExcelWriter.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PayrollReport extends Database
{
    // -- Public API ------------------------------------------------------------

    public function getSummaries(): array
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT summary_id,
                    month_period,
                    period_cover,
                    payroll_classification,
                    run_type,
                    uploaded_at,
                    company_name,
                    company_code,
                    company_code_id
               FROM vw_payroll_summary
              ORDER BY uploaded_at DESC"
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
            "SELECT summary_id,
                    company_code_id,
                    month_period,
                    period_cover,
                    payroll_classification,
                    run_type,
                    uploaded_at,
                    company_name,
                    company_code
               FROM vw_payroll_summary
              WHERE summary_id = :sid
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
            "SELECT detail_id,
                    department_resolved AS department,
                    COALESCE(cost_center, '') AS cost_center,
                    manning,
                    overtime,
                    gross_income,
                    sss,
                    sss_mpf,
                    phic,
                    hdmf,
                    additional_hdmf,
                    wtax,
                    sss_cal_loan_total,
                    hdmf_cal_loan_total,
                    other_loan_deductions,
                    total_deductions,
                    net_pay,
                    sss_ec_share,
                    sss_er_share,
                    sss_mpf_er,
                    phic_er_share,
                    hdmf_er_share
               FROM vw_payroll_details_enriched
              WHERE summary_id = :sid
              ORDER BY detail_id ASC"
        );
        $rStmt->bindValue(':sid', $summaryId, PDO::PARAM_INT);
        $rStmt->execute();
        $registerRows = $rStmt->fetchAll(PDO::FETCH_ASSOC);

        $dStmt = $conn->prepare(
            "SELECT ec_id,
                    description,
                    amount,
                    vendor_code,
                    customer_code,
                    empid,
                    employee_name,
                    label
               FROM vw_payroll_adjustments_enriched
              WHERE summary_id = :sid
              ORDER BY ec_id ASC, adjustment_id ASC"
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
            "SELECT detail_id,
                    department_resolved AS department_label
               FROM vw_payroll_details_enriched
              WHERE summary_id = :sid
                AND (cc_id IS NULL OR cc_id = 0)"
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
     * Payroll detail departments that still have no cost center after backfill from maintenance.
     * Export / preview should be blocked until these are mapped in Cost Center maintenance.
     *
     * @param int[] $summaryIds
     * @return list<array{summary_id:int, department:string}>
     */
    public function findCostCenterExportViolations(array $summaryIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $summaryIds),
            static fn ($v) => $v > 0
        )));
        if ($ids === []) {
            return [];
        }

        $conn         = $this->connect();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $conn->prepare(
            "SELECT summary_id, company_code_id
               FROM vw_payroll_summary
              WHERE summary_id IN ({$placeholders})"
        );
        $stmt->execute($ids);
        $summaries = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $violations = [];
        $seen       = [];

        foreach ($summaries as $sum) {
            $sid = (int)($sum['summary_id'] ?? 0);
            $cid = (int)($sum['company_code_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            if ($cid > 0) {
                $this->backfillCostCentersForSummary($sid, $cid, $conn);
            }

            $rStmt = $conn->prepare(
                "SELECT DISTINCT TRIM(department_resolved) AS dept
                   FROM vw_payroll_details_enriched
                  WHERE summary_id = :sid
                    AND TRIM(COALESCE(cost_center, '')) = ''
                    AND TRIM(COALESCE(department_resolved, '')) <> ''"
            );
            $rStmt->bindValue(':sid', $sid, PDO::PARAM_INT);
            $rStmt->execute();

            foreach ($rStmt->fetchAll(PDO::FETCH_COLUMN) as $deptRaw) {
                $dept = trim((string)$deptRaw);
                if ($dept === '') {
                    continue;
                }
                $key = $sid . "\0" . strtolower($dept);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key]           = true;
                $violations[] = [
                    'summary_id'  => $sid,
                    'department'  => $dept,
                ];
            }
        }

        return $violations;
    }

    /**
     * @param list<array{summary_id:int, department:string}> $violations
     * @return string[]
     */
    public static function costCenterViolationDetailLines(array $violations): array
    {
        return array_values(array_map(
            static fn (array $v) => 'Summary #' . (int)$v['summary_id'] . ' — ' . ($v['department'] ?? ''),
            $violations
        ));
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
            "SELECT summary_id,
                    month_period,
                    period_cover,
                    payroll_classification,
                    company_code,
                    company_name,
                    company_code_id
               FROM vw_payroll_summary
              WHERE summary_id IN ({$placeholders})
              ORDER BY uploaded_at ASC"
        );
        $stmt->execute(array_values($summaryIds));

        $glMap = PayrollReportGl::loadMap($conn);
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
        PayrollReportExcelWriter::writeSheetFromRows($sheet, $rows);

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
        PayrollReportExcelWriter::writeSheetFromRows($sheet1, $reportRows);

        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Accrual');
        PayrollReportExcelWriter::writeSheetFromRows($sheet2, $accrualRows);

        $spreadsheet->setActiveSheetIndex(0);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"{$filename}.xlsx\"");
        header('Cache-Control: max-age=0');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    // -- Protected hook methods (overridable by subclasses like Accrual) ------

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
        $classification = PayrollReportPeriod::expandClassification($classRaw);
        $companyCodeId  = (int)($summary['company_code_id'] ?? 0);
        $companyCode    = trim((string)($summary['company_code'] ?? ''));

        $is1st    = PayrollReportPeriod::is1stPeriod($monthPeriod);
        $monthNum = PayrollReportPeriod::extractMonthNumber($monthPeriod . ' ' . $periodCover);
        $year     = PayrollReportPeriod::extractYear($periodCover . ' ' . $monthPeriod);
        $day      = PayrollReportPeriod::getPayrollDay($is1st, $monthNum, $year);
        $docDate  = sprintf('%02d/%02d/%04d', $monthNum > 0 ? $monthNum : 1, $day, $year);
        $counter  = PayrollReportCounter::resolve($companyCodeId, $is1st, $classification, $conn);

        $row = PayrollReportExcelWriter::blankRow();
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
     * e.g. (11, 2025) ? "NOV-2025"
     */
    protected function formatMonthYearReference(int $monthNum, int $year): string
    {
        return PayrollReportPeriod::formatMonthYearReference($monthNum, $year);
    }

    // -- Private: main line-item builder --------------------------------------

    private function buildLineItems(array $summary, PDO $conn, array $glMap): array
    {
        $summaryId      = (int)$summary['summary_id'];
        $monthPeriod    = strtoupper(trim((string)($summary['month_period']           ?? '')));
        $periodCover    = strtoupper(trim((string)($summary['period_cover']           ?? '')));
        $classRaw       = strtoupper(trim((string)($summary['payroll_classification'] ?? '')));
        $classification = PayrollReportPeriod::expandClassification($classRaw);
        $companyCodeId  = (int)($summary['company_code_id'] ?? 0);
        $companyCode    = trim((string)($summary['company_code'] ?? ''));
        $companyName    = trim((string)($summary['company_name'] ?? ''));

        $is1st    = PayrollReportPeriod::is1stPeriod($monthPeriod);
        $monthNum = PayrollReportPeriod::extractMonthNumber($monthPeriod . ' ' . $periodCover);
        $year     = PayrollReportPeriod::extractYear($periodCover . ' ' . $monthPeriod);
        $day      = PayrollReportPeriod::getPayrollDay($is1st, $monthNum, $year);
        $docDate  = sprintf('%02d/%02d/%04d', $monthNum > 0 ? $monthNum : 1, $day, $year);
        $counter  = PayrollReportCounter::resolve($companyCodeId, $is1st, $classification, $conn);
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
        $textValue   = PayrollReportPeriod::buildPostingText($periodCover, $docDate);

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

            $row = PayrollReportExcelWriter::blankRow();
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

        // ------------------------------------------------------------------
        // GROUP 1 — Per-department items (from tbl_payroll_details)
        // ------------------------------------------------------------------

        // 1. Salaries
        $salGl = PayrollReportGl::findByCategory($glMap, ['BASIC SALARY','SALARIES','SALARY'], ['OT','OVERTIME']);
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
        $otGl = PayrollReportGl::findByCategory($glMap, ['SALARY OT','OVERTIME',' OT'], []);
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
        $sssErGl = PayrollReportGl::findByCategory($glMap, ['SSS ER','SSS EMPLOYER'], []);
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
        $phicErGl = PayrollReportGl::findByCategory($glMap, ['PHIC ER','PHIC EMPLOYER','PHILHEALTH ER'], []);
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
        $hdmfErGl = PayrollReportGl::findByCategory($glMap, ['HDMF ER','HDMF EMPLOYER','PAGIBIG ER'], []);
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

        // ------------------------------------------------------------------
        // GROUP 2 — Totals across all departments (employee contributions)
        // ------------------------------------------------------------------

        // 6. WTax (compensation withholding): -(sum of wtax across all depts) — before SSS/PHIC/HDMF premiums
        $wtaxGl = PayrollReportGl::findByCategory($glMap, ['WTAX','WITHHOLDING TAX','W. TAX','COMPENSATION TAX'], ['REFUND']);
        if ($wtaxGl) {
            $wtaxMeta = $makeGlMeta($wtaxGl, 'S');
            $total = 0.0;
            foreach ($details as $d) {
                $total += (float)$d['wtax'];
            }
            if (abs($total) > 0.001) {
                $addRow($wtaxMeta, $wtaxMeta['account_number'], -$total,
                    '', '', $wtaxMeta['assignment'], 'line_row', 'wtax');
            }
        }

        // 7. SSS Premium: -(sum of sss + sss_mpf across all depts)
        $sssPremGl = PayrollReportGl::findByCategory($glMap, ['SSS EE','SSS PREMIUM','SSS EMPLOYEE'], []);
        if ($sssPremGl) {
            $sssPremMeta = $makeGlMeta($sssPremGl, 'S');
            $total = 0.0;
            foreach ($details as $d) $total += (float)$d['sss'] + (float)$d['sss_mpf'];
            if (abs($total) > 0.001) {
                $addRow($sssPremMeta, $sssPremMeta['account_number'], -$total,
                    '', '', $sssPremMeta['assignment'], 'line_row', 'premium');
            }
        }

        // 8. PHIC Premium: -(sum of phic across all depts)
        $phicPremGl = PayrollReportGl::findByCategory($glMap, ['PHIC EE','PHIC PREMIUM','PHIC EMPLOYEE','PHILHEALTH EE'], []);
        if ($phicPremGl) {
            $phicPremMeta = $makeGlMeta($phicPremGl, 'S');
            $total = 0.0;
            foreach ($details as $d) $total += (float)$d['phic'];
            if (abs($total) > 0.001) {
                $addRow($phicPremMeta, $phicPremMeta['account_number'], -$total,
                    '', '', $phicPremMeta['assignment'], 'line_row', 'premium');
            }
        }

        // 9. HDMF Premium: -(sum of hdmf + additional_hdmf across all depts)
        $hdmfPremGl = PayrollReportGl::findByCategory($glMap, ['HDMF EE','HDMF PREMIUM','HDMF EMPLOYEE','PAGIBIG EE'], []);
        if ($hdmfPremGl) {
            $hdmfPremMeta = $makeGlMeta($hdmfPremGl, 'S');
            $total = 0.0;
            foreach ($details as $d) $total += (float)$d['hdmf'] + (float)$d['additional_hdmf'];
            if (abs($total) > 0.001) {
                $addRow($hdmfPremMeta, $hdmfPremMeta['account_number'], -$total,
                    '', '', $hdmfPremMeta['assignment'], 'line_row', 'premium');
            }
        }

        // ------------------------------------------------------------------
        // GROUP 3 — Deduction-register adjustments (tbl_payroll_adjustments)
        // ------------------------------------------------------------------
        $this->addAdjustmentRows($adjustments, $addRow, $makeGlMeta);

        // ------------------------------------------------------------------
        // TOTAL row — Account 1030610, Assignment BDO, Amount = -sum
        // ------------------------------------------------------------------
        $totalRow = PayrollReportExcelWriter::blankRow();
        foreach ($docHeader as $k => $v) $totalRow[$k] = $v;
        $totalRow['_type']        = 'total_row';
        $totalRow['_group_label'] = $groupLabel;
        $totalRow['_style_tag']   = 'bdo_total';
        $bdoGl                    = PayrollReportGl::findByAccountNumber($glMap, '1030610');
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

    // -- Private: adjustment rows (deduction register) -------------------------

    /**
     * Processes tbl_payroll_adjustments into report rows.
     *
     * Grouping logic:
     *   Account type S (GL) ? one total row per category  × -1
     *   Account type D (Customer) / K (Vendor) ? one row per employee × -1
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

            $acctType = PayrollReportGl::resolveAccountType(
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
            $isLoanDeduction = PayrollReportGl::isLoanDeductionCategory($categoryName);
            $isOtherIncome   = PayrollReportGl::isOtherIncomeCategory($categoryName);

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
            $premTag = PayrollReportGl::adjustmentLooksLikeEmployeePremium($adj) ? 'premium' : '';
            $addRow($meta, $account, -$amount, '', '', $assignment, 'line_row', $premTag);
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

    // -- Private: data loaders -------------------------------------------------

    private function loadDetails(int $summaryId, PDO $conn): array
    {
        $stmt = $conn->prepare(
            "SELECT detail_id,
                    summary_id,
                    cc_id,
                    department_id,
                    department_name,
                    manning,
                    overtime,
                    gross_income,
                    sss,
                    sss_mpf,
                    phic,
                    hdmf,
                    additional_hdmf,
                    wtax,
                    sss_cal_loan_total,
                    hdmf_cal_loan_total,
                    other_loan_deductions,
                    total_deductions,
                    net_pay,
                    sss_ec_share,
                    sss_er_share,
                    sss_mpf_er,
                    phic_er_share,
                    hdmf_er_share,
                    cost_center,
                    department_resolved AS department
               FROM vw_payroll_details_enriched
              WHERE summary_id = :sid
              ORDER BY detail_id ASC"
        );
        $stmt->bindValue(':sid', $summaryId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function loadAdjustments(int $summaryId, PDO $conn): array
    {
        $deptSelect = $this->buildEmployeeDepartmentSelect($conn);

        $stmt = $conn->prepare(
            "SELECT v.ec_id,
                    v.cat_item_id,
                    v.description,
                    v.amount,
                    v.vendor_code,
                    v.customer_code,
                    v.account_number,
                    v.account_name,
                    v.account_type,
                    v.spgl_indicator,
                    v.gl_assignment,
                    v.reference_key,
                    v.category_name,
                    v.empid,
                    {$deptSelect}
                    v.first_last_name,
                    v.employee_name AS full_name
               FROM vw_payroll_adjustments_enriched v
               LEFT JOIN db_appraisal.tbl_employeelist e ON e.id = v.employee_id
              WHERE v.summary_id = :sid
              ORDER BY v.category_name ASC, v.ec_id ASC"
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

    // -- Debug helper ----------------------------------------------------------

    public function getDebugInfo(int $summaryId): array
    {
        $conn = $this->connect();

        $stmt = $conn->prepare(
            "SELECT summary_id, month_period, period_cover,
                    payroll_classification,
                    company_code, company_code_id
               FROM vw_payroll_summary
              WHERE summary_id = :id"
        );
        $stmt->bindValue(':id', $summaryId, PDO::PARAM_INT);
        $stmt->execute();
        $summary = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$summary) return ['error' => "Summary ID {$summaryId} not found."];

        $monthPeriod       = strtoupper(trim((string)($summary['month_period']           ?? '')));
        $periodCover       = strtoupper(trim((string)($summary['period_cover']           ?? '')));
        $classificationRaw = strtoupper(trim((string)($summary['payroll_classification'] ?? '')));
        $classification    = PayrollReportPeriod::expandClassification($classificationRaw);
        $companyCodeId     = (int)($summary['company_code_id'] ?? 0);
        $is1st             = PayrollReportPeriod::is1stPeriod($monthPeriod);

        $stmt2 = $conn->prepare(
            "SELECT counter_id, counter_code, counter_name, company_code_id, counter_status
               FROM vw_counter WHERE company_code_id = :cid ORDER BY counter_code ASC"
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
            'resolved_counter'     => PayrollReportCounter::resolve($companyCodeId, $is1st, $classification, $conn),
        ];
    }
}
?>
