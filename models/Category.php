<?php
require_once 'core/Database.php';

class Category extends Database
{
    public function getAll($start, $length, $search = '', $statusFilter = 'all')
    {
        try {
            $conn = $this->connect();

            $statusWhere = '';
            $statusParams = [];
            if ($statusFilter === 'active') {
                $statusWhere = ' WHERE category_status = :status_filter';
                $statusParams[':status_filter'] = 1;
            } elseif ($statusFilter === 'inactive') {
                $statusWhere = ' WHERE category_status = :status_filter';
                $statusParams[':status_filter'] = 0;
            }

            /* TOTAL RECORDS (after status filter only) */
            $totalQuery = "SELECT COUNT(*) FROM tbl_category{$statusWhere}";
            $totalStmt = $conn->prepare($totalQuery);
            foreach ($statusParams as $key => $value) {
                $totalStmt->bindValue($key, $value, PDO::PARAM_INT);
            }
            $totalStmt->execute();
            $total = $totalStmt->fetchColumn();

            /* BASE QUERY */
            $baseQuery = "FROM tbl_category";
            $whereParts = [];
            $params = [];

            if (isset($statusParams[':status_filter'])) {
                $whereParts[] = 'category_status = :status_filter';
                $params[':status_filter'] = $statusParams[':status_filter'];
            }
            if (!empty($search)) {
                $whereParts[] = "(category_name LIKE :search)";
                $params[':search'] = "%{$search}%";
            }
            if (!empty($whereParts)) {
                $baseQuery .= ' WHERE ' . implode(' AND ', $whereParts);
            }

            /* FILTERED COUNT */
            $filteredQuery = "SELECT COUNT(*) " . $baseQuery;
            $stmt = $conn->prepare($filteredQuery);
            foreach ($params as $key => $value) {
                if ($key === ':status_filter') {
                    $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
                } else {
                    $stmt->bindValue($key, $value);
                }
            }
            $stmt->execute();
            $filtered = $stmt->fetchColumn();

            $dataQuery = "SELECT category_id, category_name, category_status {$baseQuery} 
            ORDER BY category_id ASC 
            LIMIT :start, :length";

            $stmt = $conn->prepare($dataQuery);
            foreach ($params as $key => $value) {
                if ($key === ':status_filter') {
                    $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
                } else {
                    $stmt->bindValue($key, $value);
                }
            }
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);
            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'totalRecords' => (int)$total,
                'filteredRecords' => (int)$filtered,
                'data' => $data
            ];

        } catch (PDOException $e) {
            error_log("Category::getAll: " . $e->getMessage());
            return false;
        }
    }

    public function insert(array $data)
    {
        try {
            $conn = $this->connect();

            $sql = "INSERT INTO tbl_category (category_name, category_status) VALUES (?, ?)";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['category_name'],
                $data['category_status']
            ]);

        } catch (PDOException $e) {
            error_log("Category::insert: " . $e->getMessage());
            return false;
        }
    }

    public function bulkInsert(array $rows)
    {
        try {
            $conn = $this->connect();
            $insertSql = "INSERT INTO tbl_category
                          (category_name, category_status)
                          VALUES (?, ?)";
            $stmt = $conn->prepare($insertSql);

            $saved = 0;
            $failed = [];

            $conn->beginTransaction();

            foreach ($rows as $idx => $row) {
                $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
                $name = trim((string)($row['category_name'] ?? ''));
                $status = isset($row['category_status']) ? (int)$row['category_status'] : 1;

                if ($name === '') {
                    $failed[] = [
                        'rowNo' => $rowNo,
                        'category_name' => $name,
                        'message' => 'Category name is required.'
                    ];
                    continue;
                }

                try {
                    $stmt->execute([$name, $status]);
                    $saved++;
                } catch (PDOException $e) {
                    $errMsg = 'Failed to save row.';
                    if ((string)$e->getCode() === '23000') {
                        $errMsg = 'Duplicate entry detected.';
                    }

                    $failed[] = [
                        'rowNo' => $rowNo,
                        'category_name' => $name,
                        'message' => $errMsg
                    ];
                }
            }

            if ($saved > 0) {
                $conn->commit();
            } else {
                $conn->rollBack();
            }

            return [
                'saved' => $saved,
                'failed' => $failed
            ];
        } catch (PDOException $e) {
            if (isset($conn) && $conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('[Category::bulkInsert] ' . $e->getMessage());
            return false;
        }
    }

    public function update(array $data)
    {
        try {
            $conn = $this->connect();

            $sql = "UPDATE tbl_category SET category_name = ?, category_status = ? WHERE category_id = ?";

            $stmt = $conn->prepare($sql);

            return $stmt->execute([
                $data['category_name'],
                $data['category_status'],
                $data['category_id']
            ]);

        } catch (PDOException $e) {
            error_log("Category::update: " . $e->getMessage());
            return false;
        }
    }

    public function isDuplicate($categoryName, $excludeId = null)
    {
        try {
            $conn = $this->connect();

            // Normalize input: ignore periods and spaces, compare uppercase
            $normalizedCode = strtoupper(str_replace(['.', ' '], '', $categoryName));

            $sql = "SELECT category_id
                    FROM tbl_category
                    WHERE (
                        REPLACE(REPLACE(UPPER(category_name), '.', ''), ' ', '') = :name_norm
                    )";

            if ($excludeId !== null) {
                $sql .= " AND category_id != :exclude_id";
            }

            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':name_norm', $normalizedCode);

            if ($excludeId !== null) {
                $stmt->bindValue(':exclude_id', (int)$excludeId, PDO::PARAM_INT);
            }

            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log('[Category::isDuplicate] ' . $e->getMessage());
            return false;
        }
    }

    /** @return list<array{category_id:int,category_name:string}> */
    public function listAllForSimilarity(): array
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->query('SELECT category_id, category_name FROM tbl_category');
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (PDOException $e) {
            error_log('[Category::listAllForSimilarity] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Latest category assignment for a GL account (active items only).
     *
     * @return array{category_id:int,category_name:string,cat_item_id:int}|null
     */
    public function getLatestCategoryByAccount(int $accountId): ?array
    {
        try {
            $conn = $this->connect();
            $sql  = "SELECT ci.cat_item_id, ci.category_id, c.category_name
                     FROM tbl_category_items ci
                     LEFT JOIN tbl_category c ON c.category_id = ci.category_id
                     WHERE ci.account_id = ? AND ci.cat_item_status = 1
                     ORDER BY ci.cat_item_id DESC
                     LIMIT 1";
            $stmt = $conn->prepare($sql);
            $stmt->execute([(int)$accountId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row || empty($row['category_id'])) {
                return null;
            }
            return [
                'cat_item_id'   => (int)$row['cat_item_id'],
                'category_id'   => (int)$row['category_id'],
                'category_name' => (string)($row['category_name'] ?? ''),
            ];
        } catch (PDOException $e) {
            error_log('[Category::getLatestCategoryByAccount] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Accounts in the list that already have a different active category than $newCategoryId.
     *
     * @return list<array{account_id:int,category_id:int,category_name:string}>
     */
    public function findAccountsToReassign(array $accountIds, int $newCategoryId): array
    {
        $out = [];
        foreach ($accountIds as $aid) {
            $aid = (int)$aid;
            if ($aid <= 0) {
                continue;
            }
            $cur = $this->getLatestCategoryByAccount($aid);
            if ($cur !== null && (int)$cur['category_id'] !== (int)$newCategoryId) {
                $out[] = [
                    'account_id'    => $aid,
                    'category_id'   => (int)$cur['category_id'],
                    'category_name' => $cur['category_name'],
                ];
            }
        }
        return $out;
    }

    public function getAllCategoryItems($start, $length, $search = '', $showOnlyUncategorized = false)
    {
        try {
            $conn = $this->connect();

            $latestJoin = "LEFT JOIN (
                                SELECT ci1.*
                                FROM tbl_category_items ci1
                                INNER JOIN (
                                    SELECT account_id, MAX(cat_item_id) AS max_id
                                    FROM tbl_category_items
                                    GROUP BY account_id
                                ) latest ON latest.max_id = ci1.cat_item_id
                            ) ci ON ci.account_id = ga.account_id";

            $baseQuery = "FROM tbl_gl_accounts ga
                          {$latestJoin}
                          LEFT JOIN tbl_category c ON c.category_id = ci.category_id";

            $whereParts = ["ga.account_status = 1"];
            $params = [];

            if ($showOnlyUncategorized) {
                $whereParts[] = "(ci.cat_item_id IS NULL OR ci.category_id IS NULL OR ci.cat_item_status = 0)";
            }

            if (!empty($whereParts)) {
                $baseQuery .= ' WHERE ' . implode(' AND ', $whereParts);
            }

            $totalStmt = $conn->prepare("SELECT COUNT(*) {$baseQuery}");
            foreach ($params as $key => $value) {
                $totalStmt->bindValue($key, $value);
            }
            $totalStmt->execute();
            $total = (int)$totalStmt->fetchColumn();

            $filteredQuery = $baseQuery;
            if (!empty($search)) {
                $filteredQuery .= !empty($whereParts) ? ' AND ' : ' WHERE ';
                $filteredQuery .= "(ga.account_number LIKE :search
                                    OR ga.account_name LIKE :search
                                    OR ga.assignment LIKE :search
                                    OR c.category_name LIKE :search)";
                $params[':search'] = "%{$search}%";
            }

            $filteredStmt = $conn->prepare("SELECT COUNT(*) {$filteredQuery}");
            foreach ($params as $key => $value) {
                $filteredStmt->bindValue($key, $value);
            }
            $filteredStmt->execute();
            $filtered = (int)$filteredStmt->fetchColumn();

            $dataQuery = "SELECT
                            ci.cat_item_id AS cat_item_id,
                            ga.account_id,
                            ga.account_number,
                            ga.account_name,
                            ga.assignment,
                            ci.category_id,
                            c.category_name,
                            COALESCE(ci.cat_item_status, 1) AS cat_item_status
                          {$filteredQuery}
                          ORDER BY ga.account_name ASC
                          LIMIT :start, :length";

            $stmt = $conn->prepare($dataQuery);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);
            $stmt->execute();

            return [
                'totalRecords' => $total,
                'filteredRecords' => $filtered,
                'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)
            ];
        } catch (PDOException $e) {
            error_log('[Category::getAllCategoryItems] ' . $e->getMessage());
            return false;
        }
    }

    public function updateCategoryItemById($catItemId, $accountId, $categoryId, $status = 1)
    {
        try {
            $conn = $this->connect();

            if ($catItemId > 0) {
                $stmt = $conn->prepare(
                    "UPDATE tbl_category_items
                     SET account_id = ?, category_id = ?, cat_item_status = ?
                     WHERE cat_item_id = ?"
                );
                return $stmt->execute([
                    (int)$accountId,
                    (int)$categoryId,
                    (int)$status,
                    (int)$catItemId
                ]);
            }

            return $this->upsertCategoryItem((int)$accountId, (int)$categoryId, (int)$status);
        } catch (PDOException $e) {
            error_log('[Category::updateCategoryItemById] ' . $e->getMessage());
            return false;
        }
    }

    public function upsertCategoryItem($accountId, $categoryId, $status = 1)
    {
        try {
            $conn = $this->connect();

            $existingStmt = $conn->prepare(
                "SELECT cat_item_id
                 FROM tbl_category_items
                 WHERE account_id = ?
                 ORDER BY cat_item_id DESC
                 LIMIT 1"
            );
            $existingStmt->execute([(int)$accountId]);
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $updateStmt = $conn->prepare(
                    "UPDATE tbl_category_items
                     SET category_id = ?, cat_item_status = ?
                     WHERE cat_item_id = ?"
                );
                return $updateStmt->execute([
                    (int)$categoryId,
                    (int)$status,
                    (int)$existing['cat_item_id']
                ]);
            }

            $insertStmt = $conn->prepare(
                "INSERT INTO tbl_category_items (category_id, account_id, cat_item_status)
                 VALUES (?, ?, ?)"
            );
            return $insertStmt->execute([
                (int)$categoryId,
                (int)$accountId,
                (int)$status
            ]);
        } catch (PDOException $e) {
            error_log('[Category::upsertCategoryItem] ' . $e->getMessage());
            return false;
        }
    }

    public function bulkAssignCategoryItems(array $accountIds, $categoryId, $status = 1)
    {
        try {
            $conn = $this->connect();
            $conn->beginTransaction();

            $selectStmt = $conn->prepare(
                "SELECT cat_item_id
                 FROM tbl_category_items
                 WHERE account_id = ?
                 ORDER BY cat_item_id DESC
                 LIMIT 1"
            );
            $updateStmt = $conn->prepare(
                "UPDATE tbl_category_items
                 SET category_id = ?, cat_item_status = ?
                 WHERE cat_item_id = ?"
            );
            $insertStmt = $conn->prepare(
                "INSERT INTO tbl_category_items (category_id, account_id, cat_item_status)
                 VALUES (?, ?, ?)"
            );

            $updated = 0;
            foreach ($accountIds as $accountId) {
                $accountId = (int)$accountId;
                if ($accountId <= 0) {
                    continue;
                }

                $selectStmt->execute([$accountId]);
                $existing = $selectStmt->fetch(PDO::FETCH_ASSOC);

                if ($existing) {
                    $ok = $updateStmt->execute([
                        (int)$categoryId,
                        (int)$status,
                        (int)$existing['cat_item_id']
                    ]);
                } else {
                    $ok = $insertStmt->execute([
                        (int)$categoryId,
                        $accountId,
                        (int)$status
                    ]);
                }

                if ($ok) {
                    $updated++;
                }
            }

            if ($updated > 0) {
                $conn->commit();
            } else {
                $conn->rollBack();
            }

            return [
                'updated' => $updated
            ];
        } catch (PDOException $e) {
            if (isset($conn) && $conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('[Category::bulkAssignCategoryItems] ' . $e->getMessage());
            return false;
        }
    }

    public function getUncategorizedCount()
    {
        try {
            $conn = $this->connect();

            $sql = "SELECT COUNT(*)
                    FROM tbl_gl_accounts ga
                    LEFT JOIN (
                        SELECT ci1.*
                        FROM tbl_category_items ci1
                        INNER JOIN (
                            SELECT account_id, MAX(cat_item_id) AS max_id
                            FROM tbl_category_items
                            GROUP BY account_id
                        ) latest ON latest.max_id = ci1.cat_item_id
                    ) ci ON ci.account_id = ga.account_id
                    WHERE ga.account_status = 1
                      AND (ci.cat_item_id IS NULL OR ci.category_id IS NULL OR ci.cat_item_status = 0)";

            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return (int)$stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log('[Category::getUncategorizedCount] ' . $e->getMessage());
            return false;
        }
    }
}

?>