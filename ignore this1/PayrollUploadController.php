<?php
require_once 'models/PayrollUpload.php';
require_once 'models/logs.php';
require_once 'core/Response.php';

class PayrollUploadController
{
    private $payrollUpload;
    private $logs;

    public function __construct()
    {
        $this->payrollUpload = new PayrollUpload();
        $this->logs = new Logs();
    }

    /**
     * Handle Excel file upload and parse data
     */
    public function uploadExcel()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        // Validate file upload
        if (!isset($_FILES['payroll_file']) || $_FILES['payroll_file']['error'] !== UPLOAD_ERR_OK) {
            Response::json([
                'status'  => 'error',
                'message' => 'No file uploaded or upload error occurred.'
            ]);
            return;
        }

        $file = $_FILES['payroll_file'];
        
        // Validate file extension
        $allowedExtensions = ['xlsx', 'xls'];
        $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (!in_array($fileExtension, $allowedExtensions)) {
            Response::json([
                'status'  => 'error',
                'message' => 'Invalid file type. Please upload an Excel file (.xlsx or .xls).'
            ]);
            return;
        }

        // Create uploads folder
        $uploadDir = 'uploads/payroll/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Save file
        $fileName = date('Y-m-d_His') . '_' . basename($file['name']);
        $filePath = $uploadDir . $fileName;

        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            Response::json([
                'status'  => 'error',
                'message' => 'Failed to save uploaded file.'
            ]);
            return;
        }

        // Parse Excel file
        $result = $this->payrollUpload->parseExcel($filePath);

        if ($result['status'] === 'success') {
            $companyName = $result['header']['company_name'];
            
            // Get cost centers for each department using fuzzy matching
            foreach ($result['data'] as &$dept) {
                $costCenter = $this->payrollUpload->getCostCenterByDepartment(
                    $companyName, 
                    $dept['department']
                );
                $dept['cost_center'] = $costCenter ?? 'NOT FOUND';
            }

            $this->logs->insert(
                "Upload",
                "payroll_upload",
                null,
                "Uploaded payroll file: {$fileName}"
            );
        }

        Response::json($result);
    }
}