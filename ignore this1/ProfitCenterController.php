<?php 
require_once 'models/ProfitCenter.php';
require_once 'models/logs.php';
require_once 'core/Response.php';


class ProfitCenterController
{
    private $profitCenter, $logs;

    public function __construct()
    {
        $this->profitCenter = new ProfitCenter();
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

        $result = $this->profitCenter->getAll($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function insert_center()
    {
        $data = [
            'other_income' => $_POST['other_income'] ?? '',
            'center_code' => $_POST['center_code'] ?? '',
            'center_status' => $_POST['center_status'] ?? 'ACTIVE'
        ];

        $result = $this->profitCenter->insert($data);

        if ($result === true) {
            $this->logs->insert(
                "Add",
                "tbl_profit_center",
                null,
                "Added new profit center: {$data['center_code']} - {$data['other_income']}"
            );

            Response::json([
                'status'  => 'success',
                'message' => "Added new profit center: {$data['center_code']} - {$data['other_income']}"
            ]);
        } else {
            Response::json([
                'status'  => 'error',
                'message' => is_string($result) ? $result : 'Failed to add profit center'
            ]);
        }
    }

    public function update_center()
    {
        $data = [
            'id'           => $_POST['id'] ?? '',
            'other_income' => $_POST['other_income'] ?? '',
            'center_code'  => $_POST['center_code'] ?? '',
            'center_status'=> $_POST['center_status'] ?? 'ACTIVE'
        ];

        $result = $this->profitCenter->update($data);

        if ($result === true) {
            $this->logs->insert(
                "Update",
                "tbl_profitcenter",
                $data['id'],
                "Updated profit center: {$data['center_code']} - {$data['other_income']}"
            );

            Response::json([
                'status'  => 'success',
                'message' => "Updated profit center: {$data['center_code']} - {$data['other_income']}"
            ]);
        } else {
            Response::json([
                'status'  => 'error',
                'message' => is_string($result) ? $result : 'Failed to update profit center'
            ]);
        }
    }

    public function downloadTemplate()
    {
        // Clean output buffers
        while (ob_get_level()) {
            ob_end_clean();
        }

        // Set headers for Excel download
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="profit_center_template.xlsx"');
        header('Cache-Control: max-age=0');

        // Create a simple Excel file using PhpSpreadsheet
        require_once 'vendor/autoload.php';
        
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        
        // Set headers
        $sheet->setCellValue('A1', 'OTHER INCOME');
        $sheet->setCellValue('B1', 'PROFIT CENTER');
        
        // Style headers
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ];
        $sheet->getStyle('A1:B1')->applyFromArray($headerStyle);
        
        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(30);
        $sheet->getColumnDimension('B')->setWidth(20);
        
        // Add sample data
        $sheet->setCellValue('A2', 'HMO100');
        $sheet->setCellValue('B2', '1090000010');
        
        // Add instructions sheet
        $instructionSheet = $spreadsheet->createSheet();
        $instructionSheet->setTitle('Instructions');
        $instructionSheet->setCellValue('A1', 'INSTRUCTIONS FOR PROFIT CENTER UPLOAD');
        $instructionSheet->setCellValue('A3', '1. Fill in the data in the first sheet (Sheet1)');
        $instructionSheet->setCellValue('A4', '2. OTHER INCOME - The income text/code (Required)');
        $instructionSheet->setCellValue('A5', '3. PROFIT CENTER - The profit center code (Required)');
        $instructionSheet->setCellValue('A6', '4. Do not modify the header row');
        $instructionSheet->setCellValue('A7', '5. Delete the sample row before uploading');
        $instructionSheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $instructionSheet->getColumnDimension('A')->setWidth(60);
        
        $spreadsheet->setActiveSheetIndex(0);
        
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    public function uploadExcel()
    {
        // Clean output buffers
        while (ob_get_level()) {
            ob_end_clean();
        }

        try {
            if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
                Response::json(['status' => 'error', 'message' => 'No file uploaded or upload error']);
                return;
            }

            $file = $_FILES['excel_file'];

            // Check file extension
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
            $expectedHeaders = ['OTHER INCOME', 'PROFIT CENTER'];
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
                    'message' => 'Invalid template format. Please use the provided template. Expected headers: OTHER INCOME, PROFIT CENTER'
                ]);
                return;
            }

            // Parse data
            $parsedData = [];

            foreach ($rows as $index => $row) {
                $rowNum = $index + 2; // Account for header and 0-index
                
                // Skip empty rows
                if (empty(trim($row[0] ?? '')) && empty(trim($row[1] ?? ''))) {
                    continue;
                }

                $otherIncome = trim($row[0] ?? '');
                $centerCode = trim($row[1] ?? '');

                $rowErrors = [];

                if (empty($otherIncome)) {
                    $rowErrors[] = 'OTHER INCOME is required';
                }
                if (empty($centerCode)) {
                    $rowErrors[] = 'PROFIT CENTER is required';
                }

                $parsedData[] = [
                    'row' => $rowNum,
                    'other_income' => $otherIncome,
                    'center_code' => $centerCode,
                    'center_status' => 'ACTIVE',
                    'errors' => $rowErrors,
                    'valid' => empty($rowErrors)
                ];
            }

            // Check duplicates within the file itself
            $seenCombos = [];
            foreach ($parsedData as $index => &$item) {
                if ($item['valid']) {
                    $combo = $item['other_income'] . '|' . $item['center_code'];
                    if (in_array($combo, $seenCombos)) {
                        $item['errors'][] = 'Duplicate in file';
                        $item['valid'] = false;
                    } else {
                        $seenCombos[] = $combo;
                    }
                }
            }
            unset($item);

            // Check for duplicates in database
            $validData = array_filter($parsedData, fn($item) => $item['valid']);
            $duplicateIndices = $this->profitCenter->checkDuplicates(array_values($validData));
            
            // Map back to original indices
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
    public function checkDuplicates($dataArray)
    {
        try {
            $conn = $this->connect();
            $duplicates = [];

            $stmt = $conn->prepare("SELECT id FROM tbl_profitcenter WHERE other_income = ? AND center_code = ?");

            foreach ($dataArray as $index => $data) {
                $stmt->execute([$data['other_income'], $data['center_code']]);
                if ($stmt->fetch()) {
                    $duplicates[] = $index;
                }
            }

            return $duplicates;
        } catch (PDOException $e) {
            return [];
        }
    }

    public function bulkInsert()
    {
        // Clean output buffers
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
            $result = $this->profitCenter->bulkInsert($items);

            if ($result['success']) {
                $this->logs->insert(
                    "Bulk Import",
                    "tbl_profitcenter",
                    null,
                    "Bulk imported {$result['inserted']} profit center records"
                );

                Response::json([
                    'status' => 'success',
                    'message' => "Successfully imported {$result['inserted']} profit center records"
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