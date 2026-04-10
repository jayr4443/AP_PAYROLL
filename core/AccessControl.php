<?php
class AccessControl
{
    /** 0 = Super Admin — full access including User Access and Audit Trail. */
    public const ACCESS_ALL = 0;
    /** 1 = Admin — master data, payroll upload, reports & accrual. Excludes User Access and Audit Trail. */
    public const ACCESS_ADMIN = 1;
    /** 2 = Payroll — upload only. */
    public const ACCESS_UPLOAD = 2;
    /** 3 = Accounting — generate reports and accrual. */
    public const ACCESS_GENERATE = 3;

    private const VALID_LEVELS = [self::ACCESS_ALL, self::ACCESS_ADMIN, self::ACCESS_UPLOAD, self::ACCESS_GENERATE];

    private const ALLOWED_DEPARTMENT_IDS = [64, 1, 14, 22, 65];
    private const ALLOWED_POSITION_IDS = [317, 318, 106, 5, 6, 284, 285, 3, 287, 7];
    private const BOOTSTRAP_ADMIN_DEPARTMENT_IDS = [22, 65];
    private const BOOTSTRAP_ADMIN_POSITION_IDS = [317, 318, 106];

    public static function getAllowedDepartmentIds(): array
    {
        return self::ALLOWED_DEPARTMENT_IDS;
    }

    public static function getAllowedPositionIds(): array
    {
        return self::ALLOWED_POSITION_IDS;
    }

    public static function getAccessLevelOptions(): array
    {
        return [
            self::ACCESS_UPLOAD   => 'Payroll',
            self::ACCESS_GENERATE => 'Accounting',
            self::ACCESS_ADMIN    => 'Admin',
            self::ACCESS_ALL      => 'Super Admin',
        ];
    }

    /**
     * Validates and returns the access level as an int, or null if invalid.
     * Accepts int or numeric string (as PDO returns DB columns as strings).
     *
     * @param mixed $level
     */
    public static function normalizeAccessLevel($level): ?int
    {
        if ($level === null || $level === '') {
            return null;
        }

        $int = (int)$level;
        return in_array($int, self::VALID_LEVELS, true) ? $int : null;
    }

    /** @param mixed $level */
    public static function getAccessLevelLabel($level): string
    {
        $normalized = self::normalizeAccessLevel($level);
        if ($normalized === null) {
            return 'No Access';
        }
        return self::getAccessLevelOptions()[$normalized] ?? 'No Access';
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

    /** @param mixed $assignedLevel */
    public static function resolveAccessLevel(int $departmentId, int $positionId, $assignedLevel, int $assignedStatus = 0): ?int
    {
        if (!self::isEligibleByOrg($departmentId, $positionId)) {
            return null;
        }

        $normalizedAssigned = self::normalizeAccessLevel($assignedLevel);
        if ($assignedStatus === 1 && $normalizedAssigned !== null) {
            return $normalizedAssigned;
        }

        if (self::isBootstrapAdminCandidate($departmentId, $positionId)) {
            return self::ACCESS_ALL;
        }

        return null;
    }

    public static function canAccessController(array $user, string $controller): bool
    {
        $controller = strtolower(trim($controller));
        $accessLevel = self::normalizeAccessLevel($user['access_level'] ?? null);

        if ($controller === '' || $controller === 'login') {
            return true;
        }

        if ($accessLevel === null) {
            return false;
        }

        if (in_array($controller, ['global'], true)) {
            return true;
        }

        if (in_array($controller, ['payrollupload'], true)) {
            return in_array($accessLevel, [self::ACCESS_UPLOAD, self::ACCESS_ADMIN, self::ACCESS_ALL], true);
        }

        if (in_array($controller, ['payrollreport', 'payrollsummary', 'accrual'], true)) {
            return in_array($accessLevel, [self::ACCESS_GENERATE, self::ACCESS_ADMIN, self::ACCESS_ALL], true);
        }

        if (in_array($controller, ['useraccess', 'audittrail'], true)) {
            return $accessLevel === self::ACCESS_ALL;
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
            return in_array($accessLevel, [self::ACCESS_ADMIN, self::ACCESS_ALL], true);
        }

        return $accessLevel === self::ACCESS_ALL;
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
?>
