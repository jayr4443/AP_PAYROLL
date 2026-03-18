<?php
require_once 'core/Database.php';

class Store extends Database
{
    public function getAll($start, $length, $search = '', $statusFilter = 'all')
    {
        try {
            $conn = $this->connect();

            $statusWhere = '';
            $statusParams = [];
            if ($statusFilter === 'active') {
                $statusWhere = ' WHERE store_status = :status_filter';
                $statusParams[':status_filter'] = 1;
            } elseif ($statusFilter === 'inactive') {
                $statusWhere = ' WHERE store_status = :status_filter';
                $statusParams[':status_filter'] = 0;
            }

            /* TOTAL RECORDS (after status filter only) */
            $totalQuery = "SELECT COUNT(*) FROM tbl_store{$statusWhere}";
            $totalStmt = $conn->prepare($totalQuery);
            foreach ($statusParams as $key => $value) {
                $totalStmt->bindValue($key, $value, PDO::PARAM_INT);
            }
            $totalStmt->execute();
            $total = $totalStmt->fetchColumn();

            /* BASE QUERY */
            $baseQuery = "FROM tbl_store";
            $whereParts = [];
            $params = [];

            if (isset($statusParams[':status_filter'])) {
                $whereParts[] = 'store_status = :status_filter';
                $params[':status_filter'] = $statusParams[':status_filter'];
            }
            if (!empty($search)) {
                $whereParts[] = "(store_name LIKE :search)";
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
            $dataQuery = "SELECT store_id, store_name, store_status {$baseQuery} ORDER BY store_name ASC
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
            error_log('[Store::getAll]' . $e->getMessage());
            return false;
        }
    }

    public function insert(array $data)
    {
        try {
            $conn = $this->connect();

            $query = "INSERT INTO tbl_store (store_name, store_status) VALUES (?, ?)";

            $stmt = $conn->prepare($query);

            return $stmt->execute([
                $data['store_name'],
                $data['store_status']
            ]);
        } catch (PDOException $e) {
            error_log('[Store::insert]' . $e->getMessage());
            return false;
        }
    }

    public function bulkInsert(array $rows)
    {
        try {
            $conn = $this->connect();
            $insertSql = "INSERT INTO tbl_store (store_name, store_status) VALUES (?, ?)";

            $stmt = $conn->prepare($insertSql);

            $saved = 0;
            $failed = [];

            $conn->beginTransaction();

            foreach ($rows as $idx => $row) {
                $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
                $name = strtoupper(trim((string)($row['store_name'] ?? '')));
                $status = isset($row['store_status']) ? (int)$row['store_status'] : 1;

                if ($name === '') {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'store_name' => $name,
                        'message' => 'Store name is required.'
                    ];
                    continue;
                }

                try {
                    $stmt->execute([$name, $status]);
                    $saved++;
                } catch (PDOException $e) {
                    $errMsg = 'Failed to save row.';
                    if ((string)$e->getCode() === '23000') {
                        $errMsg = 'Duplicate entry detected.';
                    }

                    $failed[] = [
                        'rowNo' => $rowNo,
                        'store_name' => $name,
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
            error_log('[Store::bulkInsert] ' . $e->getMessage());
            return false;
        }
    }

    public function update(array $data)
    {
        try {
            $conn = $this->connect();

            $sql = "UPDATE tbl_store
                    SET store_name = ?, 
                        store_status = ?
                    WHERE store_id = ?";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['store_name'],
                $data['store_status'],
                $data['store_id']
            ]);

        } catch (PDOException $e) {
            error_log('[Store::update] ' . $e->getMessage());
            return false;
        }
    }

    public function isDuplicate($storeName, $excludeId = null)
    {
        try {
            $conn = $this->connect();

            // Normalize input: ignore periods and spaces, compare uppercase
            $normalizedName = strtoupper(str_replace(['.', ' '], '', $storeName));

            $sql = "SELECT store_id
                    FROM tbl_store
                    WHERE REPLACE(REPLACE(UPPER(store_name), '.', ''), ' ', '') = :name_norm";

            if ($excludeId !== null) {
                $sql .= " AND store_id != :exclude_id";
            }

            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':name_norm', $normalizedName);

            if ($excludeId !== null) {
                $stmt->bindValue(':exclude_id', (int)$excludeId, PDO::PARAM_INT);
            }

            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log('[Store::isDuplicate] ' . $e->getMessage());
            return false;
        }
    }           
}
?>