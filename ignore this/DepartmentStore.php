<?php
require_once 'core/Database.php';

class DepartmentStore extends Database
{
    // Get all departments and stores combined
    public function getAll($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            // Count totals
            $totalDept = $conn->query("SELECT COUNT(*) FROM vw_department")->fetchColumn();
            $totalStore = $conn->query("SELECT COUNT(*) FROM tbl_store")->fetchColumn();
            $total = $totalDept + $totalStore;

            // Combined query with UNION
            $query = "
                SELECT id, department AS name, 'DEPARTMENT' AS type FROM vw_department
                UNION ALL
                SELECT id, store AS name, 'STORE' AS type FROM tbl_store
            ";

            // Wrap for search and pagination
            $wrapperQuery = "SELECT * FROM ($query) AS combined";
            $params = [];

            if (!empty($search)) {
                $wrapperQuery .= " WHERE name LIKE :search OR type LIKE :search";
                $params[':search'] = "%$search%";
            }

            // Get filtered count
            $stmt = $conn->prepare($wrapperQuery);
            $stmt->execute($params);
            $filtered = $stmt->rowCount();

            // Add pagination
            $wrapperQuery .= " ORDER BY type DESC, name ASC LIMIT :start, :length";
            $stmt = $conn->prepare($wrapperQuery);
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
            return ['totalRecords' => 0, 'filteredRecords' => 0, 'data' => []];
        }
    }

    // Get all departments only
    public function getAllDepartments()
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->query("SELECT * FROM vw_department ORDER BY department ASC");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    // Get all stores only
    public function getAllStores()
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->query("SELECT id, store FROM tbl_store ORDER BY store ASC");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    // Check if store exists
    public function storeExists($storeName)
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare("SELECT id FROM tbl_store WHERE store = ?");
            $stmt->execute([$storeName]);
            return $stmt->fetch() ? true : false;
        } catch (PDOException $e) {
            return false;
        }
    }

    // Insert single store
    public function insertStore($data)
    {
        try {
            $conn = $this->connect();
            $sql = "INSERT INTO tbl_store (store) VALUES (?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$data['store']]);
            return $conn->lastInsertId();
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                return "DUPLICATE";
            }
            return $e->getMessage();
        }
    }

    // Update store
    public function updateStore($data)
    {
        try {
            $conn = $this->connect();
            $sql = "UPDATE tbl_store SET store = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            return $stmt->execute([$data['store'], $data['id']]);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    // Get store by ID
    public function getStoreById($id)
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare("SELECT id, store FROM tbl_store WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return null;
        }
    }
}
?>