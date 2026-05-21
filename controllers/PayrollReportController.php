<?php
require_once 'models/PayrollReport.php';
require_once 'models/Accrual.php';
require_once 'core/Response.php';
require_once 'core/AccessControl.php';

class PayrollReportController
{
    private const UI_SESSION_KEY = 'payroll_report_ui';

    private PayrollReport $model;

    public function __construct()
    {
        $this->model = new PayrollReport();
    }

    // -- UI state (session) — restore selected runs + active dropdown index --

    public function getUiState(): void
    {
        $raw = $_SESSION[self::UI_SESSION_KEY] ?? null;
        if (!is_array($raw)) {
            Response::json([
                'status' => 'success',
                'data'   => ['summary_ids' => [], 'active_index' => 0],
            ]);
            return;
        }

        $ids = array_values(array_filter(
            array_map('intval', (array)($raw['summary_ids'] ?? [])),
            fn ($v) => $v > 0
        ));
        $active = max(0, (int)($raw['active_index'] ?? 0));

        Response::json([
            'status' => 'success',
            'data'   => ['summary_ids' => $ids, 'active_index' => $active],
        ]);
    }

    public function saveUiState(): void
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        $raw  = file_get_contents('php://input');
        $body = $raw ? json_decode($raw, true) : null;

        $ids = array_values(array_filter(
            array_map('intval', (array)($body['summary_ids'] ?? [])),
            fn ($v) => $v > 0
        ));
        $active = max(0, (int)($body['active_index'] ?? 0));

        $_SESSION[self::UI_SESSION_KEY] = [
            'summary_ids'  => $ids,
            'active_index' => $active,
        ];

