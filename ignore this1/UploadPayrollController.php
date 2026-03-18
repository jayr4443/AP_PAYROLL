<?php
// controllers/UploadController.php

class UploadController {
    private $uploadDir = 'uploads/';
    private $allowedTypes = [
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.oasis.opendocument.spreadsheet',
        'application/octet-stream' // Sometimes Excel files are detected as this
    ];
    private $allowedExtensions = ['xls', 'xlsx', 'ods'];
    private $maxSize = 10485760; // 10MB
    
    public function __construct() {
        // Set headers first to ensure JSON response
        header('Content-Type: application/json');
        
        if (!file_exists($this->uploadDir)) {
            mkdir($this->uploadDir, 0777, true);
        }
    }
    
    public function getAll() {
        try {
            $files = $this->scanUploadDirectory();
            echo json_encode(['success' => true, 'data' => $files]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    public function upload($post) {
        try {
            if (!isset($_FILES['file'])) {
                echo json_encode(['success' => false, 'message' => 'No file uploaded']);
                exit;
            }
            
            $file = $_FILES['file'];
            
            // Validate file
            if ($file['error'] !== UPLOAD_ERR_OK) {
                echo json_encode(['success' => false, 'message' => 'Upload error occurred']);
                exit;
            }
            
            if ($file['size'] > $this->maxSize) {
                echo json_encode(['success' => false, 'message' => 'File size exceeds 10MB limit']);
                exit;
            }
            
            // Check extension
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, $this->allowedExtensions)) {
                echo json_encode(['success' => false, 'message' => 'Only Excel files (.xls, .xlsx) are allowed']);
                exit;
            }
            
            // Check MIME type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            if (!in_array($mimeType, $this->allowedTypes)) {
                echo json_encode(['success' => false, 'message' => 'Invalid file type. Only Excel files are allowed']);
                exit;
            }
            
            // Generate unique filename
            $storedName = uniqid() . '_' . time() . '.' . $extension;
            $filePath = $this->uploadDir . $storedName;
            
            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $filePath)) {
                echo json_encode([
                    'success' => true, 
                    'message' => 'Excel file uploaded successfully',
                    'filename' => $storedName
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to save file']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    public function delete($post) {
        try {
            $filename = $post['filename'] ?? null;
            
            if (!$filename) {
                echo json_encode(['success' => false, 'message' => 'Filename required']);
                exit;
            }
            
            $filePath = $this->uploadDir . $filename;
            
            if (file_exists($filePath)) {
                if (unlink($filePath)) {
                    echo json_encode(['success' => true, 'message' => 'File deleted successfully']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Failed to delete file']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'File not found']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    private function scanUploadDirectory() {
        $files = [];
        
        if (!is_dir($this->uploadDir)) {
            return $files;
        }
        
        $scannedFiles = array_diff(scandir($this->uploadDir), ['.', '..']);
        
        foreach ($scannedFiles as $filename) {
            $filePath = $this->uploadDir . $filename;
            
            if (is_file($filePath)) {
                $files[] = [
                    'filename' => $filename,
                    'size' => filesize($filePath),
                    'uploaded_at' => date('Y-m-d H:i:s', filemtime($filePath)),
                    'type' => mime_content_type($filePath)
                ];
            }
        }
        
        // Sort by modification time, newest first
        usort($files, function($a, $b) {
            return strtotime($b['uploaded_at']) - strtotime($a['uploaded_at']);
        });
        
        return $files;
    }

    public function getCategorizedData()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        try {
            $jsonData = file_get_contents('php://input');
            $data = json_decode($jsonData, true);
            
            if (empty($data) || !isset($data['payrollData']) || !isset($data['header'])) {
                Response::json(['status' => 'error', 'message' => 'Invalid data']);
                return;
            }
            
            // Debug: Check what reference keys are available
            $mappings = $this->payrollUpload->getCategoryMappings();
            $availableRefKeys = array_column($mappings, 'reference_key');
            
            $result = $this->payrollUpload->categorizePayrollData(
                $data['payrollData'], 
                $data['header']
            );
            
            // Add debug info
            $result['debug'] = [
                'available_reference_keys' => array_unique($availableRefKeys),
                'departments_count' => count($data['payrollData']),
                'mappings_count' => count($mappings)
            ];
            
            Response::json($result);
            
        } catch (Exception $e) {
            Response::json(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function exportCategorized()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $data = json_decode($_POST['data'], true);
        
        require_once 'vendor/autoload.php';
        
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Categorized');
        
        // Header
        $sheet->setCellValue('A1', $data['header']['company_name']);
        $sheet->setCellValue('A2', $data['header']['period_cover']);
        
        // Grand Totals
        $row = 4;
        $sheet->setCellValue('A' . $row, 'Category');
        $sheet->setCellValue('B' . $row, 'Line Item');
        $sheet->setCellValue('C' . $row, 'GL Account');
        $sheet->setCellValue('D' . $row, 'Amount');
        $row++;
        
        foreach ($data['grand_totals'] as $item) {
            $sheet->setCellValue('A' . $row, $item['category_name']);
            $sheet->setCellValue('B' . $row, $item['sub_2']);
            $sheet->setCellValue('C' . $row, $item['gl_account']);
            $sheet->setCellValue('D' . $row, $item['amount']);
            $row++;
        }
        
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="categorized_payroll.xlsx"');
        
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }
}
?>