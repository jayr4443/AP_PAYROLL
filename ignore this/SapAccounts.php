<?php
require_once 'core/Database.php';

class SapAccount extends Database
{
    public function syncNewEmployees()
    {
        try {
            $conn = $this->connect();
            
            $sql = "INSERT INTO tbl_sap_accounts (employee_id)
                    SELECT empid
                    FROM db_appraisal.v_emplist e
                    WHERE e.stat = 0
                      AND NOT EXISTS (
                          SELECT 1 FROM tbl_sap_accounts s
                          WHERE s.employee_id = e.empid
                      )";
            
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            
            return [
                'success' => true,
                'synced' => $stmt->rowCount()
            ];
        } catch (PDOException $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function getAll($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            // Total count
            $total = $conn->query("SELECT COUNT(*) FROM vw_emplist")->fetchColumn();

            // Build query
            $query = "SELECT * FROM vw_emplist";
            $countQuery = "SELECT COUNT(*) FROM vw_emplist";
            $params = [];

            if (!empty($search)) {
                $whereClause = " WHERE employee_id LIKE :search 
                                OR full_name LIKE :search 
                                OR customer_code LIKE :search 
                                OR vendor_code LIKE :search";
                $query .= $whereClause;
                $countQuery .= $whereClause;
                $params[':search'] = "%$search%";
            }

            // Get filtered count
            $stmt = $conn->prepare($countQuery);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
            $stmt->execute();
            $filtered = $stmt->fetchColumn();

            // Get paginated data
            $query .= " ORDER BY full_name ASC LIMIT :start, :length";
            $stmt = $conn->prepare($query);
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);

            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }

            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                "totalRecords"    => $total,
                "filteredRecords" => $filtered,
                "data"            => $data
            ];
        } catch (PDOException $e) {
            return [
                "totalRecords"    => 0,
                "filteredRecords" => 0,
                "data"            => []
            ];
        }
    }

    public function update($data)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_sap_accounts SET customer_code = ?, vendor_code = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            
            return $stmt->execute([
                $data['customer_code'] ?: null,
                $data['vendor_code'] ?: null,
                $data['id']
            ]);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function getMissing($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            $baseWhere = "WHERE (customer_code IS NULL OR vendor_code IS NULL)";

            // Total missing
            $total = $conn->query("SELECT COUNT(*) FROM vw_emplist $baseWhere")->fetchColumn();

            $query = "SELECT * FROM vw_emplist $baseWhere";
            $params = [];

            if (!empty($search)) {
                $query .= " AND (employee_id LIKE :search 
                        OR full_name LIKE :search 
                        OR customer_code LIKE :search 
                        OR vendor_code LIKE :search)";
                $params[':search'] = "%$search%";
            }

            // Filtered count
            $countQuery = str_replace("SELECT *", "SELECT COUNT(*)", $query);
            $stmt = $conn->prepare($countQuery);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
            $stmt->execute();
            $filtered = $stmt->fetchColumn();

            // Get data
            $query .= " ORDER BY full_name ASC LIMIT :start, :length";
            $stmt = $conn->prepare($query);
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                "totalRecords"    => $total,
                "filteredRecords" => $filtered,
                "data"            => $data
            ];
        } catch (PDOException $e) {
            return ["totalRecords" => 0, "filteredRecords" => 0, "data" => []];
        }
    }

    public function getMissingCount()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT 
                        SUM(CASE WHEN customer_code IS NULL THEN 1 ELSE 0 END) AS missing_customer,
                        SUM(CASE WHEN vendor_code IS NULL THEN 1 ELSE 0 END) AS missing_vendor
                    FROM vw_emplist";
            $result = $conn->query($sql)->fetch(PDO::FETCH_ASSOC);
            
            return [
                'missing_customer' => (int)($result['missing_customer'] ?? 0),
                'missing_vendor' => (int)($result['missing_vendor'] ?? 0)
            ];
        } catch (PDOException $e) {
            return ['missing_customer' => 0, 'missing_vendor' => 0];
        }
    }

    public function bulkUpdate($items)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_sap_accounts SET customer_code = ?, vendor_code = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            
            $updated = 0;
            foreach ($items as $item) {
                $stmt->execute([
                    $item['customer_code'] ?: null,
                    $item['vendor_code'] ?: null,
                    $item['id']
                ]);
                $updated++;
            }
            
            return ['success' => true, 'updated' => $updated];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getAllMissing()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT * FROM vw_emplist 
                    WHERE customer_code IS NULL OR vendor_code IS NULL 
                    ORDER BY full_name ASC";
            return $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    public function searchEmployees($search)
    {
        try {
            $conn = $this->connect();
            
            $sql = "SELECT * FROM vw_emplist 
                    WHERE employee_id LIKE :search 
                    OR full_name LIKE :search 
                    ORDER BY full_name ASC 
                    LIMIT 20";
            
            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':search', "%$search%", PDO::PARAM_STR);
            $stmt->execute();
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    public function getWithCodes($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            // Only employees WITH codes
            $baseWhere = "WHERE (customer_code IS NOT NULL OR vendor_code IS NOT NULL)";

            $total = $conn->query("SELECT COUNT(*) FROM vw_emplist $baseWhere")->fetchColumn();

            $query = "SELECT * FROM vw_emplist $baseWhere";
            $params = [];

            if (!empty($search)) {
                $query .= " AND (employee_id LIKE :search 
                        OR full_name LIKE :search 
                        OR customer_code LIKE :search 
                        OR vendor_code LIKE :search)";
                $params[':search'] = "%$search%";
            }

            // Filtered count
            $countQuery = str_replace("SELECT *", "SELECT COUNT(*)", $query);
            $stmt = $conn->prepare($countQuery);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
            $stmt->execute();
            $filtered = $stmt->fetchColumn();

            // Get data
            $query .= " ORDER BY full_name ASC LIMIT :start, :length";
            $stmt = $conn->prepare($query);
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                "totalRecords"    => $total,
                "filteredRecords" => $filtered,
                "data"            => $data
            ];
        } catch (PDOException $e) {
            return ["totalRecords" => 0, "filteredRecords" => 0, "data" => []];
        }
    }

    public function validateEmployees($employeeIds)
    {
        try {
            $conn = $this->connect();
            
            if (empty($employeeIds)) {
                return [];
            }
            
            $placeholders = str_repeat('?,', count($employeeIds) - 1) . '?';
            $sql = "SELECT id, employee_id, full_name FROM vw_emplist WHERE employee_id IN ($placeholders)";
            
            $stmt = $conn->prepare($sql);
            $stmt->execute($employeeIds);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $map = [];
            foreach ($results as $row) {
                $map[$row['employee_id']] = [
                    'id' => $row['id'],
                    'full_name' => $row['full_name']
                ];
            }
            
            return $map;
        } catch (PDOException $e) {
            return [];
        }
    }

    public function bulkImport($items)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_sap_accounts SET customer_code = ?, vendor_code = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            
            $updated = 0;
            foreach ($items as $item) {
                $stmt->execute([
                    !empty($item['customer_code']) ? $item['customer_code'] : null,
                    !empty($item['vendor_code']) ? $item['vendor_code'] : null,
                    $item['id']
                ]);
                $updated++;
            }
            
            return ['success' => true, 'updated' => $updated];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
?>