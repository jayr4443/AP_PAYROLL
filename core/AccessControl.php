<?php

require_once __DIR__ . '/../models/UserRole.php';

/**
 * Authorization uses tbl_user_roles.role_id. Seeded defaults:
 * 1 Super Admin, 2 Admin, 3 Payroll, 4 Accounting.
 *
 * Legacy constant aliases (ACCESS_*) map to the same role_id values for backward compatibility.
 */
class AccessControl
{
    public const ROLE_SUPER_ADMIN = 1;
    public const ROLE_ADMIN       = 2;
    public const ROLE_PAYROLL     = 3;
    public const ROLE_ACCOUNTING  = 4;

    /** @deprecated Use ROLE_SUPER_ADMIN */
    public const ACCESS_ALL = self::ROLE_SUPER_ADMIN;
    /** @deprecated Use ROLE_ADMIN */
    public const ACCESS_ADMIN = self::ROLE_ADMIN;
    /** @deprecated Use ROLE_PAYROLL */
    public const ACCESS_UPLOAD = self::ROLE_PAYROLL;
    /** @deprecated Use ROLE_ACCOUNTING */
    public const ACCESS_GENERATE = self::ROLE_ACCOUNTING;

    private const ALLOWED_DEPARTMENT_IDS = [64, 1, 14, 22, 65];
    private const ALLOWED_POSITION_IDS = [317, 318, 106, 5, 6, 284, 285, 3, 287, 7];
    private const BOOTSTRAP_ADMIN_DEPARTMENT_IDS = [22, 65];
    private const BOOTSTRAP_ADMIN_POSITION_IDS = [317, 318, 106];

    private static ?UserRole $roleModel = null;

    private static function roles(): UserRole
    {
        if (self::$roleModel === null) {
            self::$roleModel = new UserRole();
        }
        return self::$roleModel;
    }

    public static function getAllowedDepartmentIds(): array
    {
        return self::ALLOWED_DEPARTMENT_IDS;
    }

    public static function getAllowedPositionIds(): array
    {
        return self::ALLOWED_POSITION_IDS;
    }

    public static function isEligibleByOrg(int $departmentId, int $positionId): bool
    {
        return in_array($departmentId, self::ALLOWED_DEPARTMENT_IDS, true)
            && in_array($positionId, self::ALLOWED_POSITION_IDS, true);
    }

    public static function isBootstrapAdminCandidate(int $departmentId, int $positionId): bool
    {
        return in_array($departmentId, self::BOOTSTRAP_ADMIN_DEPARTMENT_IDS, true)
            && in_array($positionId, self::BOOTSTRAP_ADMIN_POSITION_IDS, true);
    }

    /**
     * Resolve access for assignment flows (dept/pos whitelist + optional bootstrap Super Admin).
     *
     * @param mixed $assignedLevel
     */
    public static function resolveAssignedAccessLevel(int $departmentId, int $positionId, $assignedLevel, int $assignedStatus = 0): ?int
    {
        if (!self::isEligibleByOrg($departmentId, $positionId)) {
            return null;
        }

        $normalizedAssigned = self::normalizeAccessLevel($assignedLevel);
        if ($assignedStatus === 1 && $normalizedAssigned !== null) {
            return $normalizedAssigned;
        }

        if (self::isBootstrapAdminCandidate($departmentId, $positionId)) {
            return self::ROLE_SUPER_ADMIN;
        }

        return null;
    }

    public static function normalizeAccessLevel($level): ?int
    {
        if ($level === null || $level === '') {
            return null;
        }
        $id = (int)$level;
        return self::roles()->isValidActiveRoleId($id) ? $id : null;
    }

    /** @param mixed $level */
    public static function getAccessLevelLabel($level): string
    {
        if ($level === null || $level === '') {
            return 'No Access';
        }
        $id = (int)$level;
        $name = self::roles()->getRoleNameById($id);
        return $name !== null ? $name : 'No Access';
    }

    /**
     * @return list<array{value:int,label:string}>
     */
    public static function getAccessLevelOptions(): array
    {
        $out = [];
        foreach (self::roles()->getActiveRoles() as $r) {
            $out[] = [
                'value' => (int)$r['role_id'],
                'label' => (string)$r['role_name'],
            ];
        }
        return $out;
    }

    /** Preview register data only; GL export / combined download need accounting or admin. */
    public static function canExportPayrollReport(array $user): bool
    {
        $lvl = self::normalizeAccessLevel($user['access_level'] ?? null);
        return $lvl !== null && in_array($lvl, [
            self::ROLE_SUPER_ADMIN,
            self::ROLE_ADMIN,
            self::ROLE_ACCOUNTING,
        ], true);
    }

    public static function canAccessController(array $user, string $controller): bool
    {
        $controller = strtolower(trim($controller));

        if ($controller === '' || $controller === 'login') {
            return true;
        }

        $accessLevel = self::normalizeAccessLevel($user['access_level'] ?? null);
        if ($accessLevel === null) {
            return false;
        }

        if ($controller === 'global') {
            return true;
        }

        if ($controller === 'payrollupload') {
            return in_array($accessLevel, [self::ROLE_PAYROLL, self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN], true);
        }

        if ($controller === 'payrollreport' || $controller === 'payrollsummary') {
            return in_array($accessLevel, [
                self::ROLE_PAYROLL,
                self::ROLE_ACCOUNTING,
                self::ROLE_ADMIN,
                self::ROLE_SUPER_ADMIN,
            ], true);
        }

        if ($controller === 'accrual') {
            return in_array($accessLevel, [self::ROLE_ACCOUNTING, self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN], true);
        }

        if (in_array($controller, ['useraccess', 'audittrail'], true)) {
            return $accessLevel === self::ROLE_SUPER_ADMIN;
        }

        if (in_array($controller, [
            'companycode',
            'costcenter',
            'counter',
            'profitcenter',
            'glaccounts',
            'employeecode',
            'category',
            'categoryitems',
            'store',
        ], true)) {
            return in_array($accessLevel, [self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN], true);
        }

        return $accessLevel === self::ROLE_SUPER_ADMIN;
    }

    public static function getLandingController(array $user): string
    {
        if (self::canAccessController($user, 'payrollupload')) {
            return 'payrollupload';
        }
        if (self::canAccessController($user, 'payrollreport')) {
            return 'payrollreport';
        }
        if (self::canAccessController($user, 'companycode')) {
            return 'companycode';
        }

        return 'login';
    }
}
