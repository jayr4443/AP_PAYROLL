<?php
require_once 'core/Database.php';
require_once 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

class PayrollUpload extends Database
{
    /**
     * Normalize string for comparison
     * Removes all punctuation, spaces, and converts to uppercase
     */
    private function normalizeString($string, $removeSpaces = false)
    {
        // Convert to uppercase
        $string = strtoupper($string);
        // Remove dots, commas, dashes, and other punctuation
        $string = preg_replace('/[.,\-\'\"()]+/', '', $string);
        
        if ($removeSpaces) {
            // Remove ALL spaces for strict comparison
            $string = preg_replace('/\s+/', '', $string);
        } else {
            // Replace multiple spaces with single space
            $string = preg_replace('/\s+/', ' ', $string);
        }
        
        // Trim
        $string = trim($string);
        
        return $string;
    }

    /**
     * Check if two strings match using multiple strategies
     * Returns false if either string is empty
     */
    private function stringsMatch($string1, $string2)
    {
        // Don't match if either string is empty
        if (empty(trim($string1)) || empty(trim($string2))) {
            return false;
        }
        
        // Strategy 1: Exact match after basic normalization
        $norm1 = $this->normalizeString($string1, false);
        $norm2 = $this->normalizeString($string2, false);
        
        if ($norm1 === $norm2) {
            return true;
        }
        
        // Strategy 2: Match after removing ALL spaces
        $noSpace1 = $this->normalizeString($string1, true);
        $noSpace2 = $this->normalizeString($string2, true);
        
        if ($noSpace1 === $noSpace2) {
            return true;
        }
        
        // Strategy 3: One contains the other (no spaces)
        if (strpos($noSpace1, $noSpace2) !== false || strpos($noSpace2, $noSpace1) !== false) {
            return true;
        }
        
        // Strategy 4: Similarity percentage (for slight variations)
        similar_text($noSpace1, $noSpace2, $percent);
        if ($percent >= 85) {
            return true;
        }
        
        return false;
    }

