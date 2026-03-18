<?php
require_once 'models/CompanyCode.php';
require_once 'models/logs.php';
require_once 'core/Response.php';

class CompanyCodeController
{
    private $companyCode, $logs;

    public function __construct()
    {
        $this->companyCode = new CompanyCode();
        $this->logs = new Logs();
    }

    public function getAll()
    {
        // Clean any output buffers before sending JSON
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $draw   = intval($_POST['draw'] ?? 0);
        $start  = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $search = $_POST['search']['value'] ?? '';

        $result = $this->companyCode->getAll($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function insert($data)
    {
        $insertedId = $this->companyCode->insert($data);

        if ($insertedId) {
            $this->logs->insert(
                "ADD",
                "tbl_companycode",
                $insertedId,
                "Added new company code: {$data['company_code']} - {$data['company_name']}"
            );

            response::success("Added new company code: {$data['company_code']} - {$data['company_name']}");
        } else {
            response::error("Failed to add company code: {$data['company_code']} - {$data['company_name']}");
        }
    }

    public function update($data)
    {
        $result = $this->companyCode->update($data);

        if($result === true) {
            $this->logs->insert(
                "UPDATE",
                "tbl_companycode",
                $data['id'],
                "Updated company code: {$data['company_code']} - {$data['company_name']}"
            );

            response::success("Updated company code: {$data['company_code']} - {$data['company_name']}");
        } else {
            response::error(is_string($result) ? $result : "Failed to update company code: {$data['company_code']} - {$data['company_name']}");
        }
    }

    // Add these methods to your CompanyCodeController class

    public function downloadTemplate()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="company_code_template.xlsx"');
        header('Cache-Control: max-age=0');

        require_once 'vendor/autoload.php';
        
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        
        // Set headers
        $sheet->setCellValue('A1', 'COMPANY CODE');
        $sheet->setCellValue('B1', 'COMPANY NAME');
        $sheet->setCellValue('C1', 'TYPE');
        
        // Style headers
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ];
        $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);
        
        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(40);
        $sheet->getColumnDimension('C')->setWidth(18);
        
        // Add sample data
        $sheet->setCellValue('A2', '1000');
        $sheet->setCellValue('B2', 'Sample Company Name');
        $sheet->setCellValue('C2', 'LEADING');
        
        // Add instructions sheet
        $instructionSheet = $spreadsheet->createSheet();
        $instructionSheet->setTitle('Instructions');
        $instructionSheet->setCellValue('A1', 'INSTRUCTIONS FOR COMPANY CODE UPLOAD');
        $instructionSheet->setCellValue('A3', '1. Fill in the data in the first sheet');
        $instructionSheet->setCellValue('A4', '2. COMPANY CODE - Unique code (max 10 chars) - Required');
        $instructionSheet->setCellValue('A5', '3. COMPANY NAME - Full name (max 100 chars) - Required');
        $instructionSheet->setCellValue('A6', '4. TYPE - Must be LEADING or NON-LEADING - Required');
        $instructionSheet->setCellValue('A7', '5. Do not modify the header row');
        $instructionSheet->setCellValue('A8', '6. Delete the sample row before uploading');
        $instructionSheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $instructionSheet->getColumnDimension('A')->setWidth(60);
        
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
            $expectedHeaders = ['COMPANY CODE', 'COMPANY NAME', 'TYPE'];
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
                    'message' => 'Invalid template format. Expected headers: COMPANY CODE, COMPANY NAME, TYPE'
                ]);
                return;
            }

            $validTypes = ['LEADING', 'NON-LEADING'];
            $parsedData = [];

            foreach ($rows as $index => $row) {
                $rowNum = $index + 2;
                
                if (empty(trim($row[0] ?? '')) && empty(trim($row[1] ?? '')) && empty(trim($row[2] ?? ''))) {
                    continue;
                }

                $companyCode = strtoupper(trim($row[0] ?? ''));
                $companyName = trim($row[1] ?? '');
                $codeType = strtoupper(trim($row[2] ?? ''));

                $rowErrors = [];

                if (empty($companyCode)) {
                    $rowErrors[] = 'COMPANY CODE is required';
                } elseif (strlen($companyCode) > 10) {
                    $rowErrors[] = 'COMPANY CODE max 10 characters';
                }

                if (empty($companyName)) {
                    $rowErrors[] = 'COMPANY NAME is required';
                } elseif (strlen($companyName) > 100) {
                    $rowErrors[] = 'COMPANY NAME max 100 characters';
                }

                if (empty($codeType)) {
                    $rowErrors[] = 'TYPE is required';
                } elseif (!in_array($codeType, $validTypes)) {
                    $rowErrors[] = 'TYPE must be LEADING or NON-LEADING';
                }

                $parsedData[] = [
                    'row' => $rowNum,
                    'company_code' => $companyCode,
                    'company_name' => $companyName,
                    'code_type' => $codeType,
                    'code_status' => 'ACTIVE',
                    'errors' => $rowErrors,
                    'valid' => empty($rowErrors)
                ];
            }

            // Check duplicates in file
            $seenCodes = [];
            foreach ($parsedData as $index => &$item) {
                if ($item['valid'] && !empty($item['company_code'])) {
                    if (in_array($item['company_code'], $seenCodes)) {
                        $item['errors'][] = 'Duplicate in file';
                        $item['valid'] = false;
                    } else {
                        $seenCodes[] = $item['company_code'];
                    }
                }
            }
            unset($item);

            // Check duplicates in database
            $validData = array_filter($parsedData, fn($item) => $item['valid']);
            $duplicateIndices = $this->companyCode->checkDuplicates(array_values($validData));
            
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
            $result = $this->companyCode->bulkInsert($items);

            if ($result['success']) {
                $this->logs->insert(
                    "Bulk Import",
                    "tbl_companycode",
                    null,
                    "Bulk imported {$result['inserted']} company code records"
                );

                Response::json([
                    'status' => 'success',
                    'message' => "Successfully imported {$result['inserted']} company code records"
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