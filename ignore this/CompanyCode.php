<?php
require_once 'core/Database.php';
class CompanyCode extends Database
{
    public function getAll($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            //Total rows
            $total = $conn->query("SELECT COUNT(*) FROM tbl_companycode")
                ->fetchColumn();

            //  Base query
            $query = "SELECT id, company_code, company_name, code_type, code_status FROM tbl_companycode";
            $params = [];

            // Search filter
            if (!empty($search)) {
                $query .= " WHERE company_code LIKE :search OR company_name LIKE :search OR code_type LIKE :search";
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
            $sql = "INSERT INTO tbl_companycode (company_code, company_name, code_type, code_status) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['company_code'],
                $data['company_name'],
                $data['code_type'],
                $data['code_status'] ?? 'ACTIVE' // default Active if not provided
            ]);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    // Update company code
    public function update($data)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_companycode
                SET company_code = ?, company_name = ?, code_type = ?, code_status = ? 
                WHERE id = ?";
            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['company_code'],
                $data['company_name'],
                $data['code_type'],
                $data['code_status'] ?? 'ACTIVE', // keep ACTIVE if status not set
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

            $sql = "INSERT INTO tbl_companycode (company_code, company_name, code_type, code_status) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);

            $insertedCount = 0;
            $errors = [];

            foreach ($dataArray as $index => $data) {
                try {
                    $result = $stmt->execute([
                        $data['company_code'],
                        $data['company_name'],
                        $data['code_type'],
                        $data['code_status'] ?? 'ACTIVE'
                    ]);
                    if ($result) {
                        $insertedCount++;
                    }
                } catch (PDOException $e) {
                    if ($e->getCode() == 23000) {
                        $errors[] = "Row " . ($index + 1) . ": Company code '{$data['company_code']}' already exists";
                    } else {
                        $errors[] = "Row " . ($index + 1) . ": " . $e->getMessage();
                    }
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

            $stmt = $conn->prepare("SELECT id FROM tbl_companycode WHERE company_code = ?");

            foreach ($dataArray as $index => $data) {
                $stmt->execute([$data['company_code']]);
                if ($stmt->fetch()) {
                    $duplicates[] = $index;
                }
            }

            return $duplicates;
        } catch (PDOException $e) {
            return [];
        }
    }
}
