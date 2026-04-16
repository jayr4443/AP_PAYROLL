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
            $deptList = $this->loadDepartmentFlatList();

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
                    $depResolved = $this->resolveDepartmentFields($currentDept, $ccResult, $deptList);

                    $data[] = [
                        'department'           => $currentDept,
                        'cost_center'          => $ccResult['cost_center'],
                        'cc_id'                => $ccResult['cc_id'],
                        'cc_found'             => $ccResult['found'],
                        'department_id'        => $depResolved['department_id'],
                        'department_name'      => $depResolved['department_name'],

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
    /**
     * Check if a payroll run with the same key fields already exists.
     * Keys: company_code_id + month_period + payroll_classification + run_type.
     *
     * @return array|null  Existing summary row, or null if no duplicate.
     */
    public function findDuplicate(array $header): ?array
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare(
                "SELECT ps.summary_id,
                        ps.month_period,
                        ps.period_cover,
                        ps.payroll_classification,
                        ps.run_type,
                        ps.uploaded_at,
                        cc.company_name
                   FROM tbl_payroll_summary ps
                   LEFT JOIN tbl_company_code cc ON cc.code_id = ps.company_code_id
                  WHERE ps.company_code_id      = :cid
                    AND UPPER(ps.month_period)           = UPPER(:month_period)
                    AND UPPER(ps.payroll_classification) = UPPER(:classification)
                    AND UPPER(ps.run_type)               = UPPER(:run_type)
                  ORDER BY ps.uploaded_at DESC
                  LIMIT 1"
            );
            $stmt->execute([
                'cid'            => (int)($header['company_code_id'] ?? 0),
                'month_period'   => trim((string)($header['month_period']           ?? '')),
                'classification' => trim((string)($header['payroll_classification'] ?? '')),
                'run_type'       => trim((string)($header['run_type']               ?? '')),
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            error_log('[PayrollUpload::findDuplicate] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Delete an existing payroll summary and all its child records.
     * Child tables (tbl_payroll_details, tbl_payroll_adjustments) should have
     * ON DELETE CASCADE; this method handles it explicitly as a safety net.
     */
    public function deleteSummary(int $summaryId): void
    {
        $conn = $this->connect();
        $conn->beginTransaction();
        try {
            foreach (['tbl_payroll_adjustments', 'tbl_payroll_details'] as $tbl) {
                $conn->prepare("DELETE FROM {$tbl} WHERE summary_id = :id")
                     ->execute(['id' => $summaryId]);
            }
            $conn->prepare("DELETE FROM tbl_payroll_summary WHERE summary_id = :id")
                 ->execute(['id' => $summaryId]);
            $conn->commit();
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('[PayrollUpload::deleteSummary] ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Save payroll summary, department details, and employee deduction adjustments
     * in a single atomic transaction.
     *
     * @param array $header     Parsed header fields
     * @param array $data       Payroll register rows (Sheet 1)
     * @param array $deductions Deduction register rows (Sheet 2) — optional
     * @param bool  $override   If true and a duplicate exists, delete it first
     */
    public function saveSummaryAndDetails(array $header, array $data, array $deductions = [], bool $override = false): array
    {
        // Delete the existing record before re-inserting if this is an override
        if ($override) {
            $existing = $this->findDuplicate($header);
            if ($existing) {
                $this->deleteSummary((int)$existing['summary_id']);
            }
        }

        $conn = $this->connect();

        try {
            $conn->beginTransaction();

            // ── 1. Insert summary ────────────────────────────────────────────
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

            // ── 2. Insert payroll details (department rows) ──────────────────
            $detailSql = "INSERT INTO tbl_payroll_details
                (summary_id, cc_id, department_id, department_name, manning, overtime, gross_income,
                 sss, sss_mpf, phic, hdmf, additional_hdmf, wtax,
                 sss_cal_loan_total, hdmf_cal_loan_total, other_loan_deductions,
                 total_deductions, net_pay,
                 sss_ec_share, sss_er_share, sss_mpf_er, phic_er_share, hdmf_er_share)
                VALUES
                (:summary_id, :cc_id, :department_id, :department_name, :manning, :overtime, :gross_income,
                 :sss, :sss_mpf, :phic, :hdmf, :additional_hdmf, :wtax,
                 :sss_cal_loan_total, :hdmf_cal_loan_total, :other_loan_deductions,
                 :total_deductions, :net_pay,
                 :sss_ec_share, :sss_er_share, :sss_mpf_er, :phic_er_share, :hdmf_er_share)";

            $dStmt = $conn->prepare($detailSql);

            foreach ($data as $row) {
                $ccId = ($row['cc_id'] > 0) ? (int)$row['cc_id'] : null;
                $depId = isset($row['department_id']) && (int)$row['department_id'] > 0
                    ? (int)$row['department_id']
                    : null;
                $depNameRaw = isset($row['department_name']) ? trim((string)$row['department_name']) : '';
                $depName = $depNameRaw !== ''
                    ? (function_exists('mb_substr') ? mb_substr($depNameRaw, 0, 150) : substr($depNameRaw, 0, 150))
                    : null;

                $dStmt->bindValue(':summary_id',            $summaryId,                   PDO::PARAM_INT);
                $dStmt->bindValue(':cc_id',                 $ccId,                        PDO::PARAM_INT);
                if ($depId === null) {
                    $dStmt->bindValue(':department_id', null, PDO::PARAM_NULL);
                } else {
                    $dStmt->bindValue(':department_id', $depId, PDO::PARAM_INT);
                }
                if ($depName === null || $depName === '') {
                    $dStmt->bindValue(':department_name', null, PDO::PARAM_NULL);
                } else {
                    $dStmt->bindValue(':department_name', $depName);
                }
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

            // ── 3. Insert adjustments (deduction register) ───────────────────
            $adjStats = $this->saveAdjustments($conn, $summaryId, $deductions);

            $conn->commit();

            return [
                'status'       => 'success',
                'summary_id'   => $summaryId,
                'saved_rows'   => count($data),
                'adj_saved'    => $adjStats['saved'],
                'adj_skipped'  => $adjStats['skipped'],
                'adj_skip_emp' => $adjStats['skipped_emp'],  // employee_code → count
                'adj_skip_adj' => $adjStats['skipped_adj'],  // adj_name → count
            ];
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            return ['status' => 'error', 'message' => 'Save failed: ' . $e->getMessage()];
        }
    }

    /**
     * Insert rows into tbl_payroll_adjustments within an existing transaction.
     *
     * Resolution chain per deduction line (cat_item_id lookup):
     *   1. UPPER(reference_key)  exact match
     *   2. UPPER(account_name)   exact match  (reference_key is optional)
     *   3. UPPER(item label)     exact match  (pre-mapped name: China Bank, LBR, Tendopay…)
     *   4. UPPER(mapAdjustmentName(raw)) exact match
     *
     * If none of the four strategies resolves the cat_item_id, the WHOLE
     * submission is rolled back — we never silently drop deduction records.
     *
     * Employee codes not found in tbl_employee_codes are still tracked and
     * reported, but they also cause an error (no silent skipping).
     */
    private function saveAdjustments(PDO $conn, int $summaryId, array $deductions): array
    {
        if (empty($deductions)) {
            return ['saved' => 0, 'skipped' => 0, 'skipped_emp' => [], 'skipped_adj' => []];
        }

        $ecMap  = $this->buildEcIdMap($conn);
        $catMap = $this->buildCatItemMap($conn);   // now indexed by ref_key AND account_name

        $adjSql = "INSERT INTO tbl_payroll_adjustments
                       (summary_id, ec_id, cat_item_id, description, amount)
                   VALUES
                       (:summary_id, :ec_id, :cat_item_id, :description, :amount)";
        $aStmt = $conn->prepare($adjSql);

        $saved       = 0;
        $skippedEmp  = [];
        $unresolved  = [];   // items that could not be matched — causes rollback

        foreach ($deductions as $employee) {
            $empCode  = trim((string)($employee['employee_id'] ?? ''));
            $ecId     = $ecMap[$empCode] ?? null;
            $empItems = $employee['deductions'] ?? [];

            if ($ecId === null) {
                $skippedEmp[$empCode] = ($skippedEmp[$empCode] ?? 0) + count($empItems);
                // Employee not in tbl_employee_codes → unresolvable, will fail
                $unresolved[] = "Employee code '{$empCode}' not found in tbl_employee_codes "
                              . "(affects " . count($empItems) . " deduction line(s)).";
                continue;
            }

            foreach ($empItems as $item) {
                $adjName = trim((string)($item['adjustment_name'] ?? ''));
                $label   = trim((string)($item['label']           ?? ''));

                // ── Strategy 1: raw adjustment name → reference_key or account_name
                $catItemId = $catMap[strtoupper($adjName)] ?? null;

                // ── Strategy 2: label (pre-mapped: China Bank, LBR, Tendopay…)
                if ($catItemId === null && $label !== '') {
                    $catItemId = $catMap[strtoupper($label)] ?? null;
                }

                // ── Strategy 3: apply fallback mapper then look up account_name
                if ($catItemId === null) {
                    $mapped    = $this->mapAdjustmentName($adjName);
                    $catItemId = $catMap[strtoupper($mapped)] ?? null;
                }

                if ($catItemId === null) {
                    $unresolved[] = "Cannot resolve GL account for '{$adjName}'"
                                  . ($label !== '' ? " (label: {$label})" : '')
                                  . " — employee {$empCode}. "
                                  . "Set reference_key, account_name, or assignment in GL Accounts maintenance.";
                    continue;
                }

                $aStmt->bindValue(':summary_id',  $summaryId,   PDO::PARAM_INT);
                $aStmt->bindValue(':ec_id',        $ecId,        PDO::PARAM_INT);
                $aStmt->bindValue(':cat_item_id',  $catItemId,   PDO::PARAM_INT);
                $aStmt->bindValue(':description',  $adjName);
                $aStmt->bindValue(':amount',       (float)$item['amount']);
                $aStmt->execute();
                $saved++;
            }
        }

        // Any unresolved item fails the whole transaction
        if (!empty($unresolved)) {
            $preview = implode("\n", array_slice($unresolved, 0, 15));
            $extra   = count($unresolved) > 15 ? "\n…and " . (count($unresolved) - 15) . " more." : '';
            throw new \RuntimeException(
                "Deduction register has " . count($unresolved) . " unresolvable item(s):\n"
                . $preview . $extra
            );
        }

        return [
            'saved'       => $saved,
            'skipped'     => array_sum($skippedEmp),
            'skipped_emp' => $skippedEmp,
            'skipped_adj' => [],
        ];
    }

    /**
     * Build payroll_code → ec_id lookup.
     * Checks vendor_code, customer_code, and empid (via HR join).
     */
    private function buildEcIdMap(PDO $conn): array
    {
        $stmt = $conn->query(
            "SELECT ec.ec_id, ec.vendor_code, ec.customer_code, e.empid
               FROM tbl_employee_codes ec
               LEFT JOIN db_appraisal.tbl_employeelist e ON e.id = ec.employee_id"
        );

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $ecId = (int)$row['ec_id'];
            foreach (['vendor_code', 'customer_code', 'empid'] as $field) {
                $val = trim((string)($row[$field] ?? ''));
                if ($val !== '' && !isset($map[$val])) {
                    $map[$val] = $ecId;
                }
            }
        }
        return $map;
    }

    /**
     * Build a multi-key lookup: cat_item_id can be found by ANY of:
     *   • UPPER(reference_key)   — primary key (explicit mapping)
     *   • UPPER(account_name)    — fallback (reference_key is OPTIONAL)
     *   • UPPER(assignment)      — tertiary fallback (if meaningful)
     *
     * reference_key IS NOT required — the WHERE clause no longer filters it out.
     */
    private function buildCatItemMap(PDO $conn): array
    {
        $stmt = $conn->query(
            "SELECT ci.cat_item_id,
                    ga.reference_key,
                    ga.account_name,
                    ga.assignment
               FROM tbl_category_items ci
               INNER JOIN tbl_gl_accounts ga ON ga.account_id = ci.account_id
              WHERE ga.account_status = 1
                AND ci.cat_item_status = 1"
        );

        // Assignment values that are generic SAP type codes — not useful as keys
        $skipAssign = ['S', 'D', 'K', 'CUSTOMER', 'VENDOR', 'COST CENTER',
                       'PROFIT CENTER', 'GL ACCOUNT', 'GL', ''];

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $catItemId = (int)$row['cat_item_id'];

            // 1. reference_key (primary)
            $rk = strtoupper(trim((string)($row['reference_key'] ?? '')));
            if ($rk !== '' && !isset($map[$rk])) {
                $map[$rk] = $catItemId;
            }

            // 2. account_name (fallback — covers cases with no reference_key)
            $an = strtoupper(trim((string)($row['account_name'] ?? '')));
            if ($an !== '' && !isset($map[$an])) {
                $map[$an] = $catItemId;
            }

            // 3. assignment (tertiary — only if it's a meaningful specific value)
            $as = strtoupper(trim((string)($row['assignment'] ?? '')));
            if ($as !== '' && !in_array($as, $skipAssign, true) && !isset($map[$as])) {
                $map[$as] = $catItemId;
            }
        }
        return $map;
    }

    // ── Private helpers ─────────────────────────────────────────────────────

    /**
     * Load all cost centers for a company into a lookup that can resolve
     * either department labels or store labels from the payroll sheet.
     */
    private function loadCostCenterMap(int $companyCodeId): array
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT cc_id, cost_center, department, store_name, department_id
               FROM vw_cost_center
              WHERE company_code_id = :cid
                AND cc_status = 1"
        );
        $stmt->bindValue(':cid', $companyCodeId, PDO::PARAM_INT);
        $stmt->execute();

        $lookup = [
            'entries' => [],
            'exact'   => [],
        ];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $did = isset($row['department_id']) ? (int)$row['department_id'] : 0;
            $entry = [
                'cc_id'          => (int)$row['cc_id'],
                'cost_center'    => (string)$row['cost_center'],
                'department_id'  => $did > 0 ? $did : null,
                'keys'           => [],
            ];

            foreach ([(string)($row['department'] ?? ''), (string)($row['store_name'] ?? '')] as $label) {
                $key = $this->normalize($label);
                if ($key === '' || in_array($key, $entry['keys'], true)) {
                    continue;
                }

                $entry['keys'][] = $key;
            }

            if (empty($entry['keys'])) {
                continue;
            }

            $lookup['entries'][] = $entry;
            $entryIndex = array_key_last($lookup['entries']);

            foreach ($entry['keys'] as $key) {
                if (!isset($lookup['exact'][$key])) {
                    $lookup['exact'][$key] = [];
                }

                $lookup['exact'][$key][] = $entryIndex;
            }
        }

        return $lookup;
    }

    private function resolveCostCenter(string $deptName, array $ccLookup): array
    {
        $key = $this->normalize($deptName);
        if ($key === '') {
            return $this->notFoundCostCenter();
        }

        $exactMatches = $ccLookup['exact'][$key] ?? [];
        if (count($exactMatches) === 1) {
            return $this->foundCostCenter($ccLookup['entries'][$exactMatches[0]]);
        }

        $partialMatches = [];
        foreach ($ccLookup['entries'] as $entry) {
            foreach ($entry['keys'] as $entryKey) {
                if ($entryKey === '') {
                    continue;
                }

                if (strpos($entryKey, $key) !== false || strpos($key, $entryKey) !== false) {
                    $partialMatches[$entry['cc_id']] = $entry;
                    break;
                }
            }
        }

        if (count($partialMatches) === 1) {
            return $this->foundCostCenter(array_values($partialMatches)[0]);
        }

        return $this->notFoundCostCenter();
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

    // ── DEDUCTION REGISTER (Sheet 2) ────────────────────────────────────────

    /**
     * Parse sheet index 1 (DEDUCTIONS REGISTER).
     *
     * Returns an array of per-employee records:
     *   [ { employee_id, employee_name, total_deductions, deductions: [...] } ]
     *
     * Each deduction item:
     *   { type_label, adjustment_name, amount }
     *
     * Mapping rules applied here:
     *   - Adjustment Type "External Loan"  → type_label "Pay Item"
     *   - Adjustment Name starts with "ATD" → replace "ATD" prefix with "LBR"
     *   - All other types kept as-is
     */
    public function parseDeductionRegister(string $filePath): array
    {
        try {
            $spreadsheet = IOFactory::load($filePath);

            if ($spreadsheet->getSheetCount() < 2) {
                return ['status' => 'error', 'message' => 'Deduction Register sheet not found.'];
            }

            $sheet  = $spreadsheet->getSheet(1); // "DEDUCTIONS REGISTER"
            $maxRow = $sheet->getHighestRow();

            // Build lookup maps once before walking rows
            $nameMap = $this->buildEmployeeNameMap();
            $glMap   = $this->buildGlAccountMap();     // reference_key → account_name

            $employees = []; // keyed by employee_id during build
            $order     = []; // preserve insertion order

            for ($row = 7; $row <= $maxRow; $row++) {
                $empId = trim((string)$sheet->getCell('A' . $row)->getFormattedValue());

                if ($empId === '' || strtoupper($empId) === 'GRAND TOTAL') {
                    break;
                }

                $adjType = trim((string)$sheet->getCell('C' . $row)->getFormattedValue());
                $adjName = trim((string)$sheet->getCell('D' . $row)->getFormattedValue());
                $amount  = $this->numericCell($sheet, 'F', $row);

                // Priority: GL account_name → fallback mappers
                $glKey     = strtoupper($adjName);
                $typeLabel = isset($glMap[$glKey])
                    ? $glMap[$glKey]                          // GL account_name wins
                    : $this->mapAdjustmentName($adjName);    // ATD/TP/CBS fallback

                // The raw adjustment name is kept for context (shown in the list
                // only when type_label came from the fallback mapper)
                $adjDisplay = $adjName;

                if (!isset($employees[$empId])) {
                    $employees[$empId] = [
                        'employee_id'      => $empId,
                        'employee_name'    => $nameMap[$empId] ?? '',
                        'total_deductions' => 0.0,
                        'deductions'       => [],
                    ];
                    $order[] = $empId;
                }

                $employees[$empId]['total_deductions'] += $amount;
                $employees[$empId]['deductions'][]      = [
                    'label'           => $typeLabel,   // resolved: GL name → fallback mapper
                    'adjustment_name' => $adjDisplay,  // raw column D (for reference)
                    'from_gl'         => isset($glMap[$glKey]), // true if GL account matched
                    'amount'          => $amount,
                ];
            }

            // Return as flat ordered list
            $data = array_map(fn($id) => $employees[$id], $order);

            return ['status' => 'success', 'data' => $data];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => 'Deduction parse failed: ' . $e->getMessage()];
        }
    }

    /**
     * Map adjustment type (column C) to a display label.
     * "External Loan" → "Pay Item"; all others kept as-is.
     */
    private function mapAdjustmentType(string $type): string
    {
        $map = [
            'External Loan' => 'Pay Item',
        ];
        return $map[$type] ?? $type;
    }

    /**
     * Fallback name mapper applied when no GL-account label is found.
     *
     *   ATD → LBR         (e.g. "ATD 085"  → "LBR 085")
     *   TP  → Tendopay    (e.g. "TP63"     → "Tendopay 63")
     *   CBS → China Bank  (e.g. "CBS LOAN" → "China Bank")
     */
    /**
     * Map raw deduction-register adjustment names to their exact GL account_name
     * as stored in tbl_gl_accounts.  This is the final fallback when the name
     * has no reference_key and doesn't match account_name directly.
     *
     * Rules are matched in order; return the EXACT account_name string from GL
     * maintenance so the catMap lookup succeeds.
     */
    private function mapAdjustmentName(string $name): string
    {
        $up = strtoupper(trim($name));

        // ATD-prefixed codes → LBR (GL account_name: "LBR")
        if (str_starts_with($up, 'ATD')) return 'LBR';

        // TP followed by digits → TENDO PAY (GL account_name: "TENDO PAY")
        if (preg_match('/^TP\d+$/i', $name)) return 'TENDO PAY';

        // CBS-prefixed codes → CHINABANK EE LOAN (GL account_name: "CHINABANK EE LOAN")
        if (str_starts_with($up, 'CBS')) return 'CHINABANK EE LOAN';

        // PAYITEM followed by optional digits → PAY ITEM (GL account_name: "PAY ITEM")
        if (preg_match('/^PAYITEM\d*$/i', $name)) return 'PAY ITEM';

        // VALE followed by digits → VALE (GL account_name: "VALE")
        if (preg_match('/^VALE\d+$/i', $name)) return 'VALE';

        // HDMF Additional / Addl / Add'l → HDMF PREMIUM (GL account_name: "HDMF PREMIUM")
        if (preg_match('/^HDMF\s*(ADDITIONAL|ADD\'?L|ADDL)/i', $name)) return 'HDMF PREMIUM';

        return $name;
    }

    /**
     * Load code → full_name from vw_employee_codes.
     *
     * The Excel payroll ID (e.g. "CBK00013") can be stored in ANY of three
     * fields depending on the company's setup, so we index all of them:
     *   • empid         – HR system employee ID (most likely match)
     *   • vendor_code   – AP payroll code
     *   • customer_code – AR payroll code
     *
     * We also query tbl_employeelist directly as a fallback so that
     * employees not yet linked in tbl_employee_codes can still be resolved.
     */
    private function buildEmployeeNameMap(): array
    {
        $map = [];
        try {
            $conn = $this->connect();

            // Primary: view that joins tbl_employee_codes ↔ tbl_employeelist
            $stmt = $conn->query(
                "SELECT empid, vendor_code, customer_code, full_name
                   FROM vw_employee_codes"
            );
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $name = trim((string)($row['full_name'] ?? ''));
                foreach (['empid', 'vendor_code', 'customer_code'] as $field) {
                    $val = trim((string)($row[$field] ?? ''));
                    if ($val !== '' && $name !== '') $map[$val] = $name;
                }
            }

            // Fallback: query tbl_employeelist directly by empid
            // Covers employees not yet linked in tbl_employee_codes
            $stmt2 = $conn->query(
                "SELECT empid,
                        TRIM(CONCAT(
                            firstname, ' ',
                            COALESCE(NULLIF(TRIM(middlename),''), ''), ' ',
                            lastname
                        )) AS full_name
                   FROM db_appraisal.tbl_employeelist
                  WHERE empid IS NOT NULL AND empid <> ''"
            );
            foreach ($stmt2->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $code = trim((string)($row['empid']     ?? ''));
                $name = trim((string)($row['full_name'] ?? ''));
                // Only fill in if not already resolved from the view
                if ($code !== '' && $name !== '' && !isset($map[$code])) {
                    $map[$code] = $name;
                }
            }
        } catch (Throwable $e) {
            // best-effort; don't fail the parse
        }
        return $map;
    }

    /**
     * Load reference_key → account_name from tbl_gl_accounts.
     * Keys are stored upper-cased for case-insensitive matching.
     */
    private function buildGlAccountMap(): array
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->query(
                "SELECT reference_key, account_name
                   FROM tbl_gl_accounts
                  WHERE reference_key IS NOT NULL
                    AND TRIM(reference_key) != ''
                    AND account_status = 1"
            );

            $map = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $key       = strtoupper(trim((string)$row['reference_key']));
                $map[$key] = trim((string)$row['account_name']);
            }
            return $map;
        } catch (Throwable $e) {
            return []; // best-effort
        }
    }

    private function normalize(string $value): string
    {
        return trim((string)preg_replace('/[^A-Z0-9]/', '', strtoupper($value)));
    }

    private function foundCostCenter(array $entry): array
    {
        $did = isset($entry['department_id']) ? (int)$entry['department_id'] : 0;

        return [
            'cc_id'         => (int)$entry['cc_id'],
            'cost_center'   => (string)$entry['cost_center'],
            'found'         => true,
            'department_id' => $did > 0 ? $did : null,
        ];
    }

    private function notFoundCostCenter(): array
    {
        return [
            'cc_id'         => 0,
            'cost_center'   => 'NOT FOUND',
            'found'         => false,
            'department_id' => null,
        ];
    }

    /**
     * Re-resolve a department label against current cost-center maintenance (e.g. after user adds a CC).
     *
     * @return ?array{cc_id: int, cost_center: string}
     */
    public function tryResolveCostCenter(int $companyCodeId, string $departmentLabel): ?array
    {
        if ($companyCodeId <= 0) {
            return null;
        }
        $label = trim($departmentLabel);
        if ($label === '') {
            return null;
        }
        $map = $this->loadCostCenterMap($companyCodeId);
        $r   = $this->resolveCostCenter($label, $map);
        if (!empty($r['found']) && (int)$r['cc_id'] > 0) {
            return [
                'cc_id'        => (int)$r['cc_id'],
                'cost_center'  => (string)$r['cost_center'],
            ];
        }

        return null;
    }

    /**
     * All departments in maintenance (tbl_department + central name) for name matching.
     *
     * @return list<array{department_id: int, department: string}>
     */
    private function loadDepartmentFlatList(): array
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->query(
                "SELECT d.department_id, cd.department
                   FROM tbl_department d
                   INNER JOIN db_appraisal.tbl_department cd ON d.central_dept_id = cd.id"
            );

            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('[PayrollUpload::loadDepartmentFlatList] ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Resolve department_id / department_name for tbl_payroll_details.
     * Prefer department linked from cost center; else match maintenance by name;
     * else store Excel label in department_name only.
     *
     * @param list<array{department_id: int, department: string}> $deptList
     *
     * @return array{department_id: ?int, department_name: ?string}
     */
    private function resolveDepartmentFields(string $excelDeptName, array $ccResult, array $deptList): array
    {
        if (!empty($ccResult['found']) && !empty($ccResult['department_id'])) {
            return [
                'department_id'   => (int)$ccResult['department_id'],
                'department_name' => null,
            ];
        }

        $m = $this->matchDepartmentInMaintenance($excelDeptName, $deptList);
        if ($m !== null) {
            return [
                'department_id'   => (int)$m['department_id'],
                'department_name' => null,
            ];
        }

        $trim = trim($excelDeptName);
        if ($trim === '') {
            return ['department_id' => null, 'department_name' => null];
        }

        $stored = function_exists('mb_substr')
            ? mb_substr($trim, 0, 150)
            : substr($trim, 0, 150);

        return [
            'department_id'   => null,
            'department_name' => $stored,
        ];
    }

    /**
     * Match Excel department label to maintenance (same normalization strategy as cost centers).
     *
     * @param list<array{department_id: int, department: string}> $deptList
     *
     * @return ?array{department_id: int, department: string}
     */
    private function matchDepartmentInMaintenance(string $deptName, array $deptList): ?array
    {
        $key = $this->normalize($deptName);
        if ($key === '') {
            return null;
        }

        $exactMatches = [];
        foreach ($deptList as $row) {
            if ($this->normalize((string)($row['department'] ?? '')) === $key) {
                $exactMatches[] = $row;
            }
        }
        if (count($exactMatches) === 1) {
            return [
                'department_id' => (int)$exactMatches[0]['department_id'],
                'department'    => (string)$exactMatches[0]['department'],
            ];
        }
        if (count($exactMatches) > 1) {
            return null;
        }

        $partialMatches = [];
        foreach ($deptList as $row) {
            $entryKey = $this->normalize((string)($row['department'] ?? ''));
            if ($entryKey === '') {
                continue;
            }
            if (strpos($entryKey, $key) !== false || strpos($key, $entryKey) !== false) {
                $partialMatches[(int)$row['department_id']] = $row;
            }
        }
        if (count($partialMatches) === 1) {
            $row = array_values($partialMatches)[0];

            return [
                'department_id' => (int)$row['department_id'],
                'department'  => (string)$row['department'],
            ];
        }

        return null;
    }

    /**
     * Lightweight rows for Payroll Upload "submitted files" panel (saved runs in DB).
     * @param int[] $ids summary_id values in the order requested
     */
    public function getSummariesMetaByIds(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn ($id) => $id > 0));
        if ($ids === []) {
            return [];
        }

        try {
            $conn = $this->connect();
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt         = $conn->prepare(
                "SELECT ps.summary_id,
                        ps.month_period,
                        ps.period_cover,
                        ps.payroll_classification,
                        ps.run_type,
                        ps.uploaded_at,
                        cc.company_name,
                        cc.company_code
                   FROM tbl_payroll_summary ps
                   LEFT JOIN tbl_company_code cc ON cc.code_id = ps.company_code_id
                  WHERE ps.summary_id IN ({$placeholders})"
            );
            $stmt->execute($ids);
            $byId = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $byId[(int)$row['summary_id']] = $row;
            }
            $ordered = [];
            foreach ($ids as $id) {
                if (isset($byId[$id])) {
                    $ordered[] = $byId[$id];
                }
            }
            return $ordered;
        } catch (Throwable $e) {
            error_log('[PayrollUpload::getSummariesMetaByIds] ' . $e->getMessage());
            return [];
        }
    }
}
