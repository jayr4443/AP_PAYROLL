<?php
require_once 'core/Database.php';

class EmployeeCode extends Database
{
    public function getAll($start, $length, $search = '', $statusFilter = 'all')
    {
        try {
            $conn = $this->connect();

            $baseFrom = "FROM vw_employee_codes";

            $statusWhere = '';
            $statusParams = [];
            if ($statusFilter === 'active') {
                $statusWhere = ' WHERE ec_status = :status_filter';
                $statusParams[':status_filter'] = 1;
            } elseif ($statusFilter === 'inactive') {
                $statusWhere = ' WHERE ec_status = :status_filter';
                $statusParams[':status_filter'] = 0;
            }

            $totalQuery = "SELECT COUNT(*) {$baseFrom}{$statusWhere}";
            $totalStmt = $conn->prepare($totalQuery);
            foreach ($statusParams as $key => $value) {
                $totalStmt->bindValue($key, $value, PDO::PARAM_INT);
            }
            $totalStmt->execute();
            $total = $totalStmt->fetchColumn();

            $baseQuery = $baseFrom;
            $whereParts = [];
            $params = [];

            if (isset($statusParams[':status_filter'])) {
                $whereParts[] = 'ec_status = :status_filter';
                $params[':status_filter'] = $statusParams[':status_filter'];
            }
            if (!empty($search)) {
                $whereParts[] = "(empid LIKE :search
                                 OR firstname LIKE :search
                                 OR middlename LIKE :search
                                 OR lastname LIKE :search
                                 OR vendor_code LIKE :search
                                 OR customer_code LIKE :search)";
                $params[':search'] = "%{$search}%";
            }
            if (!empty($whereParts)) {
                $baseQuery .= ' WHERE ' . implode(' AND ', $whereParts);
            }

            $filteredQuery = "SELECT COUNT(*) " . $baseQuery;
            $stmt = $conn->prepare($filteredQuery);
            foreach ($params as $key => $value) {
                if ($key === ':status_filter') {
                    $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
                } else {
                    $stmt->bindValue($key, $value);
                }
            }
            $stmt->execute();
            $filtered = $stmt->fetchColumn();

            $dataQuery = "SELECT ec_id, employee_id, vendor_code, customer_code, ec_status,
                                 empid, firstname, middlename, lastname
                          {$baseQuery}
                          ORDER BY ec_id DESC
                          LIMIT :start, :length";

            $stmt = $conn->prepare($dataQuery);
            foreach ($params as $key => $value) {
                if ($key === ':status_filter') {
                    $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
                } else {
                    $stmt->bindValue($key, $value);
                }
            }
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);
            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'totalRecords' => (int)$total,
                'filteredRecords' => (int)$filtered,
                'data' => $data
            ];

        } catch (PDOException $e) {
            error_log('[EmployeeCode::getAll] ' . $e->getMessage());
            return false;
        }
    }

    public function insert(array $data)
    {
        try {
            $conn = $this->connect();
            $sql = "INSERT INTO tbl_employee_codes
                    (employee_id, vendor_code, customer_code, ec_status)
                    VALUES (?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['employee_id'],
                $data['vendor_code'],
                $data['customer_code'],
                $data['ec_status']
            ]);

        } catch (PDOException $e) {
            error_log('[EmployeeCode::insert] ' . $e->getMessage());
            return false;
        }
    }

    public function bulkInsert(array $rows)
    {
        try {
            $conn = $this->connect();
            $insertSql = "INSERT INTO tbl_employee_codes
                          (employee_id, vendor_code, customer_code, ec_status)
                          VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($insertSql);

            $saved = 0;
            $failed = [];

            $conn->beginTransaction();

            foreach ($rows as $idx => $row) {
                $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
                $employeeId = (int)($row['employee_id'] ?? 0);
                $vendorCode = (string)($row['vendor_code'] ?? '');
                $customerCode = (string)($row['customer_code'] ?? '');
                $status = isset($row['ec_status']) ? (int)$row['ec_status'] : 1;

                if ($employeeId <= 0) {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'empid' => $row['empid'] ?? '',
                        'vendor_code' => $vendorCode,
                        'customer_code' => $customerCode,
                        'message' => 'Invalid employee.'
                    ];
                    continue;
                }

                if (trim($vendorCode) === '' && trim($customerCode) === '') {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'empid' => $row['empid'] ?? '',
                        'vendor_code' => $vendorCode,
                        'customer_code' => $customerCode,
                        'message' => 'At least one code (vendor or customer) is required.'
                    ];
                    continue;
                }

                if (!$this->employeeExists($employeeId, $conn)) {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'empid' => $row['empid'] ?? '',
                        'vendor_code' => $vendorCode,
                        'customer_code' => $customerCode,
                        'message' => 'Employee not found in database.'
                    ];
                    continue;
                }

                try {
                    $stmt->execute([$employeeId, $vendorCode, $customerCode, $status]);
                    $saved++;
                } catch (PDOException $e) {
                    $errMsg = 'Failed to save row.';
                    if ((string)$e->getCode() === '23000') {
                        $errMsg = 'Duplicate entry detected.';
                    }

                    $failed[] = [
                        'rowNo' => $rowNo,
                        'empid' => $row['empid'] ?? '',
                        'vendor_code' => $vendorCode,
                        'customer_code' => $customerCode,
                        'message' => $errMsg
                    ];
                }
            }

            if ($saved > 0) {
                $conn->commit();
            } else {
                $conn->rollBack();
            }

            return [
                'saved' => $saved,
                'failed' => $failed
            ];
        } catch (PDOException $e) {
            if (isset($conn) && $conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('[EmployeeCode::bulkInsert] ' . $e->getMessage());
            return false;
        }
    }

    public function update(array $data)
    {
        try {
            $conn = $this->connect();

            $sql = "UPDATE tbl_employee_codes
                    SET vendor_code = ?,
                        customer_code = ?,
                        ec_status = ?
                    WHERE ec_id = ?";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['vendor_code'],
                $data['customer_code'],
                $data['ec_status'],
                $data['ec_id']
            ]);

        } catch (PDOException $e) {
            error_log('[EmployeeCode::update] ' . $e->getMessage());
            return false;
        }
    }

    public function isDuplicate($employeeId, $excludeId = null)
    {
        try {
            $conn = $this->connect();

            $sql = "SELECT ec_id FROM tbl_employee_codes WHERE employee_id = :employee_id";
            if ($excludeId !== null) {
                $sql .= " AND ec_id != :exclude_id";
            }

            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':employee_id', (int)$employeeId, PDO::PARAM_INT);

            if ($excludeId !== null) {
                $stmt->bindValue(':exclude_id', (int)$excludeId, PDO::PARAM_INT);
            }

            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log('[EmployeeCode::isDuplicate] ' . $e->getMessage());
            return false;
        }
    }

    public function lookupEmployee($empid)
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT id, empid, firstname, middlename, lastname
                    FROM db_appraisal.tbl_employeelist
                    WHERE empid = :empid
                    LIMIT 1";
            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':empid', $empid);
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[EmployeeCode::lookupEmployee] ' . $e->getMessage());
            return false;
        }
    }

    public function lookupEmployees(array $empids)
    {
        try {
            if (empty($empids)) return [];

            $conn = $this->connect();
            $placeholders = implode(',', array_fill(0, count($empids), '?'));
            $sql = "SELECT id, empid, firstname, middlename, lastname
                    FROM db_appraisal.tbl_employeelist
                    WHERE empid IN ({$placeholders})";
            $stmt = $conn->prepare($sql);
            $stmt->execute(array_values($empids));
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[EmployeeCode::lookupEmployees] ' . $e->getMessage());
            return false;
        }
    }

    public function employeeExists($employeeId, $conn = null): bool
    {
        try {
            $db = $conn ?: $this->connect();
            $stmt = $db->prepare("SELECT id FROM db_appraisal.tbl_employeelist WHERE id = :id LIMIT 1");
            $stmt->bindValue(':id', (int)$employeeId, PDO::PARAM_INT);
            $stmt->execute();
            return (bool)$stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log('[EmployeeCode::employeeExists] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Other active employee-code rows using the same vendor or customer code.
     *
     * @return list<array<string,mixed>>
     */
    public function findSharedCodeConflicts(string $vendorCode, string $customerCode, ?int $excludeEcId): array
    {
        $vendorCode   = trim($vendorCode);
        $customerCode = trim($customerCode);
        if ($vendorCode === '' && $customerCode === '') {
            return [];
        }
        try {
            $conn  = $this->connect();
            $parts = [];
            $params = [];
            if ($vendorCode !== '') {
                $parts[] = '(TRIM(ec.vendor_code) <> \'\' AND UPPER(TRIM(ec.vendor_code)) = UPPER(?))';
                $params[] = $vendorCode;
            }
            if ($customerCode !== '') {
                $parts[] = '(TRIM(ec.customer_code) <> \'\' AND UPPER(TRIM(ec.customer_code)) = UPPER(?))';
                $params[] = $customerCode;
            }
            if (empty($parts)) {
                return [];
            }
            $sql = 'SELECT ec.ec_id, ec.vendor_code, ec.customer_code, e.empid, e.firstname, e.middlename, e.lastname
                    FROM tbl_employee_codes ec
                    INNER JOIN db_appraisal.tbl_employeelist e ON e.id = ec.employee_id
                    WHERE ec.ec_status = 1 AND (' . implode(' OR ', $parts) . ')';
            if ($excludeEcId !== null) {
                $sql .= ' AND ec.ec_id <> ?';
                $params[] = (int)$excludeEcId;
            }
            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $out  = [];
            foreach ($rows as $r) {
                $name = trim(
                    ($r['firstname'] ?? '')
                    . ' ' . ($r['middlename'] ?? '')
                    . ' ' . ($r['lastname'] ?? '')
                );
                $field = '';
                if ($vendorCode !== '' && strcasecmp(trim((string)($r['vendor_code'] ?? '')), $vendorCode) === 0) {
                    $field = 'vendor_code';
                } elseif ($customerCode !== '' && strcasecmp(trim((string)($r['customer_code'] ?? '')), $customerCode) === 0) {
                    $field = 'customer_code';
                }
                $out[] = [
                    'ec_id'           => (int)$r['ec_id'],
                    'empid'           => (string)($r['empid'] ?? ''),
                    'employee_label'  => trim(($r['empid'] ?? '') . ' — ' . $name),
                    'vendor_code'     => (string)($r['vendor_code'] ?? ''),
                    'customer_code'   => (string)($r['customer_code'] ?? ''),
                    'matched_field'   => $field,
                ];
            }
            return $out;
        } catch (PDOException $e) {
            error_log('[EmployeeCode::findSharedCodeConflicts] ' . $e->getMessage());
            return [];
        }
    }
}
?>
