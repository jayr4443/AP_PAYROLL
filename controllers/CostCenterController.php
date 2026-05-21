<?php
require_once 'core/Response.php';
require_once 'models/CostCenter.php';
require_once 'models/AuditLogs.php';
require_once 'models/Notification.php';

class CostCenterController
{
    private $costCenter;
    private $auditLogs;
    private Notification $notif;

    public function __construct()
    {
        $this->costCenter = new CostCenter();
        $this->auditLogs  = new AuditLogs();
        $this->notif      = new Notification();
    }

    private function actorEmpId(): int { return (int)($_SESSION['user']['employee_id'] ?? 0); }

    /* ════════════════════════════════════════════════════════════
       COST CENTER
    ════════════════════════════════════════════════════════════ */

    public function getAll($post)
    {
        $draw         = $post['draw']   ?? 1;
        $start        = $post['start']  ?? 0;
        $length       = $post['length'] ?? 10;
        $search       = trim($post['search']['value'] ?? '');
        $statusFilter = $this->normalizeListStatus($post['status_filter'] ?? 'all');

        $result = $this->costCenter->getAll($start, $length, $search, $statusFilter);

        if (!$result) {
            Response::error('Failed to fetch cost centers.');
        }

        Response::json([
            'draw'            => (int)$draw,
            'recordsTotal'    => $result['totalRecords'],
            'recordsFiltered' => $result['filteredRecords'],
            'data'            => $result['data'],
        ]);
    }

    public function insert_costcenter($post)
    {
        $data = $this->buildCostCenterData($post);

        if (!$data['cost_center'] || !$data['company_code_id']) {
            Response::error('Cost center code and company code are required.');
        }
        if (!$data['department_id'] && !$data['store_id']) {
            Response::error('Please select a department or store.');
        }

        if ($this->costCenter->isDuplicate($data['cost_center'], $data['company_code_id'])) {
            Response::error('This cost center code already exists under the selected company.');
        }

        $id = $this->costCenter->insert($data);
        if (!$id) {
            Response::error('Failed to add cost center.');
        }

        $this->auditLogs->insert(
            'Add', 'tbl_cost_center', $id,
            "Added cost center {$data['cost_center']}"
        );

        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_added', 'Cost Center Added',
            "You added cost center {$data['cost_center']}.");

