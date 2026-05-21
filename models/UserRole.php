<?php

require_once __DIR__ . '/../core/Database.php';

/**
 * Dynamic roles (tbl_user_roles). FK: tbl_user_access.access_level → role_id.
 * Seeded order: 1 Super Admin, 2 Admin, 3 Payroll, 4 Accounting.
 */
class UserRole extends Database
{
    private static $schemaEnsured = false;

    public function __construct()
    {
        parent::__construct();
        if (!self::$schemaEnsured) {
            self::$schemaEnsured = true;
            $this->ensureTable();
        }
    }

    private function ensureTable(): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS tbl_user_roles (
            role_id INT PRIMARY KEY AUTO_INCREMENT,
            role_name VARCHAR(50) NOT NULL,
            role_status TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $this->connect()->exec($sql);
        $this->seedDefaults();
    }

    private function seedDefaults(): void
    {
        try {
            $conn = $this->connect();
            $count = (int)$conn->query('SELECT COUNT(*) FROM tbl_user_roles')->fetchColumn();
            if ($count > 0) {
                return;
            }
            $stmt = $conn->prepare('INSERT INTO tbl_user_roles (role_name, role_status) VALUES (?, 1)');
            foreach (['Super Admin', 'Admin', 'Payroll', 'Accounting'] as $name) {
                $stmt->execute([$name]);
            }
        } catch (Throwable $e) {
            error_log('[UserRole::seedDefaults] ' . $e->getMessage());
        }
    }

    /** @return list<array{role_id:int,role_name:string}> */
    public function getActiveRoles(): array
    {
        try {
            $stmt = $this->connect()->query(
                'SELECT role_id, role_name FROM vw_user_roles_active ORDER BY role_id ASC'
            );
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$row) {
                $row['role_id'] = (int)$row['role_id'];
            }
            unset($row);
            return $rows;
        } catch (Throwable $e) {
            error_log('[UserRole::getActiveRoles] ' . $e->getMessage());
            return [];
        }
    }

    public function isValidActiveRoleId(int $roleId): bool
    {
        if ($roleId <= 0) {
            return false;
        }
        try {
            $stmt = $this->connect()->prepare(
                'SELECT 1 FROM vw_user_roles_active WHERE role_id = ?'
            );
            $stmt->execute([$roleId]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Label for any role_id (even if role_status = 0), for display/history. */
    public function getRoleNameById(int $roleId): ?string
    {
        if ($roleId <= 0) {
            return null;
        }
        try {
            $stmt = $this->connect()->prepare('SELECT role_name FROM tbl_user_roles WHERE role_id = ?');
            $stmt->execute([$roleId]);
            $name = $stmt->fetchColumn();
            return $name !== false ? (string)$name : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}
