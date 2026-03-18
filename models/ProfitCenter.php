<?php
require_once 'core/Database.php';

class ProfitCenter extends Database
{
    public function getAll($start, $length, $search = '', $statusFilter = 'all')
    {
        try {
            $conn = $this->connect();

            $statusWhere = '';
            $statusParams = [];
            if ($statusFilter === 'active') {
                $statusWhere = ' WHERE center_status = :status_filter';
                $statusParams[':status_filter'] = 1;
            } elseif ($statusFilter === 'inactive') {
                $statusWhere = ' WHERE center_status = :status_filter';
                $statusParams[':status_filter'] = 0;
            }

            /* TOTAL RECORDS (after status filter only) */
            $totalQuery = "SELECT COUNT(*) FROM tbl_profit_center{$statusWhere}";
            $totalStmt = $conn->prepare($totalQuery);
            foreach ($statusParams as $key => $value) {
                $totalStmt->bindValue($key, $value, PDO::PARAM_INT);
            }
            $totalStmt->execute();
            $total = $totalStmt->fetchColumn();

            /* BASE QUERY */
            $baseQuery = "FROM tbl_profit_center";
            $whereParts = [];
            $params = [];

            if (isset($statusParams[':status_filter'])) {
                $whereParts[] = 'center_status = :status_filter';
                $params[':status_filter'] = $statusParams[':status_filter'];
            }
            if (!empty($search)) {
                $whereParts[] = "(center_code LIKE :search OR center_description LIKE :search)";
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
            $dataQuery = "SELECT center_id, center_code, center_description, center_status 
                          {$baseQuery}
                          ORDER BY center_description ASC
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
            error_log('[ProfitCenter::getAll] ' . $e->getMessage());
            return false;
        }
    }

    public function insert(array $data)
    {
        try {
            $conn = $this->connect();

            $sql = "INSERT INTO tbl_profit_center 
                    (center_code, center_description, center_status) 
                    VALUES (?, ?, ?)";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['center_code'],
                $data['center_description'],
                $data['center_status']
            ]);

        } catch (PDOException $e) {
            error_log('[ProfitCenter::insert] ' . $e->getMessage());
            return false;
        }
    }

    public function bulkInsert(array $rows)
    {
        try {
            $conn = $this->connect();
            $insertSql = "INSERT INTO tbl_profit_center
                          (center_code, center_description, center_status)
                          VALUES (?, ?, ?)";
            $stmt = $conn->prepare($insertSql);

            $saved = 0;
            $failed = [];

            $conn->beginTransaction();

            foreach ($rows as $idx => $row) {
                $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
                $code = (string)($row['center_code'] ?? '');
                $description = (string)($row['center_description'] ?? '');
                $status = isset($row['center_status']) ? (int)$row['center_status'] : 1;

                if (trim($code) === '' || trim($description) === '') {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'center_code' => $code,
                        'center_description' => $description,
                        'message' => 'Profit center code and description are required.'
                    ];
                    continue;
                }

                try {
                    $stmt->execute([$code, $description, $status]);
                    $saved++;
                } catch (PDOException $e) {
                    $errMsg = 'Failed to save row.';
                    if ((string)$e->getCode() === '23000') {
                        $errMsg = 'Duplicate entry detected.';
                    }

                    $failed[] = [
                        'rowNo' => $rowNo,
                        'center_code' => $code,
                        'center_description' => $description,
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
            error_log('[ProfitCenter::bulkInsert] ' . $e->getMessage());
            return false;
        }
    }

    public function update(array $data)
    {
        try {
            $conn = $this->connect();

            $sql = "UPDATE tbl_profit_center
                    SET center_code = ?, 
                        center_description = ?, 
                        center_status = ?
                    WHERE center_id = ?";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['center_code'],
                $data['center_description'],
                $data['center_status'],
                $data['center_id']
            ]);

        } catch (PDOException $e) {
            error_log('[ProfitCenter::update] ' . $e->getMessage());
            return false;
        }
    }

    public function isDuplicate($centerCode, $centerDescription, $excludeId = null)
    {
        try {
            $conn = $this->connect();

            // Exact match only: same characters for code and description.
            $exactCode = (string)$centerCode;
            $exactDescription = (string)$centerDescription;

            $sql = "SELECT center_id
                    FROM tbl_profit_center
                    WHERE BINARY center_code = :code_exact
                      AND BINARY center_description = :desc_exact";

            if ($excludeId !== null) {
                $sql .= " AND center_id != :exclude_id";
            }

            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':code_exact', $exactCode);
            $stmt->bindValue(':desc_exact', $exactDescription);

            if ($excludeId !== null) {
                $stmt->bindValue(':exclude_id', (int)$excludeId, PDO::PARAM_INT);
            }

            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log('[ProfitCenter::isDuplicate] ' . $e->getMessage());
            return false;
        }
    }
}
?>