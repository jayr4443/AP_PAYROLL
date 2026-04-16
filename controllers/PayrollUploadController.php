<?php
require_once 'models/PayrollUpload.php';
require_once 'models/Notification.php';
require_once 'core/ReportMailer.php';
require_once 'core/Response.php';
require_once 'core/AccessControl.php';

class PayrollUploadController
{
    private const SESSION_KEY = 'payroll_uploads';

    /** Last focused file in the upload UI (dropdown), for page refresh */
    private const ACTIVE_FILE_SESSION_KEY = 'payroll_upload_active_file_id';

    private $payrollUpload;
    private $reportMailer;

    public function __construct()
    {
        $this->payrollUpload = new PayrollUpload();
        $this->reportMailer  = new ReportMailer();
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

        // Check for a duplicate payroll run already in the DB
        $duplicate = $this->payrollUpload->findDuplicate($result['header']);

        $response = [
            'status'          => 'success',
            'file_id'         => $fileId,
            'filename'        => $file['name'],
            'header'          => $result['header'],
            'has_deductions'  => ($deductResult['status'] === 'success'),
        ];

        if ($duplicate) {
            $response['duplicate']      = true;
            $response['duplicate_info'] = [
                'summary_id'  => $duplicate['summary_id'],
                'company'     => $duplicate['company_name'],
                'month'       => $duplicate['month_period'],
                'period'      => $duplicate['period_cover'],
                'class'       => $duplicate['payroll_classification'],
                'run_type'    => $duplicate['run_type'],
                'uploaded_at' => $duplicate['uploaded_at'],
            ];
        }

        Response::json($response);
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

        // Apply search across department
        if ($search !== '') {
            $needle  = strtolower($search);
            $allData = array_values(array_filter($allData, function ($row) use ($needle) {
                return strpos(strtolower($row['department']),  $needle) !== false;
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

        $activeId = $_SESSION[self::ACTIVE_FILE_SESSION_KEY] ?? null;
        if ($activeId !== null && $activeId !== '' && !isset($_SESSION[self::SESSION_KEY][$activeId])) {
            unset($_SESSION[self::ACTIVE_FILE_SESSION_KEY]);
            $activeId = null;
        }

        Response::json([
            'status'          => 'success',
            'files'           => $files,
            'active_file_id'  => $activeId,
        ]);
    }

    /**
     * GET ?summary_ids=1,2,3 — metadata for saved payroll runs (notification deep-link).
     */
    public function getSubmittedSummariesMeta(): void
    {
        $raw = trim((string)($_GET['summary_ids'] ?? ''));
        $ids = array_values(array_filter(array_map(
            static fn ($p) => (int) trim($p),
            explode(',', $raw)
        ), static fn ($id) => $id > 0));

        if ($ids === []) {
            Response::json(['status' => 'error', 'message' => 'No summaries requested.']);
            return;
        }

        if (count($ids) > 50) {
            Response::json(['status' => 'error', 'message' => 'Too many summary IDs.']);
            return;
        }

        $rows = $this->payrollUpload->getSummariesMetaByIds($ids);
        Response::json([
            'status' => 'success',
            'data'   => $rows,
        ]);
    }

    /** POST JSON { "file_id": "pu_..." } or empty string to clear */
    public function saveActiveFile(): void
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        $raw  = file_get_contents('php://input');
        $body = $raw ? json_decode($raw, true) : null;
        $fileId = trim((string)($body['file_id'] ?? ''));

        if ($fileId === '') {
            unset($_SESSION[self::ACTIVE_FILE_SESSION_KEY]);
            Response::json(['status' => 'success']);
            return;
        }

        if (!isset($_SESSION[self::SESSION_KEY][$fileId])) {
            Response::json(['status' => 'error', 'message' => 'Unknown file.']);
            return;
        }

        $_SESSION[self::ACTIVE_FILE_SESSION_KEY] = $fileId;
        Response::json(['status' => 'success']);
    }

    // ── 4. Remove a single file from session ────────────────────────────────

    public function removeSessionFile($post): void
    {
        $fileId = trim($post['file_id'] ?? '');

        if ($fileId && isset($_SESSION[self::SESSION_KEY][$fileId])) {
            unset($_SESSION[self::SESSION_KEY][$fileId]);
        }

        if (!empty($_SESSION[self::ACTIVE_FILE_SESSION_KEY]) && $_SESSION[self::ACTIVE_FILE_SESSION_KEY] === $fileId) {
            unset($_SESSION[self::ACTIVE_FILE_SESSION_KEY]);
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

        // override_ids: list of file_ids the user confirmed to override duplicates for
        $overrideIds = array_flip((array)($payload['override_ids'] ?? []));

        foreach ($payload['file_ids'] as $fileId) {
            if (!isset($_SESSION[self::SESSION_KEY][$fileId])) {
                $results[] = ['file_id' => $fileId, 'status' => 'error', 'message' => 'Not found in session.'];
                continue;
            }

            $entry      = $_SESSION[self::SESSION_KEY][$fileId];
            $deductions = $entry['deductions'] ?? [];
            $override   = isset($overrideIds[$fileId]);
            $result     = $this->payrollUpload->saveSummaryAndDetails($entry['header'], $entry['data'], $deductions, $override);

            if ($result['status'] === 'success') {
                unset($_SESSION[self::SESSION_KEY][$fileId]);
            }

            $results[] = array_merge(
                ['file_id' => $fileId, 'filename' => $entry['filename']],
                $result
            );
        }

        $allOk             = array_reduce($results, fn($c, $r) => $c && $r['status'] === 'success', true);
        $successfulResults = array_values(array_filter($results, fn($r) => ($r['status'] ?? '') === 'success'));

        $mailResult = empty($successfulResults)
            ? ['status' => 'skipped', 'message' => 'Email notification skipped: no successful uploads were submitted.']
            : ['status' => 'success', 'message' => 'Notification is being sent to accounting.'];

        // In-app bell: submitter opens Payroll Upload with a list of saved run(s)
        $sessionUser = $_SESSION['user'] ?? [];
        $actorEmpId  = (int)($sessionUser['employee_id'] ?? 0);
        if ($actorEmpId > 0 && !empty($successfulResults)) {
            $summaryIds = array_values(array_unique(array_filter(
                array_map(static fn ($r) => (int)($r['summary_id'] ?? 0), $successfulResults),
                static fn ($id) => $id > 0
            )));
            $fileCount = count($successfulResults);
            if (!empty($summaryIds)) {
                $fnBySid = [];
                foreach ($successfulResults as $r) {
                    $sid = (int)($r['summary_id'] ?? 0);
                    if ($sid <= 0 || isset($fnBySid[$sid])) {
                        continue;
                    }
                    $fnBySid[$sid] = (string)($r['filename'] ?? '');
                }
                $filenamesOrdered = array_map(static fn ($sid) => $fnBySid[$sid] ?? '', $summaryIds);
                $fnJson           = json_encode(array_values($filenamesOrdered), JSON_UNESCAPED_UNICODE);

                $notif = new Notification();
                $url   = 'index.php?controller=payrollupload&summary_ids=' . implode(',', $summaryIds)
                    . '&fn=' . rawurlencode((string)$fnJson);
                $msgText = $fileCount === 1
                    ? 'You have submitted 1 file. It is in the system.'
                    : 'You have submitted ' . $fileCount . ' files. They are in the system.';

                $payload = json_encode([
                    'v'    => 1,
                    'text' => $msgText,
                    'url'  => $url,
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $notif->create(
                    $actorEmpId,
                    'payroll_submitted',
                    'Payroll files submitted',
                    $payload
                );
            }
        }

        // ── Respond to the browser first, send email afterwards ─────────────────
        $json = json_encode([
            'status'  => $allOk ? 'success' : 'partial',
            'results' => $results,
            'mail'    => $mailResult,
        ]);

        ignore_user_abort(true);
        session_write_close();

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Length: ' . strlen($json));
        header('Connection: close');

        ob_start();
        echo $json;
        ob_end_flush();
        flush();

        // ── Email is sent here — browser already has the response ────────────────
        if (!empty($successfulResults)) {
            $this->reportMailer->sendUploadSubmittedNotification($sessionUser, $successfulResults);
        }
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
