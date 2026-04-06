<?php
require_once 'models/PayrollUpload.php';
require_once 'core/ReportMailer.php';
require_once 'core/Response.php';

class PayrollUploadController
{
    private const SESSION_KEY = 'payroll_uploads';

    private $payrollUpload;
    private $reportMailer;

    public function __construct()
    {
        $this->payrollUpload = new PayrollUpload();
        $this->reportMailer = new ReportMailer();
    }

    // ── 1. Upload & parse ───────────────────────────────────────────────────
    // Parses the Excel into PHP session. Returns only the header + file_id
    // (no large data array) to the frontend.

    public function uploadExcel(): void
    {
        while (ob_get_level()) ob_end_clean();

        if (!isset($_FILES['payroll_file']) || $_FILES['payroll_file']['error'] !== UPLOAD_ERR_OK) {
            Response::json(['status' => 'error', 'message' => 'No file uploaded or upload error.']);
            return;
        }

        $file      = $_FILES['payroll_file'];
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($extension, ['xlsx', 'xls'], true)) {
            Response::json(['status' => 'error', 'message' => 'Only .xlsx / .xls files are allowed.']);
            return;
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'payroll_') . '.' . $extension;

        if (!move_uploaded_file($file['tmp_name'], $tmpPath)) {
            Response::json(['status' => 'error', 'message' => 'Failed to stage file for parsing.']);
            return;
        }

        try {
            // Parse sheet 1 (Payroll Register)
            $result = $this->payrollUpload->parseExcel($tmpPath);

            // Parse sheet 2 (Deduction Register) — best-effort, don't fail upload
            $deductResult = $this->payrollUpload->parseDeductionRegister($tmpPath);
        } finally {
            if (file_exists($tmpPath)) @unlink($tmpPath);
        }

        if ($result['status'] !== 'success') {
            Response::json($result);
            return;
        }

        // Store full data in session; send only the lightweight header back.
        $fileId = 'pu_' . uniqid('', true);

        if (!isset($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = [];
        }

        $_SESSION[self::SESSION_KEY][$fileId] = [
            'filename'   => $file['name'],
            'header'     => $result['header'],
            'data'       => $result['data'],
            'deductions' => ($deductResult['status'] === 'success') ? $deductResult['data'] : [],
        ];

        Response::json([
            'status'          => 'success',
            'file_id'         => $fileId,
            'filename'        => $file['name'],
            'header'          => $result['header'],
            'has_deductions'  => ($deductResult['status'] === 'success'),
        ]);
    }

    // ── 2. Server-side DataTable pagination ─────────────────────────────────
    // Called by DataTables on every page/search/length change.

    public function getPagedData($post): void
    {
        $draw   = (int)($post['draw']   ?? 1);
        $start  = (int)($post['start']  ?? 0);
        $length = (int)($post['length'] ?? 10);
        $search = trim($post['search']['value'] ?? '');
        $fileId = trim($post['file_id'] ?? '');

        if (empty($fileId) || !isset($_SESSION[self::SESSION_KEY][$fileId])) {
            Response::json([
                'draw'            => $draw,
                'recordsTotal'    => 0,
                'recordsFiltered' => 0,
                'data'            => [],
            ]);
            return;
        }

        $allData      = $_SESSION[self::SESSION_KEY][$fileId]['data'];
        $totalRecords = count($allData);

        // Apply search across department and cost_center
        if ($search !== '') {
            $needle  = strtolower($search);
            $allData = array_values(array_filter($allData, function ($row) use ($needle) {
                return strpos(strtolower($row['department']),  $needle) !== false
                    || strpos(strtolower($row['cost_center']), $needle) !== false;
            }));
        }

        $filteredRecords = count($allData);

        // Paginate
        $paged = ($length === -1)
            ? $allData
            : array_slice($allData, $start, $length);

        Response::json([
            'draw'            => $draw,
            'recordsTotal'    => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data'            => array_values($paged),
        ]);
    }

    // ── 2b. Deduction Register — server-side DataTable ─────────────────────
    // Paginates per-employee deduction rows from session (sheet 2 data).

