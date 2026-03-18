<?php 
require_once 'models/CostCenter.php'; 
require_once 'models/logs.php';
require_once 'core/Response.php';

class CostCenterController
{
    private $costcenter, $logs;

    public function __construct()
    {
        $this->costcenter = new CostCenter();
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

        $result = $this->costcenter->getAll($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function insert_center($data)
    {
        $insertedId = $this->costcenter->insert($data);

        if ($insertedId) {
            $this->logs->insert(
                "Add",
                "tbl_costcenter",
                $insertedId,
                "Added new cost center: {$data['cost_center']}"
            );

            Response::success("Added new cost center: {$data['cost_center']}");
        } else {
            Response::error("Failed to add cost center: {$data['cost_center']}");
        }
    }

    public function update_center($data)
    {
        $result = $this->costcenter->update($data);

        if ($result === true) {
            $this->logs->insert(
                "Update",
                "tbl_costcenter",
                $data['id'],
                "Updated cost center: {$data['cost_center']}"
            );

            Response::success("Updated cost center: {$data['cost_center']}");
        } else {
            Response::error(is_string($result) ? $result : "Failed to update cost center: {$data['cost_center']}");
        }
    }

    public function downloadTemplate()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="costcenter_template.xlsx"');
        header('Cache-Control: max-age=0');

        require_once 'vendor/autoload.php';
        
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Cost Centers');
        
        // Set headers - 3 COLUMNS ONLY
        $sheet->setCellValue('A1', 'COST CENTER');
        $sheet->setCellValue('B1', 'DEPARTMENT/STORE');
        $sheet->setCellValue('C1', 'COMPANY CODE');
        
        // Style headers
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ];
        $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);
        
        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(35);
        $sheet->getColumnDimension('C')->setWidth(18);
        
        // Add sample data
        $sheet->setCellValue('A2', 'CC001');
        $sheet->setCellValue('B2', 'IT Department');
        $sheet->setCellValue('C2', '1000');
        
        // Add instructions sheet
        $instructionSheet = $spreadsheet->createSheet();
        $instructionSheet->setTitle('Instructions');
        $instructionSheet->setCellValue('A1', 'INSTRUCTIONS FOR COST CENTER UPLOAD');
        $instructionSheet->setCellValue('A3', '1. Fill in the data in the "Cost Centers" sheet');
        $instructionSheet->setCellValue('A4', '2. COST CENTER - Cost center code (max 20 chars) - Required');
        $instructionSheet->setCellValue('A5', '3. DEPARTMENT/STORE - Must match an existing Department or Store name - Required');
        $instructionSheet->setCellValue('A6', '4. COMPANY CODE - Must match an existing active company code - Required');
        $instructionSheet->setCellValue('A7', '5. Do not modify the header row');
        $instructionSheet->setCellValue('A8', '6. Delete the sample row before uploading');
        $instructionSheet->setCellValue('A10', 'NOTE: System will automatically detect if the value is a Department or Store.');
        $instructionSheet->setCellValue('A11', 'NOTE: Refer to the reference sheets for valid values.');
        $instructionSheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $instructionSheet->getStyle('A10:A11')->getFont()->setBold(true)->getColor()->setRGB('dc3545');
        $instructionSheet->getColumnDimension('A')->setWidth(70);
        
        // Add company codes reference sheet
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Company Codes');
        $refSheet->setCellValue('A1', 'AVAILABLE COMPANY CODES');
        $refSheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $refSheet->setCellValue('A2', 'Company Code');
        $refSheet->setCellValue('B2', 'Company Name');
        $refSheet->getStyle('A2:B2')->getFont()->setBold(true);
        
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
        
        // Add departments & stores reference sheet (COMBINED)
        $deptStoreSheet = $spreadsheet->createSheet();
        $deptStoreSheet->setTitle('Departments & Stores');
        $deptStoreSheet->setCellValue('A1', 'AVAILABLE DEPARTMENTS & STORES');
        $deptStoreSheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $deptStoreSheet->setCellValue('A2', 'Name');
        $deptStoreSheet->setCellValue('B2', 'Type');
        $deptStoreSheet->getStyle('A2:B2')->getFont()->setBold(true);
        
        $allDepts = $this->costcenter->getAllDepartments();
        $allStores = $this->costcenter->getAllStores();
        
        $row = 3;
        foreach (array_keys($allDepts) as $deptName) {
            $deptStoreSheet->setCellValue('A' . $row, $deptName);
            $deptStoreSheet->setCellValue('B' . $row, 'Department');
            $row++;
        }
        foreach (array_keys($allStores) as $storeName) {
            $deptStoreSheet->setCellValue('A' . $row, $storeName);
            $deptStoreSheet->setCellValue('B' . $row, 'Store');
            $row++;
        }
        $deptStoreSheet->getColumnDimension('A')->setWidth(40);
        $deptStoreSheet->getColumnDimension('B')->setWidth(15);
        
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
            
