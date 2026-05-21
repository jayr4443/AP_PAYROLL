<?php
require_once 'core/Database.php';

class CostCenter extends Database
{
    /* ════════════════════════════════════════════════════════════
       COST CENTER
    ════════════════════════════════════════════════════════════ */

    public function getAll($start, $length, $search = '', $statusFilter = 'all')
    {
        try {
            $conn = $this->connect();

            $whereParts = [];
            $params     = [];

            if ($statusFilter === 'active') {
                $whereParts[]             = 'cc_status = :status_filter';
                $params[':status_filter'] = 1;
            } elseif ($statusFilter === 'inactive') {
                $whereParts[]             = 'cc_status = :status_filter';
                $params[':status_filter'] = 0;
            }

            if (!empty($search)) {
                $whereParts[]    = "(cost_center LIKE :search
                                     OR department LIKE :search
                                     OR store_name LIKE :search
                                     OR company_code LIKE :search
                                     OR company_name LIKE :search)";
                $params[':search'] = "%{$search}%";
            }

            $baseQuery = "FROM vw_cost_center";
            if (!empty($whereParts)) {
                $baseQuery .= ' WHERE ' . implode(' AND ', $whereParts);
            }

            $totalStmt = $conn->query("SELECT COUNT(*) FROM vw_cost_center");
            $total     = $totalStmt->fetchColumn();

            $stmt = $conn->prepare("SELECT COUNT(*) {$baseQuery}");
            foreach ($params as $key => $val) {
                $key === ':status_filter'
                    ? $stmt->bindValue($key, (int)$val, PDO::PARAM_INT)
                    : $stmt->bindValue($key, $val);
            }
            $stmt->execute();
            $filtered = $stmt->fetchColumn();

            $dataQuery = "SELECT cc_id, cost_center, type, type_label,
                                 cc_status, cc_status_label,
                                 company_code_id, company_code, company_name,
                                 department_id, central_dept_id, department,
                                 store_id, store_name
                          {$baseQuery}
                          ORDER BY cost_center ASC
                          LIMIT :start, :length";

            $stmt = $conn->prepare($dataQuery);
            foreach ($params as $key => $val) {
                $key === ':status_filter'
                    ? $stmt->bindValue($key, (int)$val, PDO::PARAM_INT)
                    : $stmt->bindValue($key, $val);
            }
            $stmt->bindValue(':start',  (int)$start,  PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);
            $stmt->execute();

            return [
                'totalRecords'    => (int)$total,
                'filteredRecords' => (int)$filtered,
                'data'            => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ];
        } catch (PDOException $e) {
            error_log('[CostCenter::getAll] ' . $e->getMessage());
            return false;
        }
    }

    public function insert(array $data)
    {
        try {
            $conn = $this->connect();
            $sql  = "INSERT INTO tbl_cost_center
                        (cost_center, department_id, store_id, type, company_code_id, cc_status)
                     VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $ok   = $stmt->execute([
                $data['cost_center'],
                $data['department_id'] ?: null,
                $data['store_id']      ?: null,
                $data['type'],
                $data['company_code_id'],
                $data['cc_status'],
            ]);
            return $ok ? (int)$conn->lastInsertId() : false;
        } catch (PDOException $e) {
            error_log('[CostCenter::insert] ' . $e->getMessage());
            return false;
        }
    }

    public function update(array $data)
    {
        try {
            $conn = $this->connect();
            $sql  = "UPDATE tbl_cost_center
                     SET cost_center     = ?,
                         department_id   = ?,
                         store_id        = ?,
                         type            = ?,
                         company_code_id = ?,
                         cc_status       = ?
                     WHERE cc_id = ?";
            $stmt = $conn->prepare($sql);
            return $stmt->execute([
                $data['cost_center'],
                $data['department_id'] ?: null,
                $data['store_id']      ?: null,
                $data['type'],
                $data['company_code_id'],
                $data['cc_status'],
                $data['cc_id'],
            ]);
        } catch (PDOException $e) {
            error_log('[CostCenter::update] ' . $e->getMessage());
            return false;
        }
    }

    public function isDuplicate($costCenter, $companyCodeId, $excludeId = null)
    {
        try {
            $conn = $this->connect();
            $norm = strtoupper(str_replace(['.', ' ', '-', '_'], '', trim((string)$costCenter)));
            if ($norm === '') {
                return false;
            }
            $sql = "SELECT cc_id FROM tbl_cost_center
                     WHERE REPLACE(REPLACE(REPLACE(REPLACE(UPPER(TRIM(cost_center)), '.', ''), ' ', ''), '-', ''), '_', '') = :cc_norm
                       AND company_code_id    = :cmp";
            if ($excludeId !== null) {
                $sql .= " AND cc_id != :exclude_id";
            }
            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':cc_norm', $norm);
            $stmt->bindValue(':cmp', (int)$companyCodeId, PDO::PARAM_INT);
            if ($excludeId !== null) {
                $stmt->bindValue(':exclude_id', (int)$excludeId, PDO::PARAM_INT);
            }
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[CostCenter::isDuplicate] ' . $e->getMessage());
            return false;
        }
    }

    public function bulkInsert(array $rows)
    {
        try {
            $conn     = $this->connect();
            $sql      = "INSERT INTO tbl_cost_center
                            (cost_center, department_id, store_id, type, company_code_id, cc_status)
                         VALUES (?, ?, ?, ?, ?, 1)";
            $stmt     = $conn->prepare($sql);
            $inserted = 0;
            $errors   = [];

            $conn->beginTransaction();
            foreach ($rows as $row) {
                try {
                    $cc = strtoupper(trim((string)($row['cost_center'] ?? '')));
                    $cid = (int)($row['company_code_id'] ?? 0);
                    if ($cc !== '' && $cid > 0 && $this->isDuplicate($cc, $cid)) {
                        $errors[] = "Row {$cc}: duplicate cost center for this company.";
                        continue;
                    }
                    $stmt->execute([
                        $cc,
                        $row['department_id']   ?: null,
                        $row['store_id']        ?: null,
                        $row['type'],
                        $cid,
                    ]);
                    $inserted++;
                } catch (PDOException $e) {
                    $errors[] = "Row {$row['cost_center']}: " . $e->getMessage();
                }
            }

            $inserted > 0 ? $conn->commit() : $conn->rollBack();

            return ['success' => $inserted > 0, 'inserted' => $inserted, 'errors' => $errors];
        } catch (PDOException $e) {
            if (isset($conn) && $conn->inTransaction()) $conn->rollBack();
            error_log('[CostCenter::bulkInsert] ' . $e->getMessage());
            return ['success' => false, 'inserted' => 0, 'errors' => [$e->getMessage()]];
        }
    }

    public function checkDuplicates(array $items)
    {
        try {
            $conn             = $this->connect();
            $duplicateIndices = [];
            $stmt = $conn->prepare(
                "SELECT cc_id FROM tbl_cost_center
                 WHERE REPLACE(REPLACE(REPLACE(REPLACE(UPPER(TRIM(cost_center)), '.', ''), ' ', ''), '-', ''), '_', '') = :cc_norm
                   AND company_code_id = :cmp"
            );
            foreach ($items as $idx => $item) {
                $cc = strtoupper(str_replace(['.', ' ', '-', '_'], '', trim((string)($item['cost_center'] ?? ''))));
                if ($cc === '') {
                    continue;
                }
                $stmt->bindValue(':cc_norm', $cc);
                $stmt->bindValue(':cmp', (int)$item['company_code_id'], PDO::PARAM_INT);
                $stmt->execute();
                if ($stmt->fetch()) {
                    $duplicateIndices[] = $idx;
                }
            }
            return $duplicateIndices;
        } catch (PDOException $e) {
            error_log('[CostCenter::checkDuplicates] ' . $e->getMessage());
            return [];
        }
    }

    /* ════════════════════════════════════════════════════════════
       STORE
    ════════════════════════════════════════════════════════════ */

    public function getStores($start, $length, $search = '', $statusFilter = 'all')
    {
        try {
            $conn       = $this->connect();
            $whereParts = [];
            $params     = [];

            if ($statusFilter === 'active') {
                $whereParts[]             = 'store_status = :status_filter';
                $params[':status_filter'] = 1;
            } elseif ($statusFilter === 'inactive') {
                $whereParts[]             = 'store_status = :status_filter';
                $params[':status_filter'] = 0;
            }

            if (!empty($search)) {
                $whereParts[]      = 'store_name LIKE :search';
                $params[':search'] = "%{$search}%";
            }

            $baseQuery = "FROM tbl_store";
            if (!empty($whereParts)) {
                $baseQuery .= ' WHERE ' . implode(' AND ', $whereParts);
            }

            $total    = $conn->query("SELECT COUNT(*) FROM tbl_store")->fetchColumn();

            $stmt = $conn->prepare("SELECT COUNT(*) {$baseQuery}");
            foreach ($params as $key => $val) {
                $key === ':status_filter'
                    ? $stmt->bindValue($key, (int)$val, PDO::PARAM_INT)
                    : $stmt->bindValue($key, $val);
            }
            $stmt->execute();
            $filtered = $stmt->fetchColumn();

            $dataQuery = "SELECT store_id, store_name, store_status
                          {$baseQuery}
                          ORDER BY store_name ASC
                          LIMIT :start, :length";
            $stmt = $conn->prepare($dataQuery);
            foreach ($params as $key => $val) {
                $key === ':status_filter'
                    ? $stmt->bindValue($key, (int)$val, PDO::PARAM_INT)
                    : $stmt->bindValue($key, $val);
            }
            $stmt->bindValue(':start',  (int)$start,  PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);
            $stmt->execute();

            return [
                'totalRecords'    => (int)$total,
                'filteredRecords' => (int)$filtered,
                'data'            => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ];
        } catch (PDOException $e) {
            error_log('[CostCenter::getStores] ' . $e->getMessage());
            return false;
        }
    }

    public function insertStore(array $data)
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare("INSERT INTO tbl_store (store_name, store_status) VALUES (?, ?)");
            return $stmt->execute([$data['store_name'], $data['store_status']]);
        } catch (PDOException $e) {
            error_log('[CostCenter::insertStore] ' . $e->getMessage());
            return false;
        }
    }

    public function insertMultipleStores(array $names)
    {
        try {
            $conn  = $this->connect();
            $stmt  = $conn->prepare("INSERT INTO tbl_store (store_name, store_status) VALUES (?, 1)");
            $saved = 0;
            $failed = [];

            $conn->beginTransaction();
            foreach ($names as $name) {
                try {
                    $stmt->execute([$name]);
                    $saved++;
                } catch (PDOException $e) {
                    $failed[] = $name . ': ' . ((string)$e->getCode() === '23000' ? 'Duplicate' : 'Failed');
                }
            }
            $saved > 0 ? $conn->commit() : $conn->rollBack();

            return ['saved' => $saved, 'failed' => $failed];
        } catch (PDOException $e) {
            if (isset($conn) && $conn->inTransaction()) $conn->rollBack();
            error_log('[CostCenter::insertMultipleStores] ' . $e->getMessage());
            return false;
        }
    }

    public function updateStore(array $data)
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare(
                "UPDATE tbl_store SET store_name = ?, store_status = ? WHERE store_id = ?"
            );
            return $stmt->execute([$data['store_name'], $data['store_status'], $data['store_id']]);
        } catch (PDOException $e) {
            error_log('[CostCenter::updateStore] ' . $e->getMessage());
            return false;
        }
    }

    public function isStoreDuplicate($name, $excludeId = null)
    {
        try {
            $conn       = $this->connect();
            $normalized = strtoupper(str_replace(['.', ' '], '', $name));
            $sql        = "SELECT store_id FROM tbl_store
                           WHERE REPLACE(REPLACE(UPPER(store_name), '.', ''), ' ', '') = :name_norm";
            if ($excludeId !== null) {
                $sql .= " AND store_id != :exclude_id";
            }
            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':name_norm', $normalized);
            if ($excludeId !== null) {
                $stmt->bindValue(':exclude_id', (int)$excludeId, PDO::PARAM_INT);
            }
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[CostCenter::isStoreDuplicate] ' . $e->getMessage());
            return false;
        }
    }

    /* ════════════════════════════════════════════════════════════
       LOOKUP MAPS  (for Excel upload validation)
    ════════════════════════════════════════════════════════════ */

    public function getAllCompanyCodes()
    {
        try {
            $conn   = $this->connect();
            $stmt   = $conn->query(
                "SELECT code_id, company_code FROM tbl_company_code WHERE code_status = 1"
            );
            $result = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $result[strtoupper($row['company_code'])] = $row['code_id'];
            }
            return $result;
        } catch (PDOException $e) {
            error_log('[CostCenter::getAllCompanyCodes] ' . $e->getMessage());
            return [];
        }
    }

    public function getAllDepartmentsLookup()
    {
        try {
            $conn   = $this->connect();
            $stmt   = $conn->query(
                "SELECT d.department_id, cd.department
                 FROM tbl_department d
                 JOIN db_appraisal.tbl_department cd ON d.central_dept_id = cd.id"
            );
            $result = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $result[strtoupper($row['department'])] = $row['department_id'];
            }
            return $result;
        } catch (PDOException $e) {
            error_log('[CostCenter::getAllDepartmentsLookup] ' . $e->getMessage());
            return [];
        }
    }

    public function getAllStoresLookup()
    {
        try {
            $conn   = $this->connect();
            $stmt   = $conn->query(
                "SELECT store_id, store_name FROM tbl_store WHERE store_status = 1"
            );
            $result = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $result[strtoupper($row['store_name'])] = $row['store_id'];
            }
            return $result;
        } catch (PDOException $e) {
            error_log('[CostCenter::getAllStoresLookup] ' . $e->getMessage());
            return [];
        }
    }

    public function getDepartmentOptions()
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->query(
                "SELECT d.department_id AS id, cd.department
                 FROM tbl_department d
                 JOIN db_appraisal.tbl_department cd ON d.central_dept_id = cd.id
                 ORDER BY cd.department ASC"
            );
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[CostCenter::getDepartmentOptions] ' . $e->getMessage());
            return false;
        }
    }

    public function getStoreOptions()
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->query(
                "SELECT store_id AS id, store_name AS store
                 FROM tbl_store
                 WHERE store_status = 1
                 ORDER BY store_name ASC"
            );
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[CostCenter::getStoreOptions] ' . $e->getMessage());
            return false;
        }
    }

    public function getCompanyCodeOptions()
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->query(
                "SELECT code_id AS id, company_code, company_name
                 FROM tbl_company_code
                 WHERE code_status = 1
                 ORDER BY company_code ASC"
            );
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[CostCenter::getCompanyCodeOptions] ' . $e->getMessage());
            return false;
        }
    }
}
?>
