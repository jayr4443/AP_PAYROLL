<?php
require_once 'core/Database.php';

class AuditLogs extends Database
{
    public function insert($action, $tableName, $recordId, $details)
    {
        $sql = "INSERT INTO tbl_logs (action, table_name, record_id, details, created_at) VALUES (?, ?, ?, ?, NOW())";
        $stmt = $this->connect()->prepare($sql);
        return $stmt->execute([$action, $tableName, $recordId, $details]);
    }

    public function getLastLogTime($data)
    {
        $sql = "SELECT MAX(created_at) as last_time FROM tbl_logs WHERE table_name = ?";
        $stmt = $this->connect()->prepare($sql);
        $stmt->execute([$data['page']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['last_time'] ?? null;
    }

    /**
     * Server-side list for audit trail UI (newest first).
     *
     * @return array{totalRecords:int,filteredRecords:int,data:array}|false
     */
    public function getPaginated(int $start, int $length, string $search = '', string $actionFilter = 'all', string $tableFilter = '')
    {
        try {
            $conn = $this->connect();

            $totalStmt = $conn->query('SELECT COUNT(*) FROM tbl_logs');
            $total = (int)$totalStmt->fetchColumn();

            $where = [];
            $params = [];

            if ($actionFilter !== '' && strcasecmp($actionFilter, 'all') !== 0) {
                $where[] = 'action = :action_filter';
                $params[':action_filter'] = $actionFilter;
            }

            if ($tableFilter !== '') {
                $where[] = 'table_name = :table_filter';
                $params[':table_filter'] = $tableFilter;
            }

            if ($search !== '') {
                $where[] = '(
                    action LIKE :search
                    OR table_name LIKE :search
                    OR details LIKE :search
                    OR CAST(record_id AS CHAR) LIKE :search
                )';
                $params[':search'] = '%' . $search . '%';
            }

            $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

            $filteredSql = "SELECT COUNT(*) FROM tbl_logs {$whereSql}";
            $stmt = $conn->prepare($filteredSql);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
            $stmt->execute();
            $filtered = (int)$stmt->fetchColumn();

            $dataSql = "SELECT log_id, action, table_name, record_id, details, created_at
                          FROM tbl_logs
                          {$whereSql}
                          ORDER BY created_at DESC, log_id DESC
                          LIMIT :start, :length";

            $stmt = $conn->prepare($dataSql);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
            $stmt->bindValue(':start', max(0, $start), PDO::PARAM_INT);
            $stmt->bindValue(':length', max(1, min(500, $length)), PDO::PARAM_INT);
            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'totalRecords' => $total,
                'filteredRecords' => $filtered,
                'data' => $data,
            ];
        } catch (Throwable $e) {
            error_log('[AuditLogs::getPaginated] ' . $e->getMessage());
            return false;
        }
    }
}
?>