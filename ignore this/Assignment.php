<?php
require_once 'core/Database.php';
class Assignment extends Database
{
    public function getAll($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            $total = $conn->query("SELECT COUNT(*) FROM tbl_gl_account")
                ->fetchColumn();

            $query = "SELECT id, account_code, account_status FROM tbl_gl_account";
            $params = [];

            if(!empty($search)) {
                $query .= " WHERE account_code LIKE :search OR account_status LIKE :search";
                $params[':search'] = "%$search%";
            }

            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            $filtered = $stmt->rowCount();

            $query .= " LIMIT :start, :length";
            $stmt = $conn->prepare($query);
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);

            if(!empty($search)) {
                $stmt->bindValue(':search', "%$search%", PDO::PARAM_STR);
            }

            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                "totalRecords"    => $total,
                "filteredRecords" => $filtered,
                "data"            => $data
            ];
        }
        catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function glAccountExists($name)
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT COUNT(*) FROM tbl_gl_account WHERE account_code = :name";
            $stmt = $conn->prepare($sql);
            $stmt->execute([':name' => $name]);
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public function insert($data)
    {
        try {
            $conn = $this->connect();
            $sql = "INSERT INTO tbl_gl_account (account_code, account_status) VALUES (:account_code, :account_status)";
            $stmt = $conn->prepare($sql);

            $success = $stmt->execute([
                ':account_code' => $data['account_code'],
                ':account_status' => $data['account_status']
            ]);
            return $success ? $conn->lastInsertId() : false;
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function update($data)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_gl_account SET account_code = ?, account_status = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['account_code'],
                $data['account_status'] ?? 'ACTIVE',
                $data['id']
            ]);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function getAllAssignment($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            $total = $conn->query("SELECT COUNT(*) FROM tbl_assignment")
                ->fetchColumn();

            $query = "SELECT id, assignment_name, assignment_status FROM tbl_assignment";
            $params = [];

            if(!empty($search)) {
                $query .= " WHERE assignment_name LIKE :search OR assignment_status LIKE :search";
                $params[':search'] = "%$search%";
            }

            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            $filtered = $stmt->rowCount();

            $query .= " LIMIT :start, :length";
            $stmt = $conn->prepare($query);
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);

            if(!empty($search)) {
                $stmt->bindValue(':search', "%$search%", PDO::PARAM_STR);
            }

            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                "totalRecords"    => $total,
                "filteredRecords" => $filtered,
                "data"            => $data
            ];
        }
        catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function insertAssignment($data)
    {
        try {
            $conn = $this->connect();
            $sql = "INSERT INTO tbl_assignment (assignment_name, assignment_status) VALUES (:assignment_name, :assignment_status)";
            $stmt = $conn->prepare($sql);

            $success = $stmt->execute([
                ':assignment_name' => $data['assignment_name'],
                ':assignment_status' => $data['assignment_status'] ?? 'ACTIVE'
            ]);
            return $success ? $conn->lastInsertId() : false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public function updateAssignment($data)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_assignment SET assignment_name = ?, assignment_status = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['assignment_name'],
                $data['assignment_status'] ?? 'ACTIVE',
                $data['id']
            ]);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function getAllLineItems($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            $total = $conn->query("SELECT COUNT(*) FROM tbl_line_item")
                ->fetchColumn();

            $query = "SELECT id, sub_2, gl_account, gl_account_id, assignment, assignment_id, reference_key_3, line_status FROM vw_gl_accounts";
            $params = [];

            if(!empty($search)) {
                $query .= " WHERE sub_2 LIKE :search OR gl_account LIKE :search OR assignment LIKE :search OR reference_key_3 LIKE :search OR line_status LIKE :search";
                $params[':search'] = "%$search%";
            }

            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            $filtered = $stmt->rowCount();

            $query .= " LIMIT :start, :length";
            $stmt = $conn->prepare($query);
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);

            if(!empty($search)) {
                $stmt->bindValue(':search', "%$search%", PDO::PARAM_STR);
            }

            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                "totalRecords"    => $total,
                "filteredRecords" => $filtered,
                "data"            => $data
            ];
        }
        catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function insertLineItem($data)
    {
        try {
            $conn = $this->connect();
            $sql = "INSERT INTO tbl_line_item (line_name, gl_account_id, assignment_id, reference_key, line_status) VALUES (:line_name, :gl_account_id, :assignment_id, :reference_key, :line_status)";
            $stmt = $conn->prepare($sql);

            $success = $stmt->execute([
                ':line_name' => $data['line_name'],
                ':gl_account_id' => $data['gl_account_id'],
                ':assignment_id' => $data['assignment_id'],
                ':reference_key' => $data['reference_key'] ?? null,
                ':line_status' => $data['line_status'] ?? 'ACTIVE'
            ]);
            return $success ? $conn->lastInsertId() : false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public function updateLineItem($data)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_line_item SET line_name = :line_name, gl_account_id = :gl_account_id, assignment_id = :assignment_id, reference_key = :reference_key, line_status = :line_status WHERE id = :id";
            $stmt = $conn->prepare($sql);   

            $success = $stmt->execute([
                ':line_name' => $data['line_name'],
                ':gl_account_id' => $data['gl_account_id'],
                ':assignment_id' => $data['assignment_id'],
                ':reference_key' => $data['reference_key'] ?? null,
                ':line_status' => $data['line_status'] ?? 'ACTIVE',
                ':id' => $data['id']
            ]);

            return $success;
        } catch (PDOException $e) {
        // Optional: log PDO error
        error_log("PDO Error in update_adj: " . $e->getMessage());
        return false;
        } catch (Exception $e) {
        // Optional: log other exceptions
        error_log("Error in update_adj: " . $e->getMessage());
        return false;
        }
    }
}
?>