    public function getDeductionPagedData($post): void
    {
        $draw   = (int)($post['draw']   ?? 1);
        $start  = (int)($post['start']  ?? 0);
        $length = (int)($post['length'] ?? 10);
        $search = trim($post['search']['value'] ?? '');
        $fileId = trim($post['file_id'] ?? '');

        if (empty($fileId) || !isset($_SESSION[self::SESSION_KEY][$fileId])) {
            Response::json(['draw' => $draw, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => []]);
            return;
        }

        $allData      = $_SESSION[self::SESSION_KEY][$fileId]['deductions'] ?? [];
        $totalRecords = count($allData);

        if ($search !== '') {
            $needle  = strtolower($search);
            $allData = array_values(array_filter($allData, function ($row) use ($needle) {
                return strpos(strtolower($row['employee_id']),   $needle) !== false
                    || strpos(strtolower($row['employee_name']), $needle) !== false;
            }));
        }

        $filteredRecords = count($allData);
        $paged = ($length === -1) ? $allData : array_slice($allData, $start, $length);

        Response::json([
            'draw'            => $draw,
            'recordsTotal'    => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data'            => array_values($paged),
        ]);
    }

    // ── 3. Restore state on page load ───────────────────────────────────────
    // Returns the lightweight file list from session so the frontend can
    // rebuild the file selector without needing sessionStorage.

    public function getSessionFiles(): void
    {
        $files = [];

        if (!empty($_SESSION[self::SESSION_KEY])) {
            foreach ($_SESSION[self::SESSION_KEY] as $fileId => $entry) {
                $files[] = [
                    'file_id'  => $fileId,
                    'filename' => $entry['filename'],
                    'header'   => $entry['header'],
                ];
            }
        }

        Response::json(['status' => 'success', 'files' => $files]);
    }

    // ── 4. Remove a single file from session ────────────────────────────────

    public function removeSessionFile($post): void
    {
        $fileId = trim($post['file_id'] ?? '');

        if ($fileId && isset($_SESSION[self::SESSION_KEY][$fileId])) {
            unset($_SESSION[self::SESSION_KEY][$fileId]);
        }

        Response::json(['status' => 'success']);
    }

    // ── 5. Submit for processing ────────────────────────────────────────────
    // Reads each file's data from session and saves to DB.

    public function submitPayroll(): void
    {
        while (ob_get_level()) ob_end_clean();

        $raw     = file_get_contents('php://input');
        $payload = $raw ? json_decode($raw, true) : null;

        if (empty($payload['file_ids']) || !is_array($payload['file_ids'])) {
            Response::json(['status' => 'error', 'message' => 'No file IDs provided.']);
            return;
        }

        $results = [];

        foreach ($payload['file_ids'] as $fileId) {
            if (!isset($_SESSION[self::SESSION_KEY][$fileId])) {
                $results[] = ['file_id' => $fileId, 'status' => 'error', 'message' => 'Not found in session.'];
                continue;
            }

            $entry      = $_SESSION[self::SESSION_KEY][$fileId];
            $deductions = $entry['deductions'] ?? [];
            $result     = $this->payrollUpload->saveSummaryAndDetails($entry['header'], $entry['data'], $deductions);

            if ($result['status'] === 'success') {
                unset($_SESSION[self::SESSION_KEY][$fileId]);
            }

            $results[] = array_merge(
                ['file_id' => $fileId, 'filename' => $entry['filename']],
                $result
            );
        }

        $allOk = array_reduce($results, fn($c, $r) => $c && $r['status'] === 'success', true);
        $successfulResults = array_values(array_filter($results, fn($r) => ($r['status'] ?? '') === 'success'));
        $mailResult = ['status' => 'skipped', 'message' => 'Email notification skipped: no successful uploads were submitted.'];

        if (!empty($successfulResults)) {
            $mailResult = $this->reportMailer->sendUploadSubmittedNotification($_SESSION['user'] ?? [], $successfulResults);
        }

        Response::json([
            'status'  => $allOk ? 'success' : 'partial',
            'results' => $results,
            'mail'    => $mailResult,
        ]);
    }

    public function sendTestNotification($post): void
    {
        $email = trim((string)($post['email'] ?? ''));
        if ($email === '') {
            Response::error('Test email address is required.');
        }

        $result = $this->reportMailer->sendUploadSubmittedNotification(
            $_SESSION['user'] ?? [],
            [[
                'filename' => 'TEST-UPLOAD.xlsx',
                'summary_id' => 'TEST',
                'saved_rows' => 1,
            ]],
            ['email' => $email, 'name' => 'Temporary Test Inbox']
        );

        Response::json($result);
    }

    public function getCategorizedData(): void
    {
        Response::json(['status' => 'error', 'message' => 'Not yet implemented.']);
    }

    public function exportCategorized(): void
    {
        Response::json(['status' => 'error', 'message' => 'Not yet implemented.']);
    }
}