        Response::json(['status' => 'success']);
    }

    private function assertCanExportPayrollReport(): void
    {
        if (!AccessControl::canExportPayrollReport($_SESSION['user'] ?? [])) {
            Response::json(['status' => 'error', 'message' => 'You do not have permission to generate or download GL reports.']);
        }
    }

    private function denyExportHttp(): void
    {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'You do not have permission to download reports.';
    }

    /**
     * @param int[] $ids
     */
    private function denyExportMissingCostCenters(array $ids): bool
    {
        $violations = $this->model->findCostCenterExportViolations($ids);
        if ($violations === []) {
            return false;
        }

        http_response_code(409);
        header('Content-Type: text/plain; charset=utf-8');
        $lines = PayrollReport::costCenterViolationDetailLines($violations);
        echo "Cannot download the report until every listed department maps to a cost center in maintenance.\r\n\r\n";
        echo "Missing cost center for:\r\n";
        foreach ($lines as $line) {
            echo '- ' . $line . "\r\n";
        }
        echo "\r\nAdd or map these in Cost Center maintenance, then try again.";
        return true;
    }

    // -- 1. List all payroll summaries ----------------------------------------

    public function getSummaries(): void
    {
        $rows = $this->model->getSummaries();
        Response::json(['status' => 'success', 'data' => $rows]);
    }

    // -- 2. Preview: generate report rows for selected summaries -------------
    // Expects a JSON body: { "summary_ids": [1, 2, 3] }

    public function generateReport(): void
    {
        while (ob_get_level()) ob_end_clean();

        $this->assertCanExportPayrollReport();

        $raw  = file_get_contents('php://input');
        $body = $raw ? json_decode($raw, true) : null;

        $ids = array_filter(
            array_map('intval', (array)($body['summary_ids'] ?? [])),
            fn($v) => $v > 0
        );

        if (empty($ids)) {
            Response::json(['status' => 'error', 'message' => 'No summaries selected.']);
            return;
        }

        $ids = array_values($ids);
        $violations = $this->model->findCostCenterExportViolations($ids);
        if ($violations !== []) {
            Response::json([
                'status'                 => 'error',
                'message'                => 'Some departments are not mapped to a cost center. Map them in Cost Center maintenance before generating this report.',
                'cost_center_violations' => $violations,
                'detail_lines'           => PayrollReport::costCenterViolationDetailLines($violations),
            ]);
            return;
        }

        $rows = $this->model->generateRows($ids);
        Response::json(['status' => 'success', 'data' => $rows]);
    }

    // -- 3. Debug: diagnose counter resolution for a single summary ----------
    // GET: ?controller=PayrollReport&action=debugReport&id=123

    public function debugReport(): void
    {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id <= 0) {
            Response::json(['status' => 'error', 'message' => 'Provide ?id=<summary_id>']);
            return;
        }
        $info = $this->model->getDebugInfo($id);
        Response::json(['status' => 'success', 'data' => $info]);
    }

    // -- 3b. Preview source uploaded data for one summary --------------------
    // GET: ?controller=PayrollReport&action=getUploadedPreview&id=123
    public function getUploadedPreview(): void
    {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id <= 0) {
            Response::json(['status' => 'error', 'message' => 'Provide ?id=<summary_id>']);
            return;
        }

        $data = $this->model->getUploadedPreview($id);
        if (empty($data['header'])) {
            Response::json(['status' => 'error', 'message' => 'Summary not found.']);
            return;
        }
        Response::json(['status' => 'success', 'data' => $data]);
    }

    // -- 4. Export single-sheet (GL report only) -----------------------------
    // Expects POST: summary_ids = "1,2,3"

    public function exportReport($post = []): void
    {
        if (!AccessControl::canExportPayrollReport($_SESSION['user'] ?? [])) {
            $this->denyExportHttp();
            return;
        }

        $idsRaw = trim((string)($post['summary_ids'] ?? ''));

        $ids = array_filter(
            array_map('intval', explode(',', $idsRaw)),
            fn($v) => $v > 0
        );

        if (empty($ids)) {
            http_response_code(400);
            echo 'No summaries selected.';
            return;
        }

        $ids = array_values($ids);
        if ($this->denyExportMissingCostCenters($ids)) {
            return;
        }

        $rows     = $this->model->generateRows($ids);
        $filename = 'payroll_report_' . date('Ymd_His');

        $this->model->exportToExcel($rows, $filename);
    }

    // -- 5. Preview: generate both report + accrual rows for the modal -------
    // Expects JSON body: { "summary_ids": [1,2,3] }

    public function generatePreview(): void
    {
        while (ob_get_level()) ob_end_clean();

        $this->assertCanExportPayrollReport();

        $raw  = file_get_contents('php://input');
        $body = $raw ? json_decode($raw, true) : null;

        $ids = array_filter(
            array_map('intval', (array)($body['summary_ids'] ?? [])),
            fn($v) => $v > 0
        );

        if (empty($ids)) {
            Response::json(['status' => 'error', 'message' => 'No summaries selected.']);
            return;
        }

        $ids = array_values($ids);
        $violations = $this->model->findCostCenterExportViolations($ids);
        if ($violations !== []) {
            Response::json([
                'status'                 => 'error',
                'message'                => 'Some departments are not mapped to a cost center. Map them in Cost Center maintenance before previewing or downloading.',
                'cost_center_violations' => $violations,
                'detail_lines'           => PayrollReport::costCenterViolationDetailLines($violations),
            ]);
            return;
        }

        $reportRows  = $this->model->generateRows($ids);
        $accrual     = new Accrual();
        $accrualRows = $accrual->generateRows($ids);

        Response::json([
            'status' => 'success',
            'data'   => [
                'report'  => $reportRows,
                'accrual' => $accrualRows,
            ]
        ]);
    }

    // -- 6. Export combined 2-sheet workbook (GL Report + Accrual) -----------
    // Expects POST: summary_ids = "1,2,3"

    public function exportCombined($post = []): void
    {
        if (!AccessControl::canExportPayrollReport($_SESSION['user'] ?? [])) {
            $this->denyExportHttp();
            return;
        }

        $idsRaw = trim((string)($post['summary_ids'] ?? ''));

        $ids = array_filter(
            array_map('intval', explode(',', $idsRaw)),
            fn($v) => $v > 0
        );

        if (empty($ids)) {
            http_response_code(400);
            echo 'No summaries selected.';
            return;
        }

        $ids = array_values($ids);
        if ($this->denyExportMissingCostCenters($ids)) {
            return;
        }

        $reportRows  = $this->model->generateRows($ids);
        $accrual     = new Accrual();
        $accrualRows = $accrual->generateRows($ids);
        $filename    = 'payroll_report_' . date('Ymd_His');

        $this->model->exportToExcelCombined($reportRows, $accrualRows, $filename);
    }
}
?>
