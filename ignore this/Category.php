<?php
require_once 'core/Database.php';
class Category extends Database
{
    public function getAll($start, $length, $search)
    {
        try {
            $conn = $this->connect();

            $total = $conn->query("SELECT COUNT(*) FROM tbl_category")
                ->fetchColumn();

            $query = "SELECT id, name, status FROM tbl_category";
            $params = [];

            if(!empty($search)) {
                $query .= " WHERE name LIKE :search OR status LIKE :search";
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

    public function categoryExists($name)
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT COUNT(*) FROM tbl_category WHERE name = :name";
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
            $sql = "INSERT INTO tbl_category (name, status) VALUES (:name, :status)";
            $stmt = $conn->prepare($sql);

            $success = $stmt->execute([
                ':name'   => $data['name'],
                ':status' => $data['status']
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
            $sql = "UPDATE tbl_category SET name = ?, status = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);

            $success = $stmt->execute([
                $data['name'],
                $data['status'] ?? 1,
                $data['id']
            ]);
            
            return $success; // FIX: Added return statement
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function getAllCategoryItems($start, $length, $search, $showOnlyUncategorized = false)
    {
        try {
            $conn = $this->connect();

            $baseQuery = "SELECT id, category_id, category_name, line_item_id, sub_2, gl_account, assignment_id, assignment, reference_key, status FROM vw_category_items";
            $whereConditions = [];
            $params = [];

            // Filter for uncategorized items if requested
            if ($showOnlyUncategorized) {
                $whereConditions[] = "category_id IS NULL";
            }

            // Add search conditions
            if (!empty($search)) {
                $whereConditions[] = "(category_name LIKE :search OR sub_2 LIKE :search OR gl_account LIKE :search OR assignment LIKE :search OR reference_key LIKE :search OR status LIKE :search)";
                $params[':search'] = "%$search%";
            }

            // Build WHERE clause
            $whereClause = "";
            if (!empty($whereConditions)) {
                $whereClause = " WHERE " . implode(" AND ", $whereConditions);
            }

            // Get total count
            if ($showOnlyUncategorized) {
                $total = $conn->query("SELECT COUNT(*) FROM tbl_category_item WHERE category_id IS NULL")->fetchColumn();
            } else {
                $total = $conn->query("SELECT COUNT(*) FROM tbl_category_item")->fetchColumn();
            }

            // Get filtered count
            $query = $baseQuery . $whereClause;
            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            $filtered = $stmt->rowCount();

            // Add pagination
            $query .= " ORDER BY id DESC LIMIT :start, :length";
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
        }
        catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function autoCreateCategoryItem($line_item_id)
    {
        try {
            $conn = $this->connect();
            $checkSql = "SELECT id FROM tbl_category_item WHERE line_item_id = :line_item_id";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->execute([':line_item_id' => $line_item_id]);
            
            if ($checkStmt->rowCount() > 0) {
                return "EXISTS";
            }

            $sql = "INSERT INTO tbl_category_item (category_id, line_item_id, status) 
                VALUES (NULL, :line_item_id, 'ACTIVE')";
            $stmt = $conn->prepare($sql);
            
            $success = $stmt->execute([':line_item_id' => $line_item_id]);
            
            return $success ? $conn->lastInsertId() : false;
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function getUncategorizedLineItems()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT li.id, li.line_name, ci.id as category_item_id
                    FROM tbl_line_item li
                    INNER JOIN tbl_category_item ci ON li.id = ci.line_item_id
                    WHERE ci.category_id IS NULL 
                    AND li.line_status = 'ACTIVE'
                    ORDER BY li.line_name";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function updateCategoryItem($data)
    {
        try {
            $conn = $this->connect();
            
            $sql = "UPDATE tbl_category_item 
                    SET category_id = :category_id, 
                        status = :status 
                    WHERE id = :id";
            $stmt = $conn->prepare($sql);

            $success = $stmt->execute([
                ':category_id' => $data['category_id'],
                ':status' => $data['status'] ?? 'ACTIVE',
                ':id' => $data['id']
            ]);
            
            return $success;
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }
}
?>