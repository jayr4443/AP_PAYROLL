<?php
require_once 'core/Response.php';
require_once 'core/AccessControl.php';
require_once 'models/UserAccess.php';
require_once 'models/AuditLogs.php';
require_once 'models/Notification.php';

class UserAccessController
{
    private $userAccess;
    private $auditLogs;
    private Notification $notif;

    public function __construct()
    {
        $this->userAccess = new UserAccess();
        $this->auditLogs  = new AuditLogs();
        $this->notif      = new Notification();
    }

    public function getAll($post)
    {
        $draw   = $post['draw'] ?? 1;
        $start  = $post['start'] ?? 0;
        $length = $post['length'] ?? 10;
        $statusFilter = $this->normalizeListStatus($post['status_filter'] ?? 'all');
        $search = trim((string)($post['search']['value'] ?? ''));

        $result = $this->userAccess->getAll($start, $length, $search, $statusFilter);
        if ($result === false) {
            Response::error('Failed to fetch user access records.');
        }

        Response::json([
            'draw' => (int)$draw,
            'recordsTotal' => $result['totalRecords'],
            'recordsFiltered' => $result['filteredRecords'],
            'data' => $result['data'],
        ]);
    }

    public function getRoles()
    {
        $roles = new UserRole();
        Response::json([
            'status' => 'success',
            'data' => $roles->getActiveRoles(),
        ]);
    }

    public function searchEmployees($post)
    {
        $keyword = trim((string)($post['keyword'] ?? ''));
        if ($keyword === '') {
            Response::json(['status' => 'success', 'data' => []]);
        }

        $result = $this->userAccess->searchEmployees($keyword);
        if ($result === false) {
            Response::error('Failed to search employees.');
        }

        Response::json(['status' => 'success', 'data' => $result]);
    }

    public function save($post)
    {
        $employeeId = (int)($post['employee_id'] ?? 0);
        $accessLevel = AccessControl::normalizeAccessLevel($post['access_level'] ?? null);
        $accessStatus = $this->normalizeStatus($post['access_status'] ?? '1');
        $deptId = (int)($post['deptid'] ?? 0);
        $posId = (int)($post['posid'] ?? 0);

        if ($employeeId <= 0) {
            Response::error('Please select an employee first.');
        }

        if ($accessLevel === null) {
            Response::error('Please choose a valid access level.');
        }

        if (!AccessControl::isEligibleByOrg($deptId, $posId)) {
            Response::error('Only the approved departments and positions can be assigned access.');
        }

        $actorEmployeeId = (int)($_SESSION['user']['employee_id'] ?? 0);
        $ok = $this->userAccess->save([
            'employee_id' => $employeeId,
            'access_level' => $accessLevel,
            'access_status' => $accessStatus,
            'assigned_by_employee_id' => $actorEmployeeId,
            'updated_by_employee_id' => $actorEmployeeId,
        ]);

        if (!$ok) {
            Response::error('Failed to save access assignment.');
        }

        $label       = AccessControl::getAccessLevelLabel($accessLevel);
        $statusLabel = $accessStatus === 1 ? 'Active' : 'Inactive';
        $actorEmpId  = (int)($_SESSION['user']['employee_id'] ?? 0);

        $this->auditLogs->insert(
            'Update',
            'tbl_user_access',
            null,
            "Access set for employee #{$employeeId}: {$label} ({$statusLabel})"
        );

        $this->notif->notifyPrivilegedActor(
            $actorEmpId,
            $_SESSION['user']['access_level'] ?? null,
            'access_updated',
            'User Access Saved',
            "You assigned {$label} ({$statusLabel}) access to employee #{$employeeId}."
        );

        // Notify the affected employee (if different from actor)
        if ($employeeId !== $actorEmpId) {
            $this->notif->create(
                $employeeId,
                'access_updated',
                'Your Access Was Updated',
                "Your system access has been set to {$label} ({$statusLabel})."
            );
        }

        Response::success('User access saved successfully.');
    }

    private function normalizeListStatus($value): string
    {
        $raw = strtolower(trim((string)$value));
        if (in_array($raw, ['1', 'active'], true)) {
            return 'active';
        }
        if (in_array($raw, ['0', 'inactive'], true)) {
            return 'inactive';
        }
        return 'all';
    }

    private function normalizeStatus($value): int
    {
        $raw = strtoupper(trim((string)$value));
        return in_array($raw, ['1', 'ACTIVE'], true) ? 1 : 0;
    }
}
?>
