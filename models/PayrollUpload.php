<?php
require_once 'core/Database.php';
require_once 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

class PayrollUpload extends Database
{
    // ── PUBLIC API ──────────────────────────────────────────────────────────

    /**
     * Parse the Excel file and return header + per-department body data.
     * Nothing is written to the database here.
     */
    public function parseExcel(string $filePath): array
    {
        try {
            $spreadsheet = IOFactory::load($filePath);
            $sheet       = $spreadsheet->getActiveSheet();

            // ── Header cells ────────────────────────────────────────────
            $companyRaw     = $this->cell($sheet, 'A1');
            $monthPeriodRaw = $this->cell($sheet, 'B2');
            $periodCoverRaw = $this->cell($sheet, 'B3');
            $runTypeRaw     = $this->cell($sheet, 'B4');

            if ($companyRaw === '' || $monthPeriodRaw === '' || $periodCoverRaw === '' || $runTypeRaw === '') {
                return ['status' => 'error', 'message' => 'Missing required header values.'];
            }

            $companyCodeId = $this->resolveCompanyCodeId($companyRaw);
            if ($companyCodeId <= 0) {
                return ['status' => 'error', 'message' => "Company not found: {$companyRaw}"];
            }

            $parsed = $this->splitPeriodCoverAndClassification($periodCoverRaw);

            $header = [
                'company_name'           => $companyRaw,
                'company_code_id'        => $companyCodeId,
                'month_period'           => trim($monthPeriodRaw),
                'period_cover'           => $parsed['period_cover'],
                'payroll_classification' => $parsed['classification'],
                'run_type'               => trim($runTypeRaw),
            ];

            // ── Cost-center map for this company ────────────────────────
            $ccMap = $this->loadCostCenterMap($companyCodeId);

            // ── Body rows ────────────────────────────────────────────────
            $data       = [];
            $maxRow     = $sheet->getHighestRow();
            $currentDept = null;

            for ($row = 7; $row <= $maxRow; $row++) {
                $cellA = trim((string)$sheet->getCell('A' . $row)->getFormattedValue());

                if (stripos($cellA, 'Department:') === 0) {
                    $currentDept = trim(substr($cellA, strlen('Department:')));
                    continue;
                }

                if (strtoupper($cellA) === 'TOTAL') {
                    break; // grand-total row — stop
                }

                if (strtoupper($cellA) === 'SUB TOTAL' && $currentDept !== null) {
                    $ccResult = $this->resolveCostCenter($currentDept, $ccMap);

                    $data[] = [
                        'department'           => $currentDept,
                        'cost_center'          => $ccResult['cost_center'],
                        'cc_id'                => $ccResult['cc_id'],
                        'cc_found'             => $ccResult['found'],

                        'manning'              => (int)$this->numericCell($sheet, 'B', $row),
                        'overtime'             => $this->numericCell($sheet, 'D', $row),
                        'gross_income'         => $this->numericCell($sheet, 'E', $row),
                        'sss'                  => $this->numericCell($sheet, 'F', $row),
                        'sss_mpf'              => $this->numericCell($sheet, 'G', $row),
                        'phic'                 => $this->numericCell($sheet, 'H', $row),
                        'hdmf'                 => $this->numericCell($sheet, 'I', $row),
                        'additional_hdmf'      => $this->numericCell($sheet, 'J', $row),
                        'wtax'                 => $this->numericCell($sheet, 'K', $row),
                        'sss_cal_loan_total'   => $this->numericCell($sheet, 'L', $row),
                        'hdmf_cal_loan_total'  => $this->numericCell($sheet, 'M', $row),
                        'other_loan_deductions'=> $this->numericCell($sheet, 'N', $row),
                        'total_deductions'     => $this->numericCell($sheet, 'O', $row),
                        'net_pay'              => $this->numericCell($sheet, 'P', $row),
                        'sss_ec_share'         => $this->numericCell($sheet, 'Q', $row),
                        'sss_er_share'         => $this->numericCell($sheet, 'R', $row),
                        'sss_mpf_er'           => $this->numericCell($sheet, 'S', $row),
                        'phic_er_share'        => $this->numericCell($sheet, 'T', $row),
                        'hdmf_er_share'        => $this->numericCell($sheet, 'U', $row),
                    ];

                    $currentDept = null;
                }
            }

            return [
                'status' => 'success',
                'header' => $header,
                'data'   => $data,
            ];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => 'Parse failed: ' . $e->getMessage()];
        }
    }

    /**
     * Save header to tbl_payroll_summary and all department rows to
     * tbl_payroll_details inside a single transaction.
     */
    public function saveSummaryAndDetails(array $header, array $data): array
    {
        $conn = $this->connect();

        try {
            $conn->beginTransaction();

            // Insert summary
            $stmt = $conn->prepare(
                "INSERT INTO tbl_payroll_summary
                    (company_code_id, month_period, period_cover, payroll_classification, run_type)
                 VALUES
                    (:company_code_id, :month_period, :period_cover, :payroll_classification, :run_type)"
            );
            $stmt->bindValue(':company_code_id',       (int)$header['company_code_id'], PDO::PARAM_INT);
            $stmt->bindValue(':month_period',           $header['month_period']);
            $stmt->bindValue(':period_cover',           $header['period_cover']);
            $stmt->bindValue(':payroll_classification', $header['payroll_classification']);
            $stmt->bindValue(':run_type',               $header['run_type']);
            $stmt->execute();
            $summaryId = (int)$conn->lastInsertId();

            // Insert details
            $detailSql = "INSERT INTO tbl_payroll_details
                (summary_id, cc_id, manning, overtime, gross_income,
                 sss, sss_mpf, phic, hdmf, additional_hdmf, wtax,
                 sss_cal_loan_total, hdmf_cal_loan_total, other_loan_deductions,
                 total_deductions, net_pay,
                 sss_ec_share, sss_er_share, sss_mpf_er, phic_er_share, hdmf_er_share)
                VALUES
                (:summary_id, :cc_id, :manning, :overtime, :gross_income,
                 :sss, :sss_mpf, :phic, :hdmf, :additional_hdmf, :wtax,
                 :sss_cal_loan_total, :hdmf_cal_loan_total, :other_loan_deductions,
                 :total_deductions, :net_pay,
                 :sss_ec_share, :sss_er_share, :sss_mpf_er, :phic_er_share, :hdmf_er_share)";

            $dStmt = $conn->prepare($detailSql);

            foreach ($data as $row) {
                $ccId = ($row['cc_id'] > 0) ? (int)$row['cc_id'] : null;
                $dStmt->bindValue(':summary_id',            $summaryId,                   PDO::PARAM_INT);
                $dStmt->bindValue(':cc_id',                 $ccId,                        PDO::PARAM_INT);
                $dStmt->bindValue(':manning',               (int)$row['manning'],         PDO::PARAM_INT);
                $dStmt->bindValue(':overtime',              (float)$row['overtime']);
                $dStmt->bindValue(':gross_income',          (float)$row['gross_income']);
                $dStmt->bindValue(':sss',                   (float)$row['sss']);
                $dStmt->bindValue(':sss_mpf',               (float)$row['sss_mpf']);
                $dStmt->bindValue(':phic',                  (float)$row['phic']);
                $dStmt->bindValue(':hdmf',                  (float)$row['hdmf']);
                $dStmt->bindValue(':additional_hdmf',       (float)$row['additional_hdmf']);
                $dStmt->bindValue(':wtax',                  (float)$row['wtax']);
                $dStmt->bindValue(':sss_cal_loan_total',    (float)$row['sss_cal_loan_total']);
                $dStmt->bindValue(':hdmf_cal_loan_total',   (float)$row['hdmf_cal_loan_total']);
                $dStmt->bindValue(':other_loan_deductions', (float)$row['other_loan_deductions']);
                $dStmt->bindValue(':total_deductions',      (float)$row['total_deductions']);
                $dStmt->bindValue(':net_pay',               (float)$row['net_pay']);
                $dStmt->bindValue(':sss_ec_share',          (float)$row['sss_ec_share']);
                $dStmt->bindValue(':sss_er_share',          (float)$row['sss_er_share']);
                $dStmt->bindValue(':sss_mpf_er',            (float)$row['sss_mpf_er']);
                $dStmt->bindValue(':phic_er_share',         (float)$row['phic_er_share']);
                $dStmt->bindValue(':hdmf_er_share',         (float)$row['hdmf_er_share']);
                $dStmt->execute();
            }

            $conn->commit();

            return [
                'status'     => 'success',
                'summary_id' => $summaryId,
                'saved_rows' => count($data),
            ];
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            return ['status' => 'error', 'message' => 'Save failed: ' . $e->getMessage()];
        }
    }

    // ── Private helpers ─────────────────────────────────────────────────────

    /**
     * Load all cost centers for a company into a map keyed by
     * normalized department name → ['cc_id', 'cost_center'].
     */
    private function loadCostCenterMap(int $companyCodeId): array
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT cc_id, cost_center, department
               FROM vw_cost_center_details
              WHERE company_code_id = :cid
                AND cc_status = 1"
        );
        $stmt->bindValue(':cid', $companyCodeId, PDO::PARAM_INT);
        $stmt->execute();

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key       = $this->normalize((string)$row['department']);
            $map[$key] = [
                'cc_id'       => (int)$row['cc_id'],
                'cost_center' => (string)$row['cost_center'],
            ];
        }
        return $map;
    }

    private function resolveCostCenter(string $deptName, array $ccMap): array
    {
        $key = $this->normalize($deptName);
        if (isset($ccMap[$key])) {
            return [
                'cc_id'       => $ccMap[$key]['cc_id'],
                'cost_center' => $ccMap[$key]['cost_center'],
                'found'       => true,
            ];
        }

        // Partial match fallback
        foreach ($ccMap as $normKey => $entry) {
            if ($key !== '' && (strpos($normKey, $key) !== false || strpos($key, $normKey) !== false)) {
                return [
                    'cc_id'       => $entry['cc_id'],
                    'cost_center' => $entry['cost_center'],
                    'found'       => true,
                ];
            }
        }

        return ['cc_id' => 0, 'cost_center' => 'NOT FOUND', 'found' => false];
    }

    private function resolveCompanyCodeId(string $companyHeader): int
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT code_id, company_code, company_name FROM tbl_company_code"
        );
        $stmt->execute();
        $rows   = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $needle = $this->normalize($companyHeader);

        foreach ($rows as $row) {
            $normName = $this->normalize((string)($row['company_name'] ?? ''));
            $normCode = $this->normalize((string)($row['company_code'] ?? ''));

            if (
                $needle !== '' && (
                    $needle === $normName ||
                    $needle === $normCode ||
                    strpos($needle, $normName) !== false ||
                    strpos($normName, $needle) !== false
                )
            ) {
                return (int)$row['code_id'];
            }
        }
        return 0;
    }

    private function splitPeriodCoverAndClassification(string $raw): array
    {
        $raw     = strtoupper(trim($raw));
        $dashPos = strrpos($raw, '-');

        if ($dashPos === false) {
            return ['period_cover' => $raw, 'classification' => ''];
        }
        return [
            'period_cover'   => trim(substr($raw, 0, $dashPos)),
            'classification' => trim(substr($raw, $dashPos + 1)),
        ];
    }

    private function cell($sheet, string $address): string
    {
        return trim((string)$sheet->getCell($address)->getFormattedValue());
    }

    /**
     * Read a cell and return a float. Handles "-" as 0, strips commas.
     */
    private function numericCell($sheet, string $col, int $row): float
    {
        $raw = trim((string)$sheet->getCell($col . $row)->getFormattedValue());
        if ($raw === '' || $raw === '-') return 0.0;
        $clean = str_replace(',', '', $raw);
        return (float)$clean;
    }

    private function normalize(string $value): string
    {
        return trim((string)preg_replace('/[^A-Z0-9]/', '', strtoupper($value)));
    }
}
