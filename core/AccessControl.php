<?php
class AccessControl
{
    public const ACCESS_UPLOAD = 'upload';
    public const ACCESS_GENERATE = 'generate';
    /** Master data, payroll upload, reports & accrual — not User Access maintenance. */
    public const ACCESS_ADMIN = 'admin';
    /** Full access including User Access maintenance. */
    public const ACCESS_ALL = 'all';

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
            self::ACCESS_UPLOAD => 'Payroll',
            self::ACCESS_GENERATE => 'Accounting',
            self::ACCESS_ADMIN => 'Admin',
            self::ACCESS_ALL => 'Super Admin',
        ];
    }

    public static function normalizeAccessLevel(?string $level): ?string
    {
        $value = strtolower(trim((string)$level));
        if ($value === '') {
            return null;
        }

        $aliases = [
            'upload' => self::ACCESS_UPLOAD,
            'upload_only' => self::ACCESS_UPLOAD,
            'uploader' => self::ACCESS_UPLOAD,
            'payroll' => self::ACCESS_UPLOAD,
            'generate' => self::ACCESS_GENERATE,
            'generation' => self::ACCESS_GENERATE,
            'generate_accrual' => self::ACCESS_GENERATE,
            'generate+accrual' => self::ACCESS_GENERATE,
            'accounting' => self::ACCESS_GENERATE,
            'admin' => self::ACCESS_ADMIN,
            'all' => self::ACCESS_ALL,
            'super_admin' => self::ACCESS_ALL,
            'superadmin' => self::ACCESS_ALL,
            'full' => self::ACCESS_ALL,
            'full_access' => self::ACCESS_ALL,
        ];

        return $aliases[$value] ?? null;
    }

    public static function getAccessLevelLabel(?string $level): string
    {
        $normalized = self::normalizeAccessLevel($level);
        $labels = self::getAccessLevelOptions();
        return $labels[$normalized] ?? 'No Access';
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

    public static function resolveAccessLevel(int $departmentId, int $positionId, ?string $assignedLevel, int $assignedStatus = 0): ?string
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
