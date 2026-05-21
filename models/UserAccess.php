<?php
require_once 'core/Database.php';
require_once 'core/AccessControl.php';
require_once __DIR__ . '/UserRole.php';

class UserAccess extends Database
{
    private static $schemaEnsured = false;

    public function __construct()
    {
        parent::__construct();
        if (!self::$schemaEnsured) {
            self::$schemaEnsured = true;
            new UserRole();
            $this->ensureTable();
        }
    }

    public function ensureTable(): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS tbl_user_access (
                    access_id INT PRIMARY KEY AUTO_INCREMENT,
                    employee_id INT NOT NULL,
                    access_level INT NULL,
                    access_status TINYINT(1) NOT NULL DEFAULT 1,
                    assigned_by_employee_id INT NULL,
                    updated_by_employee_id INT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_user_access_employee (employee_id),
                    KEY idx_user_access_level (access_level),
                    KEY idx_user_access_status (access_status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $conn = $this->connect();
        $conn->exec($sql);

        try {
            $conn->exec('ALTER TABLE tbl_user_access MODIFY access_level INT NULL');
        } catch (Throwable $e) {
            // Table may already match or lack permission; ignore
        }
    }

    public function getByEmployeeId(int $employeeId): ?array
    {
        if ($employeeId <= 0) {
            return null;
        }

        $stmt = $this->connect()->prepare(
            "SELECT access_id, employee_id, access_level, access_status, assigned_by_employee_id, updated_by_employee_id, created_at, updated_at
               FROM tbl_user_access
              WHERE employee_id = :employee_id
              LIMIT 1"
        );
        $stmt->execute(['employee_id' => $employeeId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function getAll($start, $length, $search = '', $statusFilter = 'all')
    {
        try {
            $conn = $this->connect();
            $departmentIds = implode(',', AccessControl::getAllowedDepartmentIds());
            $positionIds = implode(',', AccessControl::getAllowedPositionIds());

            $baseFrom = "FROM vw_user_access_profile v
                         WHERE v.deptid IN ({$departmentIds})
                           AND v.posid IN ({$positionIds})";

            $params = [];

            if ($statusFilter === 'active') {
                $baseFrom .= " AND v.access_status = :status_filter";
                $params[':status_filter'] = 1;
            } elseif ($statusFilter === 'inactive') {
                $baseFrom .= " AND v.access_status = :status_filter";
                $params[':status_filter'] = 0;
            }

            if ($search !== '') {
                $baseFrom .= " AND (
                    v.empid LIKE :search
                    OR v.firstname LIKE :search
                    OR v.middlename LIKE :search
                    OR v.lastname LIKE :search
                    OR v.department LIKE :search
                    OR v.email LIKE :search
                    OR v.access_level LIKE :search
                )";
                $params[':search'] = '%' . $search . '%';
            }

            $totalStmt = $conn->query("SELECT COUNT(*) FROM tbl_user_access");
            $total = (int)$totalStmt->fetchColumn();

            $filteredStmt = $conn->prepare("SELECT COUNT(*) {$baseFrom}");
            foreach ($params as $key => $value) {
                $type = ($key === ':status_filter') ? PDO::PARAM_INT : PDO::PARAM_STR;
                $filteredStmt->bindValue($key, $value, $type);
            }
            $filteredStmt->execute();
            $filtered = (int)$filteredStmt->fetchColumn();

            $dataSql = "SELECT v.access_id,
                               v.employee_id,
                               v.access_level,
                               v.access_status,
                               v.created_at,
                               v.updated_at,
                               v.empid,
                               v.firstname,
                               v.middlename,
                               v.lastname,
                               v.email,
                               v.deptid,
                               v.posid,
                               v.department
                          {$baseFrom}
                          ORDER BY v.updated_at DESC, v.access_id DESC
                          LIMIT :start, :length";

            $stmt = $conn->prepare($dataSql);
            foreach ($params as $key => $value) {
                $type = ($key === ':status_filter') ? PDO::PARAM_INT : PDO::PARAM_STR;
                $stmt->bindValue($key, $value, $type);
            }
            $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
            $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as &$row) {
                $row['access_level_label'] = AccessControl::getAccessLevelLabel($row['access_level'] ?? null);
            }

            return [
                'totalRecords' => $total,
                'filteredRecords' => $filtered,
                'data' => $rows,
            ];
        } catch (Throwable $e) {
            error_log('[UserAccess::getAll] ' . $e->getMessage());
            return false;
        }
    }

    public function searchEmployees(string $keyword, int $limit = 15)
    {
        try {
            $search = trim($keyword);
            if ($search === '') {
                return [];
            }

            $conn = $this->connect();
            $departmentIds = implode(',', AccessControl::getAllowedDepartmentIds());
            $positionIds = implode(',', AccessControl::getAllowedPositionIds());

            $sql = "SELECT e.id,
                           e.empid,
                           e.firstname,
                           e.middlename,
                           e.lastname,
                           e.email,
                           e.deptid,
                           e.posid,
                           d.department,
                           ua.access_id,
                           ua.access_level,
                           ua.access_status
                      FROM db_appraisal.tbl_employeelist e
                      LEFT JOIN db_appraisal.tbl_department d ON d.id = e.deptid
                      LEFT JOIN tbl_user_access ua ON ua.employee_id = e.id
                     WHERE e.deptid IN ({$departmentIds})
                       AND e.posid IN ({$positionIds})
                       AND (
                           e.empid LIKE :search
                           OR e.firstname LIKE :search
                           OR e.middlename LIKE :search
                           OR e.lastname LIKE :search
                           OR CONCAT_WS(' ', e.firstname, e.middlename, e.lastname) LIKE :search
                           OR e.email LIKE :search
                       )
                     ORDER BY e.lastname ASC, e.firstname ASC
                     LIMIT :limit";

            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':search', '%' . $search . '%', PDO::PARAM_STR);
            $stmt->bindValue(':limit', max(1, min(25, $limit)), PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as &$row) {
                $row['full_name'] = trim(implode(' ', array_filter([
                    $row['firstname'] ?? '',
                    $row['middlename'] ?? '',
                    $row['lastname'] ?? '',
                ])));
                $row['access_level_label'] = AccessControl::getAccessLevelLabel($row['access_level'] ?? null);
            }

            return $rows;
        } catch (Throwable $e) {
            error_log('[UserAccess::searchEmployees] ' . $e->getMessage());
            return false;
        }
    }

    public function save(array $data): bool
    {
        try {
            $conn = $this->connect();
            $sql = "INSERT INTO tbl_user_access (
                        employee_id,
                        access_level,
                        access_status,
                        assigned_by_employee_id,
                        updated_by_employee_id
                    ) VALUES (
                        :employee_id,
                        :access_level,
                        :access_status,
                        :assigned_by_employee_id,
                        :updated_by_employee_id
                    )
                    ON DUPLICATE KEY UPDATE
                        access_level = VALUES(access_level),
                        access_status = VALUES(access_status),
                        updated_by_employee_id = VALUES(updated_by_employee_id)";

            $stmt = $conn->prepare($sql);
            return $stmt->execute([
                'employee_id' => (int)$data['employee_id'],
                'access_level' => (int)$data['access_level'],
                'access_status' => (int)$data['access_status'],
                'assigned_by_employee_id' => !empty($data['assigned_by_employee_id']) ? (int)$data['assigned_by_employee_id'] : null,
                'updated_by_employee_id' => !empty($data['updated_by_employee_id']) ? (int)$data['updated_by_employee_id'] : null,
            ]);
        } catch (Throwable $e) {
            error_log('[UserAccess::save] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Active Accounting (generate) assignees with a usable email — for payroll upload notifications.
     *
     * Names come from PMS (`tbl_employeelist`). Mail uses `tbl_employeelist.email`, which is refreshed
     * from LDAP on each successful login (see `Login::authenticate`) — same source as interactive login,
     * without a separate directory bind when sending mail.
     *
     * @return list<array{email:string,name:string}>
     */
    public function getActiveAccountingNotificationRecipients(): array
    {
        try {
            $conn = $this->connect();
            $level = AccessControl::ROLE_ACCOUNTING;

            $sql = "SELECT e.empid,
                           e.email,
                           e.firstname,
                           e.middlename,
                           e.lastname
                      FROM tbl_user_access ua
                      INNER JOIN db_appraisal.tbl_employeelist e ON e.id = ua.employee_id
                     WHERE ua.access_level = :level
                       AND ua.access_status = 1
                       AND e.email IS NOT NULL
                       AND TRIM(e.email) <> ''";

            $stmt = $conn->prepare($sql);
            $stmt->execute(['level' => $level]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $out = [];
            $seen = [];
            foreach ($rows as $row) {
                $emailRaw = trim((string)($row['email'] ?? ''));
                if ($emailRaw === '' || !filter_var($emailRaw, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $emailKey = strtolower($emailRaw);
                if (isset($seen[$emailKey])) {
                    continue;
                }
                $seen[$emailKey] = true;

                $name = trim(implode(' ', array_filter([
                    $row['firstname'] ?? '',
                    $row['middlename'] ?? '',
                    $row['lastname'] ?? '',
                ])));
                if ($name === '') {
                    $name = $emailRaw;
                }

                $out[] = ['email' => $emailRaw, 'name' => $name];
            }

            return $out;
        } catch (Throwable $e) {
            error_log('[UserAccess::getActiveAccountingNotificationRecipients] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Returns email addresses for all active Super Admin (role_id 1) and Admin (2) users.
     * Used as CC recipients when sending payroll upload notifications.
     *
     * Uses `tbl_employeelist.email` (kept in sync with LDAP on login — see `Login::authenticate`).
     *
     * @return string[]  Plain email strings ready for Mailer::sendMail() $cc param
     */
    public function getActiveAdminCcEmails(): array
    {
        try {
            $conn = $this->connect();
            $sql  = "SELECT DISTINCT TRIM(e.email) AS email
                       FROM tbl_user_access ua
                       INNER JOIN db_appraisal.tbl_employeelist e ON e.id = ua.employee_id
                      WHERE ua.access_level IN (
                              :super_admin,
                              :admin
                            )
                        AND ua.access_status = 1
                        AND e.email IS NOT NULL
                        AND TRIM(e.email) <> ''";

            $stmt = $conn->prepare($sql);
            $stmt->execute([
                'super_admin' => AccessControl::ROLE_SUPER_ADMIN,
                'admin'       => AccessControl::ROLE_ADMIN,
            ]);

            return array_values(array_filter(
                array_map('trim', $stmt->fetchAll(PDO::FETCH_COLUMN)),
                fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false
            ));
        } catch (Throwable $e) {
            error_log('[UserAccess::getActiveAdminCcEmails] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Returns employee_id values for all active accounting users.
     * Used by the notification system to send in-app alerts on payroll upload.
     *
     * @return int[]
     */
    public function getActiveAccountingEmployeeIds(): array
    {
        try {
            $sql  = "SELECT employee_id FROM tbl_user_access
                     WHERE access_level = :level AND access_status = 1";
            $stmt = $this->connect()->prepare($sql);
            $stmt->execute(['level' => AccessControl::ROLE_ACCOUNTING]);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {
            error_log('[UserAccess::getActiveAccountingEmployeeIds] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Active users whose access_level is in $levels (e.g. Super Admin + Admin).
     *
     * @param int[] $levels
     * @return int[]
     */
    public function getActiveEmployeeIdsByAccessLevels(array $levels): array
    {
        $levels = array_values(array_unique(array_filter(array_map('intval', $levels))));
        if ($levels === []) {
            return [];
        }

        try {
            $placeholders = implode(',', array_fill(0, count($levels), '?'));
            $sql          = "SELECT employee_id FROM tbl_user_access
                             WHERE access_status = 1 AND access_level IN ({$placeholders})";
            $stmt = $this->connect()->prepare($sql);
            $stmt->execute($levels);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {
            error_log('[UserAccess::getActiveEmployeeIdsByAccessLevels] ' . $e->getMessage());
            return [];
        }
    }
}
?>
