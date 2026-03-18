<?php
require_once 'core/Database.php';
class Department extends Database
{
    public function getAll($start, $length, $search)
    {
       try {
        $conn = $this->connect();

        $total = $conn->query("SELECT COUNT(*) FROM tbl_department")->fetchColumn();

        $query = "SELECT id, department, status FROM tbl_department";
        $params = [];

        if(!empty($search)) {
            $query .= " WHERE department LIKE :search";
            $params[':search'] = "%$search%";
        }

        $stmt = $conn->prepare($query);
        $stmt->execute($params);
        $filtered = $stmt->rowCount();

        $query .= " LIMIT :start, :length";

        $stmt = $conn->prepare($query);
        $stmt->bindParam(':start', (int)$start, PDO::PARAM_INT);
        $stmt->bindParam(':length', (int)$length, PDO::PARAM_INT);

        if (!empty($search)) {
            $stmt->bindParam(':search', $params[':search'], PDO::PARAM_STR);
        }

        $stmt->execute();
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
           "totalRecords" => $total,
           "filteredRecords" => $filtered,
            "data" => $data
        ];
       } catch (PDOException $e) {
            return $e->getMessage();
       }
    }

    public function getAllDepartments($start, $length, $search)
    {
       try {
        $conn = $this->connect();

        $total = $conn->query("SELECT COUNT(*) FROM vw_department")->fetchColumn();

        $query = "SELECT id, department_store FROM vw_department";
        $params = [];

        if(!empty($search)) {
            $query .= " WHERE department_store LIKE :search";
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
            $stmt->bindValue(':search', $params[':search'], PDO::PARAM_STR);
        }

        $stmt->execute();
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
           "totalRecords" => $total,
           "filteredRecords" => $filtered,
            "data" => $data
        ];
       } catch (PDOException $e) {
            return $e->getMessage();
       }
    }

    public function insert($data)
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare("INSERT INTO tbl_department (department, status) VALUES (:department, :status)");
            $stmt->execute([
                ':department' => $data['department'],
                ':status' => $data['status'] ?? 'Active'
            ]);
            return $conn->lastInsertId();
        } catch (PDOException $e) {
            return false;
        }
    }

    public function update($data)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_department
                    SET department = ?, status = ?
                    WHERE id = ?";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['department'],
                $data['status'] ?? 'Active',
                $data['id']
            ]);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }
}
?>