        Response::success('Cost center added successfully.');
    }

    public function update_costcenter($post)
    {
        $data = $this->buildCostCenterData($post);
        $data['cc_id'] = (int)($post['id'] ?? 0);

        if (!$data['cc_id']) {
            Response::error('Invalid cost center ID.');
        }
        if (!$data['cost_center'] || !$data['company_code_id']) {
            Response::error('Cost center code and company code are required.');
        }
        if (!$data['department_id'] && !$data['store_id']) {
            Response::error('Please select a department or store.');
        }

        if ($this->costCenter->isDuplicate($data['cost_center'], $data['company_code_id'], $data['cc_id'])) {
            Response::error('This cost center code already exists under the selected company.');
        }

        $ok = $this->costCenter->update($data);
        if (!$ok) {
            Response::error('Failed to update cost center.');
        }

        $this->auditLogs->insert(
            'Update', 'tbl_cost_center', $data['cc_id'],
            "Updated cost center {$data['cost_center']}"
        );

        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_updated', 'Cost Center Updated',
            "You updated cost center {$data['cost_center']}.");

        Response::success('Cost center updated successfully.');
    }

    /* ════════════════════════════════════════════════════════════
       STORE
    ════════════════════════════════════════════════════════════ */

    public function getStores($post)
    {
        $draw         = $post['draw']   ?? 1;
        $start        = $post['start']  ?? 0;
        $length       = $post['length'] ?? 10;
        $search       = trim($post['search']['value'] ?? '');
        $statusFilter = $this->normalizeListStatus($post['status_filter'] ?? 'all');

        $result = $this->costCenter->getStores($start, $length, $search, $statusFilter);

        if (!$result) {
            Response::error('Failed to fetch stores.');
        }

        Response::json([
            'draw'            => (int)$draw,
            'recordsTotal'    => $result['totalRecords'],
            'recordsFiltered' => $result['filteredRecords'],
            'data'            => $result['data'],
        ]);
    }

    public function getDepartmentOptions($post)
    {
        $data = $this->costCenter->getDepartmentOptions();
        if ($data === false) {
            Response::error('Failed to fetch departments.');
        }
        Response::json(['status' => 'success', 'data' => $data]);
    }

    public function getStoreOptions($post)
    {
        $data = $this->costCenter->getStoreOptions();
        if ($data === false) {
            Response::error('Failed to fetch stores.');
        }
        Response::json(['status' => 'success', 'data' => $data]);
    }

    public function getCompanyCodeOptions($post)
    {
        $data = $this->costCenter->getCompanyCodeOptions();
        if ($data === false) {
            Response::error('Failed to fetch company codes.');
        }
        Response::json(['status' => 'success', 'data' => $data]);
    }

    public function insert_store($post)
    {
        $storeId = (int)($post['id'] ?? 0);
        $names   = trim($post['store_name'] ?? '');

        if (!$names) {
            Response::error('Store name is required.');
        }

        if ($storeId) {
            // Single update
            $status = $this->normalizeStatus($post['store_status'] ?? 'ACTIVE');

            if ($this->costCenter->isStoreDuplicate($names, $storeId)) {
                Response::error('Store name already exists.');
            }

            $ok = $this->costCenter->updateStore([
                'store_id'     => $storeId,
                'store_name'   => $names,
                'store_status' => $status,
            ]);

            if (!$ok) Response::error('Failed to update store.');

            $this->auditLogs->insert('Update', 'tbl_store', $storeId, "Updated store {$names}");
            $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
                'record_updated', 'Store Updated',
                "You updated store \"{$names}\".");
            Response::success('Store updated successfully.');
        } else {
            // Multi insert — one name per line
            $nameList = array_values(array_filter(
                array_map('trim', explode("\n", $names)),
                fn($n) => $n !== ''
            ));

            if (!$nameList) {
                Response::error('Please enter at least one store name.');
            }

            $result = $this->costCenter->insertMultipleStores($nameList);
            if ($result === false) {
                Response::error('Failed to save stores.');
            }

            if ($result['saved'] > 0) {
                $this->auditLogs->insert(
                    'Add', 'tbl_store', null,
                    "Added {$result['saved']} store(s)"
                );
                $ns = (int)$result['saved'];
                $this->notif->notifyPrivilegedActor(
                    $this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
                    'record_added', 'Store Added',
                    'You added ' . $ns . ' store' . ($ns === 1 ? '' : 's') . '.'
                );
            }

            Response::json([
                'status'  => 'success',
                'message' => "{$result['saved']} store(s) saved successfully.",
                'data'    => $result,
            ]);
        }
    }

    /* ════════════════════════════════════════════════════════════
       EXCEL UPLOAD
    ════════════════════════════════════════════════════════════ */

    public function uploadExcel($post)
    {
        while (ob_get_level()) ob_end_clean();

        try {
            if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
                Response::json(['status' => 'error', 'message' => 'No file uploaded or upload error.']);
                return;
            }

            $ext = strtolower(pathinfo($_FILES['excel_file']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx', 'xls'])) {
                Response::json(['status' => 'error', 'message' => 'Invalid file type. Please upload .xlsx or .xls.']);
                return;
            }

            require_once __DIR__ . '/../core/SpreadsheetEnvironment.php';
            require_once 'vendor/autoload.php';

            $tmp = $_FILES['excel_file']['tmp_name'];
            if (!ap_payroll_can_read_spreadsheet($tmp, $ext)) {
                Response::json(['status' => 'error', 'message' => ap_payroll_spreadsheet_read_error_message($ext)]);
                return;
            }

            if ($ext === 'xlsx' && !ap_payroll_zip_ready_for_spreadsheet($tmp, $ext)) {
                $xlsx = \Shuchkin\SimpleXLSX::parseFile($tmp);
                if (!$xlsx) {
                    Response::json(['status' => 'error', 'message' => 'Parse failed: ' . \Shuchkin\SimpleXLSX::parseError()]);
                    return;
                }
                $rows = $xlsx->rows(0);
            } else {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmp);
                $rows        = $spreadsheet->getActiveSheet()->toArray();
            }
            $header = array_shift($rows);

            $expected = ['COST CENTER', 'DEPARTMENT/STORE', 'COMPANY CODE'];
            foreach ($expected as $i => $col) {
                if (strtoupper(trim($header[$i] ?? '')) !== $col) {
                    Response::json([
                        'status'  => 'error',
                        'message' => 'Invalid template. Expected headers: COST CENTER, DEPARTMENT/STORE, COMPANY CODE',
                    ]);
                    return;
                }
            }

            $validCompanyCodes = $this->costCenter->getAllCompanyCodes();
            $validDepartments  = $this->costCenter->getAllDepartmentsLookup();
            $validStores       = $this->costCenter->getAllStoresLookup();

            $parsedData = [];

            foreach ($rows as $i => $row) {
                $rowNum     = $i + 2;
                $costCenter = strtoupper(trim($row[0] ?? ''));
                $deptStore  = trim($row[1] ?? '');
                $companyCode = strtoupper(trim($row[2] ?? ''));

                if ($costCenter === '' && $deptStore === '' && $companyCode === '') continue;

                $errors        = [];
                $companyCodeId = null;
                $departmentId  = null;
                $storeId       = null;
                $type          = null;

                if (empty($costCenter)) {
                    $errors[] = 'COST CENTER is required';
                } elseif (strlen($costCenter) > 50) {
                    $errors[] = 'COST CENTER max 50 characters';
                }

                if (empty($deptStore)) {
                    $errors[] = 'DEPARTMENT/STORE is required';
                } else {
                    $key = strtoupper($deptStore);
                    if (isset($validDepartments[$key])) {
                        $departmentId = $validDepartments[$key];
                        $type         = 1;
                    } elseif (isset($validStores[$key])) {
                        $storeId = $validStores[$key];
                        $type    = 0;
                    } else {
                        $errors[] = "'{$deptStore}' not found in departments or stores";
                    }
                }

                if (empty($companyCode)) {
                    $errors[] = 'COMPANY CODE is required';
                } elseif (!isset($validCompanyCodes[$companyCode])) {
                    $errors[] = "Company code '{$companyCode}' not found";
                } else {
                    $companyCodeId = $validCompanyCodes[$companyCode];
                }

                $parsedData[] = [
                    'row'            => $rowNum,
                    'cost_center'    => $costCenter,
                    'dept_store'     => $deptStore,
                    'company_code'   => $companyCode,
                    'department_id'  => $departmentId,
                    'store_id'       => $storeId,
                    'type'           => $type,
                    'company_code_id'=> $companyCodeId,
                    'errors'         => $errors,
                    'valid'          => empty($errors),
                ];
            }

            // Intra-file duplicate check
            $seen = [];
            foreach ($parsedData as &$item) {
                if (!$item['valid']) continue;
                $key = $item['cost_center'] . '|' . $item['company_code_id'];
                if (in_array($key, $seen)) {
                    $item['errors'][] = 'Duplicate in file';
                    $item['valid']    = false;
                } else {
                    $seen[] = $key;
                }
            }
            unset($item);

            // DB duplicate check
            $validItems  = array_values(array_filter($parsedData, fn($r) => $r['valid']));
            $dupIndices  = $this->costCenter->checkDuplicates($validItems);
            $validKeys   = array_keys(array_filter($parsedData, fn($r) => $r['valid']));
            foreach ($dupIndices as $idx) {
                $parsedData[$validKeys[$idx]]['errors'][] = 'Already exists in database';
                $parsedData[$validKeys[$idx]]['valid']    = false;
            }

            $validCount = count(array_filter($parsedData, fn($r) => $r['valid']));
            $errorCount = count(array_filter($parsedData, fn($r) => !$r['valid']));

            Response::json([
                'status'  => 'success',
                'data'    => $parsedData,
                'summary' => [
                    'total'  => count($parsedData),
                    'valid'  => $validCount,
                    'errors' => $errorCount,
                ],
            ]);
        } catch (Exception $e) {
            Response::json(['status' => 'error', 'message' => 'Error parsing file: ' . $e->getMessage()]);
        }
    }

    public function bulkInsert($post)
    {
        while (ob_get_level()) ob_end_clean();

        try {
            $data  = json_decode(file_get_contents('php://input'), true);
            $items = $data['items'] ?? [];

            if (empty($items)) {
                Response::json(['status' => 'error', 'message' => 'No data provided.']);
                return;
            }

            $result = $this->costCenter->bulkInsert($items);

            if ($result['success']) {
                $this->auditLogs->insert(
                    'Add', 'tbl_cost_center', null,
                    "Added {$result['inserted']} cost center record(s)"
                );
                $n = (int)$result['inserted'];
                if ($n > 0) {
                    $this->notif->notifyPrivilegedActor(
                        $this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
                        'record_added', 'Cost Center Added',
                        'You added ' . $n . ' cost center record' . ($n === 1 ? '' : 's') . '.'
                    );
                }
                Response::json([
                    'status'  => 'success',
                    'message' => "Successfully imported {$result['inserted']} cost center record(s).",
                ]);
            } else {
                Response::json([
                    'status'  => 'error',
                    'message' => 'Import failed: ' . ($result['errors'][0] ?? 'Unknown error'),
                    'errors'  => $result['errors'],
                ]);
            }
        } catch (Exception $e) {
            Response::json(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function downloadTemplate()
    {
        while (ob_get_level()) ob_end_clean();

        require_once 'vendor/autoload.php';

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet()->setTitle('Cost Centers');

        $sheet->setCellValue('A1', 'COST CENTER');
        $sheet->setCellValue('B1', 'DEPARTMENT/STORE');
        $sheet->setCellValue('C1', 'COMPANY CODE');

        $headerStyle = [
            'font'    => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'    => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]],
        ];
        $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(35);
        $sheet->getColumnDimension('C')->setWidth(18);
        $sheet->setCellValue('A2', 'CC001');
        $sheet->setCellValue('B2', 'IT Department');
        $sheet->setCellValue('C2', '1000');

        // Instructions sheet
        $info = $spreadsheet->createSheet()->setTitle('Instructions');
        $info->setCellValue('A1', 'COST CENTER UPLOAD INSTRUCTIONS');
        $info->setCellValue('A3', '1. Fill data in the "Cost Centers" sheet');
        $info->setCellValue('A4', '2. COST CENTER — code, max 50 chars (required)');
        $info->setCellValue('A5', '3. DEPARTMENT/STORE — must match an existing department or store name (required)');
        $info->setCellValue('A6', '4. COMPANY CODE — must match an active company code (required)');
        $info->setCellValue('A7', '5. Do not modify the header row or delete sample row before uploading');
        $info->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $info->getColumnDimension('A')->setWidth(65);

        // Company codes reference
        $refSheet = $spreadsheet->createSheet()->setTitle('Company Codes');
        $refSheet->setCellValue('A1', 'AVAILABLE COMPANY CODES');
        $refSheet->setCellValue('A2', 'Company Code');
        $refSheet->setCellValue('B2', 'Company Name');
        $refSheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $refSheet->getStyle('A2:B2')->getFont()->setBold(true);
        $codes = $this->costCenter->getAllCompanyCodes();
        $r = 3;
        foreach ($this->costCenter->getAllCompanyCodes() as $code => $id) {
            $refSheet->setCellValue("A{$r}", $code);
            $r++;
        }
        $refSheet->getColumnDimension('A')->setWidth(18);
        $refSheet->getColumnDimension('B')->setWidth(40);

        $spreadsheet->setActiveSheetIndex(0);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="costcenter_template.xlsx"');
        header('Cache-Control: max-age=0');

        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    /* ════════════════════════════════════════════════════════════
       HELPERS
    ════════════════════════════════════════════════════════════ */

    private function buildCostCenterData(array $post): array
    {
        $deptStoreVal = $post['dept_store'] ?? '';
        $departmentId = null;
        $storeId      = null;
        $type         = 1;

        if (str_starts_with($deptStoreVal, 'dept_')) {
            $departmentId = (int)substr($deptStoreVal, 5);
            $type         = 1;
        } elseif (str_starts_with($deptStoreVal, 'store_')) {
            $storeId = (int)substr($deptStoreVal, 6);
            $type    = 0;
        }

        return [
            'cost_center'     => strtoupper(trim($post['cost_center'] ?? '')),
            'department_id'   => $departmentId,
            'store_id'        => $storeId,
            'type'            => $type,
            'company_code_id' => (int)($post['company_code_id'] ?? 0),
            'cc_status'       => $this->normalizeStatus($post['center_status'] ?? '1'),
        ];
    }

    private function normalizeListStatus($value): string
    {
        $raw = strtolower(trim((string)$value));
        if (in_array($raw, ['1', 'active'],   true)) return 'active';
        if (in_array($raw, ['0', 'inactive'], true)) return 'inactive';
        return 'all';
    }

    /** Accepts 0/1, ACTIVE/INACTIVE, active/inactive (forms send "0"/"1"). */
    private function normalizeStatus($value): int
    {
        $raw = strtolower(trim((string)$value));
        if (in_array($raw, ['0', 'inactive'], true)) {
            return 0;
        }
        if (in_array($raw, ['1', 'active'], true)) {
            return 1;
        }
        return 1;
    }
}
?>
