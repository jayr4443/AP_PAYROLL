<?php
require_once 'core/Database.php';

class CostCenter extends Database
{
    public function getAll($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            $total = $conn->query("SELECT COUNT(*) FROM tbl_costcenter")
                ->fetchColumn();

            $query = "SELECT costcenter_id, cost_center, department_id, department, store_location_id, store, company_id, company_code, company_name, costcenter_status FROM vw_costcenter";
            $params = [];

            if (!empty($search)) {
                $query .= " WHERE department LIKE :search OR store LIKE :search OR company_code LIKE :search OR company_name LIKE :search OR costcenter_status LIKE :search";
                $params[':search'] = "%$search%";
            }

            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            $filtered = $stmt->rowCount();

            $query .= " LIMIT :start, :length";
            $stmt = $conn->prepare($query);
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);

            if (!empty($search)) {
                $stmt->bindValue(':search', "%$search%", PDO::PARAM_STR);
            }

            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                "totalRecords"    => $total,
                "filteredRecords" => $filtered,
                "data"            => $data
            ];
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function getAllDepartments()
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare("SELECT id, department FROM vw_department");
            $stmt->execute();
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $depts = [];
            foreach ($results as $row) {
                $depts[strtoupper(trim($row['department']))] = $row['id'];
            }
            return $depts;
        } catch (PDOException $e) {
            return [];
        }
    }

    public function getAllStores()
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare("SELECT id, store FROM tbl_store");
            $stmt->execute();
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $stores = [];
            foreach ($results as $row) {
                $stores[strtoupper(trim($row['store']))] = $row['id'];
            }
            return $stores;
        } catch (PDOException $e) {
            return [];
        }
    }

    public function insert($data)
    {
        try {
            $conn = $this->connect();
            $sql = "INSERT INTO tbl_costcenter (cost_center, department_id, store_location_id, company_code_id, center_status) 
                    VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['cost_center'],
                $data['department_id'] ?: null,
                $data['store_location_id'] ?: null,
                $data['company_code_id'],
                $data['costcenter_status'] ?? 'ACTIVE'
            ]) ? $conn->lastInsertId() : false;
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function update($data)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_costcenter 
                    SET cost_center = ?, department_id = ?, store_location_id = ?, company_code_id = ?, center_status = ?
                    WHERE id = ?";
            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['cost_center'],
                $data['department_id'] ?: null,
                $data['store_location_id'] ?: null,
                $data['company_code_id'],
                $data['costcenter_status'] ?? 'ACTIVE',
                $data['id']
            ]);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function bulkInsert($dataArray)
    {
        try {
            $conn = $this->connect();
            $conn->beginTransaction();

            $sql = "INSERT INTO tbl_costcenter (cost_center, department_id, store_location_id, company_code_id, center_status) VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);

            $insertedCount = 0;
            $errors = [];

            foreach ($dataArray as $index => $data) {
                try {
                    $result = $stmt->execute([
                        $data['cost_center'],
                        $data['department_id'],
                        $data['store_location_id'],
                        $data['company_code_id'],
                        $data['center_status'] ?? 'ACTIVE'
                    ]);
                    if ($result) {
                        $insertedCount++;
                    }
                } catch (PDOException $e) {
                    $errors[] = "Row " . ($index + 1) . ": " . $e->getMessage();
                }
            }

            if (empty($errors)) {
                $conn->commit();
                return ['success' => true, 'inserted' => $insertedCount];
            } else {
                $conn->rollBack();
                return ['success' => false, 'errors' => $errors];
            }
        } catch (PDOException $e) {
            return ['success' => false, 'errors' => [$e->getMessage()]];
        }
    }

    public function checkDuplicates($dataArray)
    {
        try {
            $conn = $this->connect();
            $duplicates = [];

            // Check duplicates based on cost_center + department_id + store_location_id COMBINATION
            $sql = "SELECT id FROM tbl_costcenter 
                    WHERE cost_center = ? 
                    AND (department_id <=> ?) 
                    AND (store_location_id <=> ?)";
            $stmt = $conn->prepare($sql);

            foreach ($dataArray as $index => $data) {
                $stmt->execute([
                    $data['cost_center'],
                    $data['department_id'] ?? null,
                    $data['store_location_id'] ?? null
                ]);
                if ($stmt->fetch()) {
                    $duplicates[] = $index;
                }
            }

            return $duplicates;
        } catch (PDOException $e) {
            return [];
        }
    }

    // Look up company code and return its ID
    public function getCompanyCodeId($companyCode)
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare("SELECT id FROM tbl_companycode WHERE company_code = ? AND code_status = 'ACTIVE'");
            $stmt->execute([$companyCode]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? $result['id'] : null;
        } catch (PDOException $e) {
            return null;
        }
    }

    // Get all active company codes for validation
    public function getAllCompanyCodes()
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare("SELECT id, company_code FROM tbl_companycode WHERE code_status = 'ACTIVE'");
            $stmt->execute();
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Return as associative array: company_code => id
            $codes = [];
            foreach ($results as $row) {
                $codes[strtoupper($row['company_code'])] = $row['id'];
            }
            return $codes;
        } catch (PDOException $e) {
            return [];
        }
    }
}
?>