            // Validate header - 3 COLUMNS ONLY
            $expectedHeaders = ['COST CENTER', 'DEPARTMENT/STORE', 'COMPANY CODE'];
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
                    'message' => 'Invalid template format. Expected headers: COST CENTER, DEPARTMENT/STORE, COMPANY CODE'
                ]);
                return;
            }

            // Get all valid lookup data
            $validCompanyCodes = $this->costcenter->getAllCompanyCodes();
            $validDepartments = $this->costcenter->getAllDepartments();
            $validStores = $this->costcenter->getAllStores();

            $parsedData = [];

            foreach ($rows as $index => $row) {
                $rowNum = $index + 2;
                
                // Skip empty rows
                if (empty(trim($row[0] ?? '')) && empty(trim($row[1] ?? '')) && empty(trim($row[2] ?? ''))) {
                    continue;
                }

                $costCenter = strtoupper(trim($row[0] ?? ''));
                $deptStore = trim($row[1] ?? '');
                $companyCode = strtoupper(trim($row[2] ?? ''));

                $rowErrors = [];
                $companyCodeId = null;
                $departmentId = null;
                $storeLocationId = null;
                $deptStoreType = null;

                // Validate cost center
                if (empty($costCenter)) {
                    $rowErrors[] = 'COST CENTER is required';
                } elseif (strlen($costCenter) > 20) {
                    $rowErrors[] = 'COST CENTER max 20 characters';
                }

                // Validate and lookup department/store (COMBINED COLUMN)
                if (empty($deptStore)) {
                    $rowErrors[] = 'DEPARTMENT/STORE is required';
                } else {
                    $deptStoreKey = strtoupper($deptStore);
                    
                    // Check if it's a department first
                    if (isset($validDepartments[$deptStoreKey])) {
                        $departmentId = $validDepartments[$deptStoreKey];
                        $deptStoreType = 'Department';
                    } 
                    // Then check if it's a store
                    elseif (isset($validStores[$deptStoreKey])) {
                        $storeLocationId = $validStores[$deptStoreKey];
                        $deptStoreType = 'Store';
                    } 
                    else {
                        $rowErrors[] = "Department/Store '$deptStore' not found";
                    }
                }

                // Validate company code (required)
                if (empty($companyCode)) {
                    $rowErrors[] = 'COMPANY CODE is required';
                } else {
                    if (isset($validCompanyCodes[$companyCode])) {
                        $companyCodeId = $validCompanyCodes[$companyCode];
                    } else {
                        $rowErrors[] = "Company code '$companyCode' not found";
                    }
                }

                $parsedData[] = [
                    'row' => $rowNum,
                    'cost_center' => $costCenter,
                    'dept_store' => $deptStore,
                    'dept_store_type' => $deptStoreType,
                    'company_code' => $companyCode,
                    'department_id' => $departmentId,
                    'store_location_id' => $storeLocationId,
                    'company_code_id' => $companyCodeId,
                    'center_status' => 'ACTIVE',
                    'errors' => $rowErrors,
                    'valid' => empty($rowErrors)
                ];
            }

            // Check duplicates within the file (based on cost_center)
            $seenCombos = [];
            foreach ($parsedData as $index => &$item) {
                if ($item['valid']) {
                    // Create unique key using cost_center + department_id + store_location_id
                    $key = $item['cost_center'] . '|' . ($item['department_id'] ?? 'null') . '|' . ($item['store_location_id'] ?? 'null');
                    
                    if (in_array($key, $seenCombos)) {
                        $item['errors'][] = 'Duplicate in file';
                        $item['valid'] = false;
                    } else {
                        $seenCombos[] = $key;
                    }
                }
            }
            unset($item);

            // Check duplicates in database
            $validData = array_filter($parsedData, fn($item) => $item['valid']);
            $duplicateIndices = $this->costcenter->checkDuplicates(array_values($validData));
            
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
            $result = $this->costcenter->bulkInsert($items);

            if ($result['success']) {
                $this->logs->insert(
                    "Bulk Import",
                    "tbl_costcenter",
                    null,
                    "Bulk imported {$result['inserted']} cost center records"
                );

                Response::json([
                    'status' => 'success',
                    'message' => "Successfully imported {$result['inserted']} cost center records"
                ]);
            } else {
                // Show first error in message for debugging
                $firstError = $result['errors'][0] ?? 'Unknown error';
                Response::json([
                    'status' => 'error',
                    'message' => 'Import failed: ' . $firstError,
                    'errors' => $result['errors']
                ]);
            }

        } catch (Exception $e) {
            Response::json(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }
}
?>