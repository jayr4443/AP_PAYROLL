<?php 
require_once 'models/Counter.php'; 
require_once 'models/logs.php';
require_once 'core/Response.php';

class CounterController
{
    private $counter, $logs;

    public function __construct()
    {
        $this->counter = new Counter();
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

        $result = $this->counter->getAll($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function insert_counter($data)
    {
        $insertedId = $this->counter->insert($data);

        if ($insertedId) {
            $this->logs->insert(
                "Add",
                "tbl_counter",
                $insertedId,
                "Added new counter: {$data['counter_code']} - {$data['counter_name']}"
            );

            response::success("Added new counter: {$data['counter_code']} - {$data['counter_name']}");
        } else {
            response::error("Failed to add counter: {$data['counter_code']} - {$data['counter_name']}");
        }
    }

    public function update_counter($data)
    {
        $result = $this->counter->update($data);

        if ($result === true) {
            $this->logs->insert(
                "Update",
                "tbl_counter",
                $data['id'],
                "Updated counter: {$data['counter_code']} - {$data['counter_name']}"
            );

            response::success("Updated counter: {$data['counter_code']} - {$data['counter_name']}");
        } else {
            response::error(is_string($result) ? $result : "Failed to update counter: {$data['counter_code']} - {$data['counter_name']}");
        }
    }

    public function downloadTemplate()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="counter_template.xlsx"');
        header('Cache-Control: max-age=0');

        require_once 'vendor/autoload.php';
        
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Counters');
        
        // Set headers
        $sheet->setCellValue('A1', 'NAME');
        $sheet->setCellValue('B1', 'COUNTER');
        $sheet->setCellValue('C1', 'COMPANY CODE');
        
        // Style headers
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ];
        $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);
        
        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(30);
        $sheet->getColumnDimension('B')->setWidth(15);
        $sheet->getColumnDimension('C')->setWidth(18);
        
        // Add sample data
        $sheet->setCellValue('A2', 'Sample Counter Name');
        $sheet->setCellValue('B2', 'CTR001');
        $sheet->setCellValue('C2', '1000');
        
        // Add instructions sheet
        $instructionSheet = $spreadsheet->createSheet();
        $instructionSheet->setTitle('Instructions');
        $instructionSheet->setCellValue('A1', 'INSTRUCTIONS FOR COUNTER UPLOAD');
        $instructionSheet->setCellValue('A3', '1. Fill in the data in the "Counters" sheet');
        $instructionSheet->setCellValue('A4', '2. NAME - Counter name (max 100 chars) - Required');
        $instructionSheet->setCellValue('A5', '3. COUNTER - Counter code (max 10 chars) - Required');
        $instructionSheet->setCellValue('A6', '4. COMPANY CODE - Must match an existing active company code - Required');
        $instructionSheet->setCellValue('A7', '5. Do not modify the header row');
        $instructionSheet->setCellValue('A8', '6. Delete the sample row before uploading');
        $instructionSheet->setCellValue('A10', 'NOTE: Company codes must exist in the system. Invalid codes will be rejected.');
        $instructionSheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $instructionSheet->getStyle('A10')->getFont()->setBold(true)->getColor()->setRGB('dc3545');
        $instructionSheet->getColumnDimension('A')->setWidth(70);
        
        // Add company codes reference sheet
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Company Codes Reference');
        $refSheet->setCellValue('A1', 'AVAILABLE COMPANY CODES');
        $refSheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $refSheet->setCellValue('A2', 'Company Code');
        $refSheet->setCellValue('B2', 'Company Name');
        $refSheet->getStyle('A2:B2')->getFont()->setBold(true);
        
        // Get all company codes and add to reference sheet
        $companyCodes = $this->counter->getAllCompanyCodes();
        require_once 'models/GlobalLoader.php';
        $globalLoader = new GlobalLoader();
        $allCodes = $globalLoader->getAllCompanyCodes();
        
