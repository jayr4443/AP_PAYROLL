<?php
require_once 'core/Database.php';

class GLAccounts extends Database
{
    public function getAll($start, $length, $search = '', $statusFilter = 'all')
    {
        try {
            $conn = $this->connect();

            $statusWhere = '';
            $statusParams = [];
            if ($statusFilter === 'active') {
                $statusWhere = ' WHERE account_status = :status_filter';
                $statusParams[':status_filter'] = 1;
            } elseif ($statusFilter === 'inactive') {
                $statusWhere = ' WHERE account_status = :status_filter';
                $statusParams[':status_filter'] = 0;
            }

            /* TOTAL RECORDS (after status filter only) */
            $totalQuery = "SELECT COUNT(*) FROM tbl_gl_accounts{$statusWhere}";
            $totalStmt = $conn->prepare($totalQuery);
            foreach ($statusParams as $key => $value) {
                $totalStmt->bindValue($key, $value, PDO::PARAM_INT);
            }
            $totalStmt->execute();
            $total = $totalStmt->fetchColumn();

            /* BASE QUERY */
            $baseQuery = "FROM tbl_gl_accounts";
            $whereParts = [];
            $params = [];

            if (isset($statusParams[':status_filter'])) {
                $whereParts[] = 'account_status = :status_filter';
                $params[':status_filter'] = $statusParams[':status_filter'];
            }
            if (!empty($search)) {
                $whereParts[] = "(account_number LIKE :search OR account_name LIKE :search OR assignment LIKE :search OR reference_key LIKE :search OR account_type LIKE :search OR spgl_indicator LIKE :search)";
                $params[':search'] = "%{$search}%";
            }
            if (!empty($whereParts)) {
                $baseQuery .= ' WHERE ' . implode(' AND ', $whereParts);
            }

            /* FILTERED COUNT */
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

            /* DATA QUERY */
            $dataQuery = "SELECT account_id, account_number, account_name, assignment, reference_key, account_type, spgl_indicator, account_status {$baseQuery} 
            ORDER BY account_id ASC 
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
            error_log('[GLAccounts::getAll] ' . $e->getMessage());
            return false;
        }
    }

    public function insert(array $data)
    {
        try {
            $conn = $this->connect();

            $sql = "INSERT INTO tbl_gl_accounts 
                    (account_number, account_name, assignment, reference_key, account_type, spgl_indicator, account_status) 
                      VALUES (?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $conn->prepare($sql);
            
            return $stmt->execute([
                $data['account_number'], 
                $data['account_name'], 
                $data['assignment'], 
                $data['reference_key'] !== '' ? $data['reference_key'] : null, 
                $data['account_type'],
                $data['spgl_indicator'] !== '' ? $data['spgl_indicator'] : null,
                $data['account_status']
            ]);
        } catch (PDOException $e) {
            error_log('[GLAccounts::insert] ' . $e->getMessage());
            return false;
        }
    }

    public function bulkInsert(array $rows)
    {
        try {
            $conn = $this->connect();
            $insertSql = "INSERT INTO tbl_gl_accounts 
                    (account_number, account_name, assignment, reference_key, account_type, spgl_indicator, account_status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($insertSql);

            $saved = 0;
            $failed = [];

            $conn->beginTransaction();

            foreach ($rows as $idx => $row) {
                $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
                $number = strtoupper(trim($row['account_number'] ?? ''));
                $name = trim((string)($row['account_name'] ?? ''));
                $assignment = trim((string)($row['assignment'] ?? ''));
                $referenceKey = trim((string)($row['reference_key'] ?? ''));
                $accountType = strtoupper(trim((string)($row['account_type'] ?? 'S')));
                $spglIndicator = strtoupper(trim((string)($row['spgl_indicator'] ?? '')));
                $status = isset($row['account_status']) ? (int)$row['account_status'] : 1;

                if ($number === '' || $name === '' || $assignment === '' || $accountType === '') {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'account_number' => $number,
                        'account_name' => $name,
                        'assignment' => $assignment,
                        'reference_key' => $referenceKey,
                        'account_type' => $accountType,
                        'spgl_indicator' => $spglIndicator,
                        'message' => 'Account number, name, assignment, and account type are required.'
                    ];
                    continue;
                }

                if ($this->isDuplicate($name)) {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'account_number' => $number,
                        'account_name' => $name,
                        'assignment' => $assignment,
                        'reference_key' => $referenceKey,
                        'account_type' => $accountType,
                        'spgl_indicator' => $spglIndicator,
                        'message' => 'Duplicate account name.'
                    ];
                    continue;
                }

                try {
                    $stmt->execute([
                        $number,
                        $name,
                        $assignment,
                        $referenceKey !== '' ? $referenceKey : null,
                        $accountType,
                        $spglIndicator !== '' ? $spglIndicator : null,
                        $status
                    ]);
                    $saved++;
                } catch (PDOException $e) {
                    $errMsg = 'Failed to save row.';
                    if ((string)$e->getCode() === '23000') {
                        $errMsg = 'Duplicate account name.';
                    }

                    $failed[] = [
                        'rowNo' => $rowNo,
                        'account_number' => $number,
                        'account_name' => $name,
                        'assignment' => $assignment,
                        'reference_key' => $referenceKey,
                        'account_type' => $accountType,
                        'spgl_indicator' => $spglIndicator,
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
            error_log('[GLAccounts::bulkInsert] ' . $e->getMessage());
            return false;
        }
    }

    public function update(array $data)
    {
        try {
            $conn = $this->connect();

            $sql = "UPDATE tbl_gl_accounts SET 
                    account_number = ?, 
                    account_name = ?, 
                    assignment = ?, 
                    reference_key = ?, 
                    account_type = ?, 
                    spgl_indicator = ?, 
                    account_status = ? 
                    WHERE account_id = ?";
            
            $stmt = $conn->prepare($sql);
            
            return $stmt->execute([
                $data['account_number'], 
                $data['account_name'], 
                $data['assignment'], 
                $data['reference_key'] !== '' ? $data['reference_key'] : null, 
                $data['account_type'],
                $data['spgl_indicator'] !== '' ? $data['spgl_indicator'] : null,
                $data['account_status'],
                $data['account_id']
            ]);
        } catch (PDOException $e) {
            error_log('[GLAccounts::update] ' . $e->getMessage());
            return false;
        }
    }

    public function isDuplicate($accountName, $excludeId = null)
    {
        try {
            $conn = $this->connect();

            $normalizedName = strtoupper(trim($accountName));

            $sql = "SELECT account_id FROM tbl_gl_accounts 
                    WHERE UPPER(TRIM(account_name)) = :name_norm";
                    
            if ($excludeId !== null) {
                $sql .= " AND account_id != :exclude_id";
            }
            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':name_norm', $normalizedName);

            if ($excludeId !== null) {
                $stmt->bindValue(':exclude_id', (int)$excludeId, PDO::PARAM_INT);
            }
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log('[GLAccounts::isDuplicate] ' . $e->getMessage());
            return false;
        }
    }
}
?>
