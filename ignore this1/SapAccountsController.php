<?php 
require_once 'models/SapAccounts.php';
require_once 'models/logs.php';
require_once 'core/Response.php';

class SapAccountsController
{
    private $sapAccount, $logs;

    public function __construct()
    {
        $this->sapAccount = new SapAccount();
        $this->logs = new Logs();
    }

    public function getAll()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $draw   = intval($_POST['draw'] ?? 0);
        $start  = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $search = $_POST['search']['value'] ?? '';

        $result = $this->sapAccount->getAll($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function update()
    {
        $data = [
            'id'            => $_POST['id'] ?? '',
            'customer_code' => $_POST['customer_code'] ?? '',
            'vendor_code'   => $_POST['vendor_code'] ?? ''
        ];

        $result = $this->sapAccount->update($data);

        if ($result === true) {
            $this->logs->insert(
                "Update",
                "tbl_sap_accounts",
                $data['id'],
                "Updated SAP codes for ID: {$data['id']}"
            );

            Response::json([
                'status'  => 'success',
                'message' => 'SAP account updated successfully'
            ]);
        } else {
            Response::json([
                'status'  => 'error',
                'message' => is_string($result) ? $result : 'Failed to update'
            ]);
        }
    }

    public function syncEmployees()
    {
        $result = $this->sapAccount->syncNewEmployees();
        
        if ($result['success']) {
            Response::json([
                'status'  => 'success',
                'message' => "Synced {$result['synced']} new employees"
            ]);
        } else {
            Response::json([
                'status'  => 'error',
                'message' => $result['message']
            ]);
        }
    }

    public function getMissingCount()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $result = $this->sapAccount->getMissingCount();
        Response::json($result);
    }

