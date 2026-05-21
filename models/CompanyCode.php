<?php
require_once 'core/Database.php';

class CompanyCode extends Database
{
    public function getAll($start, $length, $search = '', $statusFilter = 'all')
    {
        try {
            $conn = $this->connect();

            $statusWhere = '';
            $statusParams = [];
            if ($statusFilter === 'active') {
                $statusWhere = ' WHERE code_status = :status_filter';
                $statusParams[':status_filter'] = 1;
            } elseif ($statusFilter === 'inactive') {
                $statusWhere = ' WHERE code_status = :status_filter';
                $statusParams[':status_filter'] = 0;
            }

            /* TOTAL RECORDS (after status filter only) */
            $totalQuery = "SELECT COUNT(*) FROM tbl_company_code{$statusWhere}";
            $totalStmt = $conn->prepare($totalQuery);
            foreach ($statusParams as $key => $value) {
                $totalStmt->bindValue($key, $value, PDO::PARAM_INT);
            }
            $totalStmt->execute();
            $total = $totalStmt->fetchColumn();

            /* BASE QUERY */
            $baseQuery = "FROM tbl_company_code";
            $whereParts = [];
            $params = [];

            if (isset($statusParams[':status_filter'])) {
                $whereParts[] = 'code_status = :status_filter';
                $params[':status_filter'] = $statusParams[':status_filter'];
            }
            if (!empty($search)) {
                $whereParts[] = "(company_code LIKE :search OR company_name LIKE :search)";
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
            $dataQuery = "SELECT code_id, company_code, company_name, code_status 
                          {$baseQuery}
                          ORDER BY company_code ASC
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
            error_log('[CompanyCode::getAll] ' . $e->getMessage());
            return false;
        }
    }

    public function insert(array $data)
    {
        try {
            $conn = $this->connect();

            $sql = "INSERT INTO tbl_company_code 
                    (company_code, company_name, code_status) 
                    VALUES (?, ?, ?)";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['company_code'],
                $data['company_name'],
                $data['code_status']
            ]);

        } catch (PDOException $e) {
            error_log('[CompanyCode::insert] ' . $e->getMessage());
            return false;
        }
    }

    public function bulkInsert(array $rows)
    {
        try {
            $conn = $this->connect();
            $insertSql = "INSERT INTO tbl_company_code
                          (company_code, company_name, code_status)
                          VALUES (?, ?, ?)";
            $stmt = $conn->prepare($insertSql);

            $saved = 0;
            $failed = [];

            $conn->beginTransaction();

            foreach ($rows as $idx => $row) {
                $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
                $code = strtoupper(trim((string)($row['company_code'] ?? '')));
                $name = trim((string)($row['company_name'] ?? ''));
                $status = isset($row['code_status']) ? (int)$row['code_status'] : 1;

                if ($code === '' || $name === '') {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'company_code' => $code,
                        'company_name' => $name,
                        'message' => 'Company code and name are required.'
                    ];
                    continue;
                }

                try {
                    $stmt->execute([$code, $name, $status]);
                    $saved++;
                } catch (PDOException $e) {
                    $errMsg = 'Failed to save row.';
                    if ((string)$e->getCode() === '23000') {
                        $errMsg = 'Duplicate entry detected.';
                    }

                    $failed[] = [
                        'rowNo' => $rowNo,
                        'company_code' => $code,
                        'company_name' => $name,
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
            error_log('[CompanyCode::bulkInsert] ' . $e->getMessage());
            return false;
        }
    }

    public function update(array $data)
    {
        try {
            $conn = $this->connect();

            $sql = "UPDATE tbl_company_code
                    SET company_code = ?, 
                        company_name = ?, 
                        code_status = ?
                    WHERE code_id = ?";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['company_code'],
                $data['company_name'],
                $data['code_status'],
                $data['code_id']
            ]);

        } catch (PDOException $e) {
            error_log('[CompanyCode::update] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Returns active-usage counts across dependent tables.
     * Call before deactivating a company code to warn the user.
     *
     * @return array|false  ['counters' => int, 'cost_centers' => int] or false on DB error
     */
    public function getActiveUsage(int $codeId)
    {
        try {
            $conn = $this->connect();

            $stmtC = $conn->prepare("SELECT COUNT(*) FROM tbl_counter WHERE company_code_id = :id AND counter_status = 1");
            $stmtC->execute([':id' => $codeId]);
            $counterCount = (int)$stmtC->fetchColumn();

            $stmtCC = $conn->prepare("SELECT COUNT(*) FROM tbl_cost_center WHERE company_code_id = :id AND cc_status = 1");
            $stmtCC->execute([':id' => $codeId]);
            $costCenterCount = (int)$stmtCC->fetchColumn();

            return [
                'counters'     => $counterCount,
                'cost_centers' => $costCenterCount,
            ];
        } catch (PDOException $e) {
            error_log('[CompanyCode::getActiveUsage] ' . $e->getMessage());
            return false;
        }
    }

    public function isDuplicate($companyCode, $companyName, $excludeId = null)
    {
        try {
            $conn = $this->connect();

            // Normalize input: ignore periods and spaces, compare uppercase
            $normalizedCode = strtoupper(str_replace(['.', ' '], '', $companyCode));

            $sql = "SELECT code_id
                    FROM tbl_company_code
                    WHERE (
                        REPLACE(REPLACE(UPPER(company_code), '.', ''), ' ', '') = :code_norm
                    )";

            if ($excludeId !== null) {
                $sql .= " AND code_id != :exclude_id";
            }

            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':code_norm', $normalizedCode);

            if ($excludeId !== null) {
                $stmt->bindValue(':exclude_id', (int)$excludeId, PDO::PARAM_INT);
            }

            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log('[CompanyCode::isDuplicate] ' . $e->getMessage());
            return false;
        }
    }

    /** Rows for fuzzy company-name checks (small table; load in PHP). */
    public function getAllForSimilarity(): array
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->query(
                'SELECT code_id, company_code, company_name FROM tbl_company_code'
            );
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (PDOException $e) {
            error_log('[CompanyCode::getAllForSimilarity] ' . $e->getMessage());
            return [];
        }
    }
}
?>