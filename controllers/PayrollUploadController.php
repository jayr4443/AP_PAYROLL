<?php
require_once 'models/PayrollUpload.php';
require_once 'core/Response.php';

class PayrollUploadController
{
    private $payrollUpload;

    public function __construct()
    {
        $this->payrollUpload = new PayrollUpload();
    }

    /**
     * Receive the Excel file, parse header + body, delete the temp file,
     * and return the parsed data — nothing is saved to the database yet.
     */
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
            Response::json(['status' => 'error', 'message' => 'Invalid file type. Only .xlsx / .xls allowed.']);
            return;
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'payroll_') . '.' . $extension;

        if (!move_uploaded_file($file['tmp_name'], $tmpPath)) {
            Response::json(['status' => 'error', 'message' => 'Failed to stage file for parsing.']);
            return;
        }

        try {
            $result = $this->payrollUpload->parseExcel($tmpPath);
        } finally {
            if (file_exists($tmpPath)) @unlink($tmpPath);
        }

        Response::json($result);
    }

    /**
     * Receive the parsed payload (header + data) from the front-end,
     * save to tbl_payroll_summary + tbl_payroll_details in one transaction.
     */
    public function submitPayroll(): void
    {
        while (ob_get_level()) ob_end_clean();

        $raw = file_get_contents('php://input');
        if (empty($raw)) {
            Response::json(['status' => 'error', 'message' => 'Empty request body.']);
            return;
        }

        $payload = json_decode($raw, true);
        if (!$payload || !isset($payload['header'], $payload['data'])) {
            Response::json(['status' => 'error', 'message' => 'Invalid JSON payload.']);
            return;
        }

        $result = $this->payrollUpload->saveSummaryAndDetails($payload['header'], $payload['data']);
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
