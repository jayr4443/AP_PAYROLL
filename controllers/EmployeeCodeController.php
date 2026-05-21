<?php
require_once 'core/Response.php';
require_once 'models/EmployeeCode.php';
require_once 'models/AuditLogs.php';
require_once 'models/Notification.php';

class EmployeeCodeController
{
    private $employeeCode;
    private $auditLogs;
    private Notification $notif;

    public function __construct()
    {
        $this->employeeCode = new EmployeeCode();
        $this->auditLogs    = new AuditLogs();
        $this->notif        = new Notification();
    }

    private function actorEmpId(): int { return (int)($_SESSION['user']['employee_id'] ?? 0); }

    public function getAll($post)
    {
        $draw   = $post['draw'] ?? 1;
        $start  = $post['start'] ?? 0;
        $length = $post['length'] ?? 10;
        $statusFilter = $this->normalizeListStatus($post['status_filter'] ?? 'all');

        $search = '';
        if (!empty($post['search']['value'])) {
            $search = trim($post['search']['value']);
        }

        $result = $this->employeeCode->getAll($start, $length, $search, $statusFilter);

        if (!$result) {
            Response::error("Failed to fetch employee codes.");
        }

        Response::json([
            'draw' => (int)$draw,
            'recordsTotal' => $result['totalRecords'],
            'recordsFiltered' => $result['filteredRecords'],
            'data' => $result['data']
        ]);
    }

    public function bulkInsert($post)
    {
        $rows = $post['rows'] ?? [];
        if (is_string($rows)) {
            $decoded = json_decode($rows, true);
            $rows = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($rows) || count($rows) === 0) {
            Response::error("No rows to save.");
        }

        if (!$this->wantsConfirmSharedCode($post)) {
            $vendorSeen = [];
            $custSeen   = [];
            foreach ($rows as $idx => $row) {
                $eid = (int)($row['employee_id'] ?? 0);
                $v   = strtoupper(trim((string)($row['vendor_code'] ?? '')));
                $c   = strtoupper(trim((string)($row['customer_code'] ?? '')));
                if ($v !== '') {
                    if (isset($vendorSeen[$v]) && (int)$vendorSeen[$v] !== $eid) {
                        Response::json([
                            'status'  => 'confirm',
                            'message' => 'The same vendor code is used for more than one employee in this batch. Save anyway?',
                            'data'    => ['type' => 'shared_employee_code', 'batch' => true],
                        ]);
                    }
                    $vendorSeen[$v] = $eid;
                }
                if ($c !== '') {
                    if (isset($custSeen[$c]) && (int)$custSeen[$c] !== $eid) {
                        Response::json([
                            'status'  => 'confirm',
                            'message' => 'The same customer code is used for more than one employee in this batch. Save anyway?',
                            'data'    => ['type' => 'shared_employee_code', 'batch' => true],
                        ]);
                    }
                    $custSeen[$c] = $eid;
                }
            }
            foreach ($rows as $row) {
                $eid = (int)($row['employee_id'] ?? 0);
                if ($eid <= 0) {
                    continue;
                }
                $v = trim((string)($row['vendor_code'] ?? ''));
                $c = trim((string)($row['customer_code'] ?? ''));
                $conf = $this->employeeCode->findSharedCodeConflicts($v, $c, null);
                if (!empty($conf)) {
                    Response::json([
                        'status'  => 'confirm',
                        'message' => 'Another employee is already using this vendor or customer code. Save anyway?',
                        'data'    => [
                            'type'       => 'shared_employee_code',
                            'conflicts'  => $conf,
                            'rowNo'      => (int)($row['rowNo'] ?? 0),
                        ],
                    ]);
                }
            }
        }

        $result = $this->employeeCode->bulkInsert($rows);
        if ($result === false) {
            Response::error("Failed to save employee codes.");
        }

        if ($result['saved'] > 0) {
            $this->auditLogs->insert(
                "Add",
                "tbl_employee_codes",
                null,
                "Added {$result['saved']} employee code row(s)"
            );
            $n = (int)$result['saved'];
            $this->notif->notifyPrivilegedActor(
                $this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
                'record_added', 'Employee Code Added',
                'You added ' . $n . ' employee code' . ($n === 1 ? '' : 's') . '.'
            );
        }

        Response::json([
            'status' => 'success',
            'message' => 'Bulk save completed.',
            'data' => $result
        ]);
    }

