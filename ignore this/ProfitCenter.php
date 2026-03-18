<?php
require_once 'core/Database.php';

class ProfitCenter extends Database
{
    public function getAll($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            //Total rows
            $total = $conn->query("SELECT COUNT(*) FROM tbl_profitcenter")
                ->fetchColumn();

            //  Base query
            $query = "SELECT id, other_income, center_code, center_status FROM tbl_profitcenter";
            $params = [];

            // Search filter
            if (!empty($search)) {
                $query .= " WHERE other_income LIKE :search OR center_code LIKE :search OR center_status LIKE :search";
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
            $sql = "INSERT INTO tbl_profitcenter (other_income, center_code, center_status) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['other_income'],
                $data['center_code'],
                $data['center_status'] ?? 'ACTIVE'
            ]);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function update($data)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_profitcenter SET other_income = ?, center_code = ?, center_status = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['other_income'],
                $data['center_code'],
                $data['center_status'] ?? 'ACTIVE',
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

            $sql = "INSERT INTO tbl_profitcenter (other_income, center_code, center_status) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);

            $insertedCount = 0;
            $errors = [];

            foreach ($dataArray as $index => $data) {
                try {
                    $result = $stmt->execute([
                        $data['other_income'],
                        $data['center_code'],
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

            $stmt = $conn->prepare("SELECT id FROM tbl_profitcenter WHERE other_income = ? AND center_code = ?");

            foreach ($dataArray as $index => $data) {
                $stmt->execute([$data['other_income'], $data['center_code']]);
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
?>