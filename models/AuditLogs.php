<?php
require_once 'core/Database.php';
require_once __DIR__ . '/UserAccess.php';

class AuditLogs extends Database
{
    /**
     * tbl_logs.user_id → tbl_user_access.access_id
     */
    private function resolveAuditUserId(): int
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $u        = $_SESSION['user'] ?? [];
            $accessId = (int)($u['access_id'] ?? 0);
            if ($accessId > 0) {
                return $accessId;
            }
            $empId = (int)($u['employee_id'] ?? 0);
            if ($empId > 0) {
                $ua  = new UserAccess();
                $row = $ua->getByEmployeeId($empId);
                if ($row) {
                    return (int)($row['access_id'] ?? 0);
                }
            }
        }
        return 0;
    }

    public function insert($action, $tableName, $recordId, $details)
    {
        $userId = $this->resolveAuditUserId();
        if ($userId <= 0) {
            error_log('[AuditLogs] insert skipped: could not resolve user_id (access_id) for audit trail.');
            return false;
        }

        $sql = "INSERT INTO tbl_logs (user_id, action, table_name, record_id, details, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())";
        $stmt = $this->connect()->prepare($sql);
        return $stmt->execute([$userId, $action, $tableName, $recordId, $details]);
    }

    public function getLastLogTime($data)
    {
        $sql = "SELECT MAX(created_at) as last_time FROM tbl_logs WHERE table_name = ?";
        $stmt = $this->connect()->prepare($sql);
        $stmt->execute([$data['page']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['last_time'] ?? null;
    }

    /** @return string|null Normalized Y-m-d or null if invalid/empty */
    private function normalizeAuditDate(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $v = trim($value);
        if ($v === '') {
            return null;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $v);

        return ($dt && $dt->format('Y-m-d') === $v) ? $v : null;
    }

    /**
     * Server-side list for audit trail UI (newest first).
     *
     * @return array{totalRecords:int,filteredRecords:int,data:array}|false
     */
    public function getPaginated(
        int $start,
        int $length,
        string $search = '',
        string $actionFilter = 'all',
        string $tableFilter = '',
        ?string $dateFrom = null,
        ?string $dateTo = null
    ) {
        try {
            $conn = $this->connect();

            $totalStmt = $conn->query('SELECT COUNT(*) FROM tbl_logs');
            $total = (int)$totalStmt->fetchColumn();

            $where = [];
            $params = [];

            $dateFromNorm = $this->normalizeAuditDate($dateFrom);
            $dateToNorm   = $this->normalizeAuditDate($dateTo);
            if ($dateFromNorm !== null && $dateToNorm !== null && $dateFromNorm > $dateToNorm) {
                [$dateFromNorm, $dateToNorm] = [$dateToNorm, $dateFromNorm];
            }

            if ($dateFromNorm !== null) {
                $where[] = 'DATE(l.created_at) >= :date_from';
                $params[':date_from'] = $dateFromNorm;
            }
            if ($dateToNorm !== null) {
                $where[] = 'DATE(l.created_at) <= :date_to';
                $params[':date_to'] = $dateToNorm;
            }

            if ($actionFilter !== '' && strcasecmp($actionFilter, 'all') !== 0) {
                $where[] = 'l.action = :action_filter';
                $params[':action_filter'] = $actionFilter;
            }

            if ($tableFilter !== '') {
                $where[] = 'l.table_name = :table_filter';
                $params[':table_filter'] = $tableFilter;
            }

            if ($search !== '') {
                $where[] = '(
                    l.action LIKE :search
                    OR l.table_name LIKE :search
                    OR l.details LIKE :search
                    OR CAST(l.record_id AS CHAR) LIKE :search
                    OR CAST(l.user_id AS CHAR) LIKE :search
                    OR CAST(l.created_at AS CHAR) LIKE :search
                    OR DATE_FORMAT(l.created_at, \'%Y-%m-%d\') LIKE :search
                    OR e.empid LIKE :search
                    OR e.firstname LIKE :search
                    OR e.lastname LIKE :search
                    OR CONCAT_WS(\' \', e.firstname, e.middlename, e.lastname) LIKE :search
                )';
                $params[':search'] = '%' . $search . '%';
            }

            $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

            $fromJoin = 'FROM tbl_logs l
                         LEFT JOIN tbl_user_access ua ON l.user_id = ua.access_id
                         LEFT JOIN db_appraisal.tbl_employeelist e ON ua.employee_id = e.id';

            $filteredSql = "SELECT COUNT(*) {$fromJoin} {$whereSql}";
            $stmt = $conn->prepare($filteredSql);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
            $stmt->execute();
            $filtered = (int)$stmt->fetchColumn();

            $dataSql = "SELECT l.log_id, l.user_id, l.action, l.table_name, l.record_id, l.details, l.created_at,
                               NULLIF(TRIM(CONCAT_WS(' ', e.firstname, e.middlename, e.lastname)), '') AS user_name
                          {$fromJoin}
                          {$whereSql}
                          ORDER BY l.created_at DESC, l.log_id DESC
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