    public function update($post)
    {
        $vendorCode = trim((string)($post['vendor_code'] ?? ''));
        $customerCode = trim((string)($post['customer_code'] ?? ''));

        $data = [
            'ec_id'          => (int)($post['id'] ?? 0),
            'vendor_code'    => $vendorCode,
            'customer_code'  => $customerCode,
            'ec_status'      => $this->normalizeStatus($post['ec_status'] ?? '')
        ];

        if (!$data['ec_id']) {
            Response::error("Invalid record ID.");
        }

        if ($data['vendor_code'] === '' && $data['customer_code'] === '') {
            Response::error("At least one code (vendor or customer) is required.");
        }

        if (!$this->wantsConfirmSharedCode($post)) {
            $c = $this->employeeCode->findSharedCodeConflicts(
                $data['vendor_code'],
                $data['customer_code'],
                $data['ec_id']
            );
            if (!empty($c)) {
                Response::json([
                    'status'  => 'confirm',
                    'message' => 'Another employee is already using this vendor or customer code. Save anyway?',
                    'data'    => ['type' => 'shared_employee_code', 'conflicts' => $c],
                ]);
            }
        }

        $result = $this->employeeCode->update($data);

        if (!$result) {
            Response::error("Failed to update employee code.");
        }

        $this->auditLogs->insert(
            "Update",
            "tbl_employee_codes",
            $data['ec_id'],
            "Updated employee code record #{$data['ec_id']}"
        );

        $codeParts = [];
        if (!empty($data['vendor_code']))   $codeParts[] = "vendor: {$data['vendor_code']}";
        if (!empty($data['customer_code'])) $codeParts[] = "customer: {$data['customer_code']}";
        $codeDesc = !empty($codeParts) ? ' (' . implode(', ', $codeParts) . ')' : '';
        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_updated', 'Employee Code Updated',
            "You updated employee code record #{$data['ec_id']}{$codeDesc}.");

        Response::success("Employee code updated successfully.");
    }

    public function lookupEmployee($post)
    {
        $empid = trim((string)($post['empid'] ?? ''));
        if ($empid === '') {
            Response::error("Employee ID is required.");
        }

        $employee = $this->employeeCode->lookupEmployee($empid);
        if (!$employee) {
            Response::json([
                'status' => 'not_found',
                'message' => 'Employee not found.'
            ]);
        }

        $fullName = trim(
            $employee['firstname']
            . ' ' . ($employee['middlename'] ? $employee['middlename'] . ' ' : '')
            . $employee['lastname']
        );

        Response::json([
            'status' => 'success',
            'data' => [
                'id' => $employee['id'],
                'empid' => $employee['empid'],
                'full_name' => $fullName
            ]
        ]);
    }

    public function lookupEmployees($post)
    {
        $empids = $post['empids'] ?? [];
        if (is_string($empids)) {
            $decoded = json_decode($empids, true);
            $empids = is_array($decoded) ? $decoded : [];
        }

        if (empty($empids)) {
            Response::json(['status' => 'success', 'data' => []]);
        }

        $results = $this->employeeCode->lookupEmployees($empids);
        if ($results === false) {
            Response::error("Failed to lookup employees.");
        }

        $mapped = [];
        foreach ($results as $emp) {
            $fullName = trim(
                $emp['firstname']
                . ' ' . ($emp['middlename'] ? $emp['middlename'] . ' ' : '')
                . $emp['lastname']
            );
            $mapped[$emp['empid']] = [
                'id' => $emp['id'],
                'empid' => $emp['empid'],
                'full_name' => $fullName
            ];
        }

        Response::json([
            'status' => 'success',
            'data' => $mapped
        ]);
    }

    private function normalizeListStatus($value): string
    {
        $raw = strtolower(trim((string)$value));
        if (in_array($raw, ['1', 'active'], true)) {
            return 'active';
        }
        if (in_array($raw, ['0', 'inactive'], true)) {
            return 'inactive';
        }
        return 'all';
    }

    private function normalizeStatus($value): int
    {
        $raw = strtoupper(trim((string)$value));
        return in_array($raw, ['1', 'ACTIVE'], true) ? 1 : 0;
    }

    private function wantsConfirmSharedCode(array $post): bool
    {
        $v = $post['confirm_shared_emp_code'] ?? '';
        return in_array(strtolower(trim((string)$v)), ['1', 'true', 'yes'], true);
    }
}
?>