    public function getAllMissing()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $result = $this->sapAccount->getAllMissing();
        Response::json(['data' => $result]);
    }

    public function bulkUpdate()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        $jsonData = file_get_contents('php://input');
        $data = json_decode($jsonData, true);

        if (empty($data) || !isset($data['items'])) {
            Response::json(['status' => 'error', 'message' => 'No data provided']);
            return;
        }

        $result = $this->sapAccount->bulkUpdate($data['items']);

        if ($result['success']) {
            $this->logs->insert(
                "Bulk Update",
                "tbl_sap_accounts",
                null,
                "Bulk updated {$result['updated']} SAP account records"
            );

            Response::json([
                'status' => 'success',
                'message' => "Successfully updated {$result['updated']} records"
            ]);
        } else {
            Response::json([
                'status' => 'error',
                'message' => $result['message'] ?? 'Update failed'
            ]);
        }
    }

    public function getMissing()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $draw   = intval($_POST['draw'] ?? 0);
        $start  = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $search = $_POST['search']['value'] ?? '';

        $result = $this->sapAccount->getMissing($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function searchEmployees()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $search = $_GET['search'] ?? '';
        $result = $this->sapAccount->searchEmployees($search);
        Response::json(['data' => $result]);
    }

    public function getWithCodes()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $draw   = intval($_POST['draw'] ?? 0);
        $start  = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $search = $_POST['search']['value'] ?? '';

        $result = $this->sapAccount->getWithCodes($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function downloadTemplate()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="sap_accounts_template.xlsx"');
        header('Cache-Control: max-age=0');

        require_once 'vendor/autoload.php';
        
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        
        // Set headers
        $sheet->setCellValue('A1', 'EMPLOYEE ID');
        $sheet->setCellValue('B1', 'CUSTOMER CODE');
        $sheet->setCellValue('C1', 'VENDOR CODE');
        
        // Style headers
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ];
        $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);
        
        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(20);
        $sheet->getColumnDimension('C')->setWidth(20);
        
        // Add sample data
        $sheet->setCellValue('A2', 'EMP001');
        $sheet->setCellValue('B2', 'C12345');
        $sheet->setCellValue('C2', 'V67890');
        
        // Add instructions sheet
        $instructionSheet = $spreadsheet->createSheet();
        $instructionSheet->setTitle('Instructions');
        $instructionSheet->setCellValue('A1', 'INSTRUCTIONS FOR SAP ACCOUNTS UPLOAD');
        $instructionSheet->setCellValue('A3', '1. Fill in the data in the first sheet (Sheet1)');
        $instructionSheet->setCellValue('A4', '2. EMPLOYEE ID - The employee ID (Required, must exist in system)');
        $instructionSheet->setCellValue('A5', '3. CUSTOMER CODE - The SAP customer code (Optional)');
        $instructionSheet->setCellValue('A6', '4. VENDOR CODE - The SAP vendor code (Optional)');
        $instructionSheet->setCellValue('A7', '5. Do not modify the header row');
        $instructionSheet->setCellValue('A8', '6. Delete the sample row before uploading');
        $instructionSheet->setCellValue('A9', '7. At least one of CUSTOMER CODE or VENDOR CODE must be provided');
        $instructionSheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $instructionSheet->getColumnDimension('A')->setWidth(70);
        
        $spreadsheet->setActiveSheetIndex(0);
        
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    public function uploadExcel()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        try {
            if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
                Response::json(['status' => 'error', 'message' => 'No file uploaded or upload error']);
                return;
            }

            $file = $_FILES['excel_file'];

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx', 'xls'])) {
                Response::json(['status' => 'error', 'message' => 'Invalid file type. Please upload .xlsx or .xls file']);
                return;
            }

            require_once 'vendor/autoload.php';

            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file['tmp_name']);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            // Remove header row
            $header = array_shift($rows);
            
            // Validate header
            $expectedHeaders = ['EMPLOYEE ID', 'CUSTOMER CODE', 'VENDOR CODE'];
            $headerValid = true;
            foreach ($expectedHeaders as $index => $expected) {
                if (!isset($header[$index]) || strtoupper(trim($header[$index])) !== $expected) {
                    $headerValid = false;
                    break;
                }
            }

            if (!$headerValid) {
                Response::json([
                    'status' => 'error', 
                    'message' => 'Invalid template format. Please use the provided template. Expected headers: EMPLOYEE ID, CUSTOMER CODE, VENDOR CODE'
                ]);
                return;
            }

            // Parse data
            $parsedData = [];

            foreach ($rows as $index => $row) {
                $rowNum = $index + 2;
                
                // Skip empty rows
                if (empty(trim($row[0] ?? '')) && empty(trim($row[1] ?? '')) && empty(trim($row[2] ?? ''))) {
                    continue;
                }

                $employeeId = trim($row[0] ?? '');
                $customerCode = trim($row[1] ?? '');
                $vendorCode = trim($row[2] ?? '');

                $rowErrors = [];

                if (empty($employeeId)) {
                    $rowErrors[] = 'EMPLOYEE ID is required';
                }
                
                if (empty($customerCode) && empty($vendorCode)) {
                    $rowErrors[] = 'At least one code (Customer or Vendor) is required';
                }

                $parsedData[] = [
                    'row' => $rowNum,
                    'employee_id' => $employeeId,
                    'customer_code' => $customerCode,
                    'vendor_code' => $vendorCode,
                    'errors' => $rowErrors,
                    'valid' => empty($rowErrors),
                    'id' => null,
                    'full_name' => ''
                ];
            }

            // Check duplicates within the file itself
            $seenEmployees = [];
            foreach ($parsedData as $index => &$item) {
                if ($item['valid']) {
                    if (in_array($item['employee_id'], $seenEmployees)) {
                        $item['errors'][] = 'Duplicate employee in file';
                        $item['valid'] = false;
                    } else {
                        $seenEmployees[] = $item['employee_id'];
                    }
                }
            }
            unset($item);

            // Validate employees exist and get their IDs
            $validData = array_filter($parsedData, fn($item) => $item['valid']);
            $employeeIds = array_column($validData, 'employee_id');
            $employeeMap = $this->sapAccount->validateEmployees($employeeIds);

            foreach ($parsedData as &$item) {
                if ($item['valid']) {
                    if (isset($employeeMap[$item['employee_id']])) {
                        $item['id'] = $employeeMap[$item['employee_id']]['id'];
                        $item['full_name'] = $employeeMap[$item['employee_id']]['full_name'];
                    } else {
                        $item['errors'][] = 'Employee not found in system';
                        $item['valid'] = false;
                    }
                }
            }
            unset($item);

            $validCount = count(array_filter($parsedData, fn($item) => $item['valid']));
            $errorCount = count(array_filter($parsedData, fn($item) => !$item['valid']));

            Response::json([
                'status' => 'success',
                'data' => $parsedData,
                'summary' => [
                    'total' => count($parsedData),
                    'valid' => $validCount,
                    'errors' => $errorCount
                ]
            ]);

        } catch (Exception $e) {
            Response::json(['status' => 'error', 'message' => 'Error parsing file: ' . $e->getMessage()]);
        }
    }

    public function bulkImport()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        try {
            $jsonData = file_get_contents('php://input');
            $data = json_decode($jsonData, true);

            if (empty($data) || !isset($data['items'])) {
                Response::json(['status' => 'error', 'message' => 'No data provided']);
                return;
            }

            $items = $data['items'];
            $result = $this->sapAccount->bulkImport($items);

            if ($result['success']) {
                $this->logs->insert(
                    "Bulk Import",
                    "tbl_sap_accounts",
                    null,
                    "Bulk imported {$result['updated']} SAP account records via Excel"
                );

                Response::json([
                    'status' => 'success',
                    'message' => "Successfully imported {$result['updated']} SAP account records"
                ]);
            } else {
                Response::json([
                    'status' => 'error',
                    'message' => $result['message'] ?? 'Import failed'
                ]);
            }

        } catch (Exception $e) {
            Response::json(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }
}
?>