        $row = 3;
        if (is_array($allCodes)) {
            foreach ($allCodes as $code) {
                $refSheet->setCellValue('A' . $row, $code['company_code']);
                $refSheet->setCellValue('B' . $row, $code['company_name']);
                $row++;
            }
        }
        $refSheet->getColumnDimension('A')->setWidth(18);
        $refSheet->getColumnDimension('B')->setWidth(40);
        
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

            $header = array_shift($rows);
            
            // Validate header
            $expectedHeaders = ['NAME', 'COUNTER', 'COMPANY CODE'];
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
                    'message' => 'Invalid template format. Expected headers: NAME, COUNTER, COMPANY CODE'
                ]);
                return;
            }

            // Get all valid company codes (code => id mapping)
            $validCompanyCodes = $this->counter->getAllCompanyCodes();

            $parsedData = [];

            foreach ($rows as $index => $row) {
                $rowNum = $index + 2;
                
                if (empty(trim($row[0] ?? '')) && empty(trim($row[1] ?? '')) && empty(trim($row[2] ?? ''))) {
                    continue;
                }

                $counterName = trim($row[0] ?? '');
                $counterCode = strtoupper(trim($row[1] ?? ''));
                $companyCode = strtoupper(trim($row[2] ?? ''));

                $rowErrors = [];
                $companyCodeId = null;

                // Validate counter name
                if (empty($counterName)) {
                    $rowErrors[] = 'NAME is required';
                } elseif (strlen($counterName) > 100) {
                    $rowErrors[] = 'NAME max 100 characters';
                }

                // Validate counter code
                if (empty($counterCode)) {
                    $rowErrors[] = 'COUNTER is required';
                } elseif (strlen($counterCode) > 10) {
                    $rowErrors[] = 'COUNTER max 10 characters';
                }

                // Validate and lookup company code
                if (empty($companyCode)) {
                    $rowErrors[] = 'COMPANY CODE is required';
                } else {
                    // Look up the company code ID
                    if (isset($validCompanyCodes[$companyCode])) {
                        $companyCodeId = $validCompanyCodes[$companyCode];
                    } else {
                        $rowErrors[] = "Company code '$companyCode' not found";
                    }
                }

                $parsedData[] = [
                    'row' => $rowNum,
                    'counter_name' => $counterName,
                    'counter_code' => $counterCode,
                    'company_code' => $companyCode,
                    'company_code_id' => $companyCodeId,
                    'counter_status' => 'ACTIVE',
                    'errors' => $rowErrors,
                    'valid' => empty($rowErrors)
                ];
            }

            // Check duplicates within the file
            $seenCombos = [];
            foreach ($parsedData as $index => &$item) {
                if ($item['valid']) {
                    $combo = $item['counter_name'] . '|' . $item['counter_code'] . '|' . $item['company_code_id'];
                    if (in_array($combo, $seenCombos)) {
                        $item['errors'][] = 'Duplicate in file';
                        $item['valid'] = false;
                    } else {
                        $seenCombos[] = $combo;
                    }
                }
            }
            unset($item);

            // Check duplicates in database
            $validData = array_filter($parsedData, fn($item) => $item['valid']);
            $duplicateIndices = $this->counter->checkDuplicates(array_values($validData));
            
            $validKeys = array_keys(array_filter($parsedData, fn($item) => $item['valid']));
            foreach ($duplicateIndices as $dupIndex) {
                $actualIndex = $validKeys[$dupIndex];
                $parsedData[$actualIndex]['errors'][] = 'Already exists in database';
                $parsedData[$actualIndex]['valid'] = false;
            }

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

    public function bulkInsert()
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
            $result = $this->counter->bulkInsert($items);

            if ($result['success']) {
                $this->logs->insert(
                    "Bulk Import",
                    "tbl_counter",
                    null,
                    "Bulk imported {$result['inserted']} counter records"
                );

                Response::json([
                    'status' => 'success',
                    'message' => "Successfully imported {$result['inserted']} counter records"
                ]);
            } else {
                Response::json([
                    'status' => 'error',
                    'message' => 'Import failed',
                    'errors' => $result['errors']
                ]);
            }

        } catch (Exception $e) {
            Response::json(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }
}
?>