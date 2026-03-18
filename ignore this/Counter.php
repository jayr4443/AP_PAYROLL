<?php 
require_once "core/Database.php"; 

class Counter extends Database
{
    public function getAll($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            //Total rows
            $total = $conn->query("SELECT COUNT(*) FROM tbl_counter")
                ->fetchColumn();

            //  Base query
            $query = "SELECT counter_id, counter_name, counter_code, counter_status, company_id, company_code FROM vw_counter";
            $params = [];

            // Search filter
            if (!empty($search)) {
                $query .= " WHERE counter_name LIKE :search OR counter_code LIKE :search OR company_code LIKE :search OR counter_status LIKE :search";
                $params[':search'] = "%$search%";
            }

            // Count filtered
            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            $filtered = $stmt->rowCount();

            // Add LIMIT + OFFSET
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
    
    public function insert($data)
    {
        try {
            $conn = $this->connect();
            $sql = "INSERT INTO tbl_counter (counter_name, counter_code, company_code_id, counter_status) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['counter_name'],
                $data['counter_code'],
                $data['company_id'],
                $data['counter_status'] ?? 'ACTIVE'
            ]);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function update($data)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_counter SET counter_name = ?, counter_code = ?, company_code_id = ?, counter_status = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['counter_name'],
                $data['counter_code'],
                $data['company_id'],
                $data['counter_status'] ?? 'ACTIVE',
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

            $sql = "INSERT INTO tbl_counter (counter_name, counter_code, company_code_id, counter_status) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);

            $insertedCount = 0;
            $errors = [];

            foreach ($dataArray as $index => $data) {
                try {
                    $result = $stmt->execute([
                        $data['counter_name'],
                        $data['counter_code'],
                        $data['company_code_id'],
                        $data['counter_status'] ?? 'ACTIVE'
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

            $stmt = $conn->prepare("SELECT id FROM tbl_counter WHERE counter_name = ? AND counter_code = ? AND company_code_id = ?");

            foreach ($dataArray as $index => $data) {
                $stmt->execute([$data['counter_name'], $data['counter_code'], $data['company_code_id']]);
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