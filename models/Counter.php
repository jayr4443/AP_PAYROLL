<?php
require_once 'core/Database.php';

class Counter extends Database
{
    public function getAll($start, $length, $search = '', $statusFilter = 'all')
    {
        try {
            $conn = $this->connect();

            $baseFrom = "FROM vw_counter c";

            $statusWhere = '';
            $statusParams = [];
            if ($statusFilter === 'active') {
                $statusWhere = ' WHERE c.counter_status = :status_filter';
                $statusParams[':status_filter'] = 1;
            } elseif ($statusFilter === 'inactive') {
                $statusWhere = ' WHERE c.counter_status = :status_filter';
                $statusParams[':status_filter'] = 0;
            }

            /* TOTAL RECORDS (after status filter only) */
            $totalQuery = "SELECT COUNT(*) {$baseFrom}{$statusWhere}";
            $totalStmt = $conn->prepare($totalQuery);
            foreach ($statusParams as $key => $value) {
                $totalStmt->bindValue($key, $value, PDO::PARAM_INT);
            }
            $totalStmt->execute();
            $total = $totalStmt->fetchColumn();

            /* BASE QUERY */
            $baseQuery = $baseFrom;
            $whereParts = [];
            $params = [];

            if (isset($statusParams[':status_filter'])) {
                $whereParts[] = 'c.counter_status = :status_filter';
                $params[':status_filter'] = $statusParams[':status_filter'];
            }
            if (!empty($search)) {
                $whereParts[] = "(c.counter_code LIKE :search
                                 OR c.counter_name LIKE :search
                                 OR c.company_code LIKE :search
                                 OR c.company_name LIKE :search)";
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
            $dataQuery = "SELECT c.counter_id,
                                 c.counter_code,
                                 c.counter_name,
                                 c.company_code_id,
                                 c.counter_status,
                                 c.company_code,
                                 c.company_name
                          {$baseQuery}
                          ORDER BY c.counter_code ASC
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
            error_log('[Counter::getAll] ' . $e->getMessage());
            return false;
        }
    }

