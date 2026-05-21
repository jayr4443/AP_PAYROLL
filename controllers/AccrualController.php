<?php
require_once 'models/Accrual.php';
require_once 'models/PayrollReport.php';
require_once 'core/Response.php';

class AccrualController
{
    private Accrual $model;

    public function __construct()
    {
        $this->model = new Accrual();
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

    public function getSummaries(): void
    {
        $rows = $this->model->getSummaries();
        Response::json(['status' => 'success', 'data' => $rows]);
    }

    public function generateReport(): void
    {
        while (ob_get_level()) ob_end_clean();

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
                'message'                => 'Some departments are not mapped to a cost center. Map them in Cost Center maintenance before generating or exporting.',
                'cost_center_violations' => $violations,
                'detail_lines'           => PayrollReport::costCenterViolationDetailLines($violations),
            ]);
            return;
        }

        $rows = $this->model->generateRows($ids);
        Response::json(['status' => 'success', 'data' => $rows]);
    }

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

    // GET: ?controller=Accrual&action=getUploadedPreview&id=123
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

    public function exportReport($post = []): void
    {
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
        $filename = 'accrual_report_' . date('Ymd_His');

        $this->model->exportToExcel($rows, $filename);
    }
}
?>