    /**
     * Get cost center by company name and department with fuzzy matching
     */
    public function getCostCenterByDepartment($companyName, $department)
    {
        try {
            $conn = $this->connect();
            
            // Get all active cost centers from the view where department is not null
            $sql = "SELECT cost_center, department, store, company_name 
                    FROM vw_costcenter
                    WHERE costcenter_status = 'ACTIVE'
                    AND (department IS NOT NULL OR store IS NOT NULL)";
            
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            $allCostCenters = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Find matching cost center
            foreach ($allCostCenters as $cc) {
                // Check if company matches
                $companyMatch = $this->stringsMatch($companyName, $cc['company_name'] ?? '');
                
                if (!$companyMatch) {
                    continue; // Skip if company doesn't match
                }
                
                // Check if department matches (department field)
                $deptMatch = false;
                if (!empty($cc['department'])) {
                    $deptMatch = $this->stringsMatch($department, $cc['department']);
                }
                
                // Check if department matches store (for store-based lookups)
                $storeMatch = false;
                if (!empty($cc['store'])) {
                    $storeMatch = $this->stringsMatch($department, $cc['store']);
                }
                
                if ($deptMatch || $storeMatch) {
                    return $cc['cost_center'];
                }
            }
            
            return null;
            
        } catch (PDOException $e) {
            error_log("Cost center lookup error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Parse Excel file - header and employee data
     */
    public function parseExcel($filePath)
    {
        try {
            $spreadsheet = IOFactory::load($filePath);
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();
            
            // === PARSE HEADER ===
            $companyName = trim($sheet->getCell('A1')->getValue() ?? '');
            $monthPeriod = trim($sheet->getCell('B2')->getValue() ?? '');
            $periodCover = trim($sheet->getCell('B3')->getValue() ?? '');
            $payrollRunType = trim($sheet->getCell('B4')->getValue() ?? '');
            $payrollType = $this->extractPayrollType($periodCover);
            $periodNumber = $this->extractPeriodNumber($monthPeriod);

            // === FIND HEADER ROW TO GET COLUMN MAPPING ===
            $headerRow = $this->findHeaderRow($sheet, $highestRow);
            $columnMap = $this->getColumnMapping($sheet, $headerRow);
            
            // === PARSE DEPARTMENTS ===
            $departments = [];
            $currentDepartment = null;
            
            for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
                $cellA = trim($sheet->getCell('A' . $row)->getValue() ?? '');
                
                // Check if this is a department row
                if (stripos($cellA, 'Department:') !== false) {
                    $currentDepartment = trim(str_ireplace('Department:', '', $cellA));
                    continue;
                }
                
                // Check if this is a Sub Total row - GET THE AMOUNTS
                if (stripos($cellA, 'Sub Total') !== false && $currentDepartment !== null) {
                    $deptData = $this->extractSubTotalRow($sheet, $row, $columnMap);
                    $deptData['department'] = $currentDepartment;
                    
                    // Get cost center
                    $costCenter = $this->getCostCenterByDepartment($companyName, $currentDepartment);
                    $deptData['cost_center'] = $costCenter ?? 'NOT FOUND';
                    
                    // Categorize the data
                    $deptData['categories'] = $this->categorizeAmounts($deptData);
                    
                    $departments[] = $deptData;
                    $currentDepartment = null;
                    continue;
                }
            }

            return [
                'status' => 'success',
                'header' => [
                    'company_name'     => $companyName,
                    'month_period'     => $monthPeriod,
                    'period_cover'     => $periodCover,
                    'payroll_run_type' => $payrollRunType,
                    'payroll_type'     => $payrollType,
                    'period_number'    => $periodNumber
                ],
                'data' => $departments
            ];

        } catch (Exception $e) {
            return [
                'status'  => 'error',
                'message' => 'Failed to parse Excel: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Find the header row
     */
    private function findHeaderRow($sheet, $highestRow)
    {
        for ($row = 1; $row <= $highestRow; $row++) {
            $cellA = strtoupper(trim($sheet->getCell('A' . $row)->getValue() ?? ''));
            if (strpos($cellA, 'EMPLOYEE') !== false) {
                return $row;
            }
        }
        return 5; // Default
    }

    /**
     * Get column mapping from header row
     */
    private function getColumnMapping($sheet, $headerRow)
    {
        $mapping = [];
        $highestCol = $sheet->getHighestColumn();
        $highestColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestCol);
        
        for ($col = 1; $col <= $highestColIndex; $col++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
            $header = strtoupper(trim($sheet->getCell($colLetter . $headerRow)->getValue() ?? ''));
            $header = preg_replace('/\s+/', ' ', $header); // Normalize spaces
            
            // Map headers to standard keys
            if (strpos($header, 'OVERTIME') !== false) $mapping['overtime'] = $colLetter;
            if (strpos($header, 'GROSS') !== false) $mapping['gross_income'] = $colLetter;
            if ($header === 'SSS' || $header === 'SSS PREMIUM') $mapping['sss'] = $colLetter;
            if (strpos($header, 'SSS MPF') !== false && strpos($header, 'ER') === false) $mapping['sss_mpf'] = $colLetter;
            if ($header === 'PHIC' || $header === 'PHIC PREMIUM') $mapping['phic'] = $colLetter;
            if ($header === 'HDMF' || $header === 'HDMF PREMIUM') $mapping['hdmf'] = $colLetter;
            if (strpos($header, 'ADDITIONAL') !== false && strpos($header, 'HDMF') !== false) $mapping['additional_hdmf'] = $colLetter;
            if (strpos($header, 'WTAX') !== false) $mapping['wtax'] = $colLetter;
            if (strpos($header, 'SSSLOAN') !== false || strpos($header, 'SSS LOAN') !== false || strpos($header, 'SSSLOANS') !== false) $mapping['sss_loans'] = $colLetter;
            if (strpos($header, 'HDMFLOAN') !== false || strpos($header, 'HDMF LOAN') !== false || strpos($header, 'HDMFLOANS') !== false) $mapping['hdmf_loans'] = $colLetter;
            if (strpos($header, 'OTHER LOAN') !== false || strpos($header, 'OTHER DEDUCTION') !== false) $mapping['other_deductions'] = $colLetter;
            if (strpos($header, 'TOTAL DEDUCTION') !== false) $mapping['total_deductions'] = $colLetter;
            if (strpos($header, 'NET PAY') !== false || strpos($header, 'NETPAY') !== false) $mapping['net_pay'] = $colLetter;
            if (strpos($header, 'SSS EC') !== false) $mapping['sss_ec_share'] = $colLetter;
            if (strpos($header, 'SSS ER') !== false && strpos($header, 'MPF') === false) $mapping['sss_er_share'] = $colLetter;
            if (strpos($header, 'SSS MPF') !== false && strpos($header, 'ER') !== false) $mapping['sss_mpfer'] = $colLetter;
            if (strpos($header, 'PHIC ER') !== false) $mapping['phic_er_share'] = $colLetter;
            if (strpos($header, 'HDMF ER') !== false) $mapping['hdmf_er_share'] = $colLetter;
            if ($header === 'MANNING' || strpos($header, 'MANNING') !== false) $mapping['manning'] = $colLetter;
        }
        
        // Also check column B for manning (Sub Total row usually has manning in column B)
        $mapping['manning_col'] = 'B';
        
        return $mapping;
    }

    /**
     * Extract amounts from Sub Total row
     */
    private function extractSubTotalRow($sheet, $row, $columnMap)
    {
        $data = [
            'manning' => 0,
            'overtime' => 0,
            'gross_income' => 0,
            'sss' => 0,
            'sss_mpf' => 0,
            'phic' => 0,
            'hdmf' => 0,
            'additional_hdmf' => 0,
            'wtax' => 0,
            'sss_loans' => 0,
            'hdmf_loans' => 0,
            'other_deductions' => 0,
            'total_deductions' => 0,
            'net_pay' => 0,
            'sss_ec_share' => 0,
            'sss_er_share' => 0,
            'sss_mpfer' => 0,
            'phic_er_share' => 0,
            'hdmf_er_share' => 0
        ];
        
        // Get manning from column B
        $data['manning'] = intval($sheet->getCell('B' . $row)->getValue() ?? 0);
        
        foreach ($columnMap as $key => $col) {
            if ($key === 'manning_col') continue;
            if (isset($data[$key])) {
                $data[$key] = floatval($sheet->getCell($col . $row)->getValue() ?? 0);
            }
        }
        
        return $data;
    }

    /**
     * Categorize amounts into groups
     */
    private function categorizeAmounts($data)
    {
        return [
            'SALARIES' => [
                ['name' => 'Overtime', 'amount' => $data['overtime']],
                ['name' => 'Gross Income', 'amount' => $data['gross_income']],
            ],
            'STATUTORY DEDUCTIONS' => [
                ['name' => 'SSS Premium', 'amount' => $data['sss']],
                ['name' => 'SSS MPF', 'amount' => $data['sss_mpf']],
                ['name' => 'PHIC Premium', 'amount' => $data['phic']],
                ['name' => 'HDMF Premium', 'amount' => $data['hdmf']],
                ['name' => 'Additional HDMF', 'amount' => $data['additional_hdmf']],
                ['name' => 'Withholding Tax', 'amount' => $data['wtax']],
            ],
            'LOAN DEDUCTIONS' => [
                ['name' => 'SSS Loans/Cal Loans', 'amount' => $data['sss_loans']],
                ['name' => 'HDMF Loans/Cal Loans', 'amount' => $data['hdmf_loans']],
                ['name' => 'Other Loan & Deductions', 'amount' => $data['other_deductions']],
            ],
            'EMPLOYER SHARE' => [
                ['name' => 'SSS EC Share', 'amount' => $data['sss_ec_share']],
                ['name' => 'SSS ER Share', 'amount' => $data['sss_er_share']],
                ['name' => 'SSS MPF ER', 'amount' => $data['sss_mpfer']],
                ['name' => 'PHIC ER Share', 'amount' => $data['phic_er_share']],
                ['name' => 'HDMF ER Share', 'amount' => $data['hdmf_er_share']],
            ],
            'SUMMARY' => [
                ['name' => 'Total Deductions', 'amount' => $data['total_deductions']],
                ['name' => 'Net Pay', 'amount' => $data['net_pay']],
            ]
        ];
    }

    /**
     * Get cell value as float
     */
    private function getCellValue($sheet, $cell)
    {
        $value = $sheet->getCell($cell)->getValue();
        return floatval($value ?? 0);
    }

    /**
     * Find the row where actual data starts
     */
    private function findDataStartRow($sheet, $highestRow)
    {
        for ($row = 1; $row <= $highestRow; $row++) {
            $cellA = trim($sheet->getCell('A' . $row)->getValue() ?? '');
            if (stripos($cellA, 'EMPLOYEE ID') !== false || stripos($cellA, 'EMPLOYEE_ID') !== false) {
                return $row + 1;
            }
        }
        return 6;
    }

    /**
     * Extract payroll type from Period Cover
     */
    private function extractPayrollType($periodCover)
    {
        if (empty($periodCover)) return '';
        if (preg_match('/PAYROLL[- ]?(\w+)/i', $periodCover, $matches)) {
            return strtoupper(trim($matches[1]));
        }
        return '';
    }

    /**
     * Extract period number (month number)
     */
    private function extractPeriodNumber($monthPeriod)
    {
        if (empty($monthPeriod)) return '';
        
        $months = [
            'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4,
            'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8,
            'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12
        ];
        
        $monthPeriodLower = strtolower($monthPeriod);
        foreach ($months as $name => $number) {
            if (strpos($monthPeriodLower, $name) !== false) {
                return $number;
            }
        }
        return '';
    }

    /**
     * Get all category mappings with reference keys
     */
    public function getCategoryMappings()
    {
        try {
            $conn = $this->connect();
            
            $sql = "SELECT 
                        category_id,
                        category_name,
                        line_item_id,
                        sub_2,
                        gl_account,
                        assignment_id,
                        assignment,
                        reference_key,
                        status
                    FROM vw_category_items 
                    WHERE status = 'ACTIVE'
                    ORDER BY category_name, sub_2";
            
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    /**
     * Categorize payroll data using reference keys (on-the-fly, no storage)
     */
    public function categorizePayrollData($payrollData, $header)
    {
        try {
            $categoryMappings = $this->getCategoryMappings();
            
            // Build reference key lookup
            $refKeyToCategory = [];
            foreach ($categoryMappings as $mapping) {
                $refKey = strtolower($mapping['reference_key']);
                $refKeyToCategory[$refKey] = $mapping;
            }
            
            // Payroll columns that map to reference keys
            $columnMapping = [
                'sss' => 'sss',
                'sss_mpf' => 'sss_mpf',
                'phic' => 'phic',
                'hdmf' => 'hdmf',
                'additional_hdmf' => 'additional_hdmf',
                'wtax' => 'wtax',
                'sss_loans' => 'sss_loans',
                'hdmf_loans' => 'hdmf_loans',
                'other_deductions' => 'other_deductions',
                'gross_income' => 'gross_income',
                'overtime' => 'overtime',
                'net_pay' => 'net_pay',
                'sss_ec_share' => 'sss_ec_share',
                'sss_er_share' => 'sss_er_share',
                'sss_mpfer' => 'sss_mpfer',
                'phic_er_share' => 'phic_er_share',
                'hdmf_er_share' => 'hdmf_er_share'
            ];
            
            $categorizedData = [];
            $grandTotals = [];
            
            foreach ($payrollData as $dept) {
                $deptName = $dept['department'];
                $costCenter = $dept['cost_center'] ?? 'NOT FOUND';
                $deptTotals = [];
                
                foreach ($dept['employees'] as $employee) {
                    foreach ($columnMapping as $column => $refKey) {
                        $amount = floatval($employee[$column] ?? 0);
                        if ($amount == 0) continue;
                        
                        if (isset($refKeyToCategory[$refKey])) {
                            $cat = $refKeyToCategory[$refKey];
                            $key = $cat['category_name'] . '|' . $cat['sub_2'];
                            
                            if (!isset($deptTotals[$key])) {
                                $deptTotals[$key] = [
                                    'category_name' => $cat['category_name'],
                                    'sub_2' => $cat['sub_2'],
                                    'gl_account' => $cat['gl_account'],
                                    'amount' => 0
                                ];
                            }
                            $deptTotals[$key]['amount'] += $amount;
                            
                            // Grand totals
                            if (!isset($grandTotals[$key])) {
                                $grandTotals[$key] = [
                                    'category_name' => $cat['category_name'],
                                    'sub_2' => $cat['sub_2'],
                                    'gl_account' => $cat['gl_account'],
                                    'amount' => 0
                                ];
                            }
                            $grandTotals[$key]['amount'] += $amount;
                        }
                    }
                }
                
                if (!empty($deptTotals)) {
                    $categorizedData[] = [
                        'department' => $deptName,
                        'cost_center' => $costCenter,
                        'manning' => $dept['manning'],
                        'items' => array_values($deptTotals)
                    ];
                }
            }
            
            return [
                'status' => 'success',
                'header' => $header,
                'by_department' => $categorizedData,
                'grand_totals' => array_values($grandTotals)
            ];
            
        } catch (Exception $e) {
            return [
                'status' => 'error',
                'message' => $e->getMessage()
            ];
        }
    }
}