    public function insert(array $data)
    {
        try {
            $conn = $this->connect();
            if (!$this->companyCodeExists((int)$data['company_code_id'])) {
                return 'COMPANY_CODE_NOT_FOUND';
            }

            $sql = "INSERT INTO tbl_counter 
                    (counter_code, counter_name, company_code_id, counter_status) 
                    VALUES (?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['counter_code'],
                $data['counter_name'],
                $data['company_code_id'],
                $data['counter_status']
            ]);

        } catch (PDOException $e) {
            error_log('[Counter::insert] ' . $e->getMessage());
            return false;
        }
    }

    public function bulkInsert(array $rows)
    {
        try {
            $conn = $this->connect();
            $insertSql = "INSERT INTO tbl_counter
                          (counter_code, counter_name, company_code_id, counter_status)
                          VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($insertSql);

            $saved = 0;
            $failed = [];

            $conn->beginTransaction();

            foreach ($rows as $idx => $row) {
                $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
                $code = (string)($row['counter_code'] ?? '');
                $name = (string)($row['counter_name'] ?? '');
                $companyCodeId = (int)($row['company_code_id'] ?? 0);
                $status = isset($row['counter_status']) ? (int)$row['counter_status'] : 1;

                if (trim($code) === '' || trim($name) === '' || $companyCodeId <= 0) {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'counter_code' => $code,
                        'counter_name' => $name,
                        'company_code_id' => $companyCodeId,
                        'message' => 'Counter code, name, and company code are required.'
                    ];
                    continue;
                }

                if (!$this->companyCodeExists($companyCodeId, $conn)) {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'counter_code' => $code,
                        'counter_name' => $name,
                        'company_code_id' => $companyCodeId,
                        'message' => 'Pasted company code does not exist in database.'
                    ];
                    continue;
                }

                if ($this->isDuplicateCounterCode($code, $companyCodeId)) {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'counter_code' => $code,
                        'counter_name' => $name,
                        'company_code_id' => $companyCodeId,
                        'message' => 'Duplicate counter code for this company.'
                    ];
                    continue;
                }

                try {
                    $stmt->execute([$code, $name, $companyCodeId, $status]);
                    $saved++;
                } catch (PDOException $e) {
                    $errMsg = 'Failed to save row.';
                    if ((string)$e->getCode() === '23000') {
                        $errMsg = 'Duplicate entry detected.';
                    }

                    $failed[] = [
                        'rowNo' => $rowNo,
                        'counter_code' => $code,
                        'counter_name' => $name,
                        'company_code_id' => $companyCodeId,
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
            error_log('[Counter::bulkInsert] ' . $e->getMessage());
            return false;
        }
    }

    public function update(array $data)
    {
        try {
            $conn = $this->connect();
            if (!$this->companyCodeExists((int)$data['company_code_id'], $conn)) {
                return 'COMPANY_CODE_NOT_FOUND';
            }

            $sql = "UPDATE tbl_counter
                    SET counter_code = ?, 
                        counter_name = ?, 
                        company_code_id = ?,
                        counter_status = ?
                    WHERE counter_id = ?";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['counter_code'],
                $data['counter_name'],
                $data['company_code_id'],
                $data['counter_status'],
                $data['counter_id']
            ]);

        } catch (PDOException $e) {
            error_log('[Counter::update] ' . $e->getMessage());
            return false;
        }
    }

    public function isDuplicate($counterCode, $counterName, $companyCodeId, $excludeId = null)
    {
        try {
            $conn = $this->connect();

            // Exact match only: same characters for code and description.
            $exactCode = (string)$counterCode;
            $exactDescription = (string)$counterName;

            $sql = "SELECT counter_id
                    FROM tbl_counter
                    WHERE BINARY counter_code = :code_exact
                      AND BINARY counter_name = :desc_exact
                      AND company_code_id = :company_code_id";

            if ($excludeId !== null) {
                $sql .= " AND counter_id != :exclude_id";
            }

            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':code_exact', $exactCode);
            $stmt->bindValue(':desc_exact', $exactDescription);
            $stmt->bindValue(':company_code_id', (int)$companyCodeId, PDO::PARAM_INT);

            if ($excludeId !== null) {
                $stmt->bindValue(':exclude_id', (int)$excludeId, PDO::PARAM_INT);
            }

            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log('[Counter::isDuplicate] ' . $e->getMessage());
            return false;
        }
    }

    /** Same counter code not allowed per company (normalized). */
    public function isDuplicateCounterCode(string $counterCode, int $companyCodeId, $excludeId = null)
    {
        try {
            $conn = $this->connect();
            $norm = strtoupper(str_replace(['.', ' ', '-', '_'], '', trim($counterCode)));
            if ($norm === '') {
                return false;
            }
            $sql = "SELECT counter_id
                    FROM tbl_counter
                    WHERE REPLACE(REPLACE(REPLACE(REPLACE(UPPER(TRIM(counter_code)), '.', ''), ' ', ''), '-', ''), '_', '') = :norm
                      AND company_code_id = :cid";
            if ($excludeId !== null) {
                $sql .= " AND counter_id != :exclude_id";
            }
            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':norm', $norm);
            $stmt->bindValue(':cid', (int)$companyCodeId, PDO::PARAM_INT);
            if ($excludeId !== null) {
                $stmt->bindValue(':exclude_id', (int)$excludeId, PDO::PARAM_INT);
            }
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[Counter::isDuplicateCounterCode] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Counter names for fuzzy match within the same company.
     *
     * @return list<array{counter_id:int,counter_name:string}>
     */
    public function listCounterNamesForCompany(int $companyCodeId): array
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare(
                'SELECT counter_id, counter_name FROM tbl_counter WHERE company_code_id = :cid'
            );
            $stmt->bindValue(':cid', (int)$companyCodeId, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (PDOException $e) {
            error_log('[Counter::listCounterNamesForCompany] ' . $e->getMessage());
            return [];
        }
    }

    public function getCompanyCodes()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT code_id, company_code, company_name
                    FROM vw_company_codes
                    WHERE code_status = 1
                    ORDER BY company_code ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[Counter::getCompanyCodes] ' . $e->getMessage());
            return false;
        }
    }

    public function companyCodeExists($companyCodeId, $conn = null): bool
    {
        try {
            $db = $conn ?: $this->connect();
            $stmt = $db->prepare("SELECT code_id FROM tbl_company_code WHERE code_id = :id LIMIT 1");
            $stmt->bindValue(':id', (int)$companyCodeId, PDO::PARAM_INT);
            $stmt->execute();
            return (bool)$stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log('[Counter::companyCodeExists] ' . $e->getMessage());
            return false;
        }
    }
}