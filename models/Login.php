<?php
require_once 'core/Database.php';
require_once 'core/AccessControl.php';
require_once 'models/UserAccess.php';

class Login extends Database
{
    public function authenticate(array $data): array
    {
        $username = trim((string)($data['username'] ?? ''));
        $password = (string)($data['password'] ?? '');

        if ($username === '' || $password === '') {
            return ['status' => 'error', 'message' => 'Username and password are required.'];
        }

        if (!function_exists('ldap_connect')) {
            return ['status' => 'error', 'message' => 'LDAP extension is not enabled on the server.'];
        }

        $ldap = @ldap_connect('CBKHIAD.cbkhi.group.local');
        if (!$ldap) {
            return ['status' => 'error', 'message' => 'Unable to connect to LDAP server.'];
        }

        ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);

        $principal = $username . '@cbkhi.group.local';
        $bound     = @ldap_bind($ldap, $principal, $password);

        if (!$bound) {
            $error = ldap_error($ldap);
            @ldap_unbind($ldap);

            if (stripos($error, 'Invalid Credentials') !== false) {
                return ['status' => 'error', 'message' => 'Incorrect username or password.'];
            }

            return ['status' => 'error', 'message' => 'LDAP bind failed: ' . $error];
        }

        $safeUsername = preg_replace('/[^A-Z0-9._-]/i', '', $username);
        $baseDn       = 'DC=cbkhi,DC=group,DC=local';
        $filter       = '(sAMAccountName=' . $safeUsername . ')';
        $attributes   = ['mail', 'sAMAccountName'];

        $search = @ldap_search($ldap, $baseDn, $filter, $attributes);
        if (!$search) {
            $error = ldap_error($ldap);
            @ldap_unbind($ldap);
            return ['status' => 'error', 'message' => 'LDAP search failed: ' . $error];
        }

        $entries = @ldap_get_entries($ldap, $search);
        @ldap_unbind($ldap);

        if (($entries['count'] ?? 0) < 1) {
            return ['status' => 'error', 'message' => 'User was authenticated but not found in LDAP search results.'];
        }

        $ldapUsername = (string)($entries[0]['samaccountname'][0] ?? $username);
        $ldapEmail    = trim((string)($entries[0]['mail'][0] ?? ''));

        if ($ldapEmail === '') {
            return ['status' => 'error', 'message' => 'LDAP account was found, but no email address is mapped.'];
        }

        try {
            $conn2 = $this->connect2();
            $stmt  = $conn2->prepare(
                "SELECT e.empid,
                        e.id,
                        e.firstname,
                        e.lastname,
                        e.middlename,
                        e.deptid,
                        e.posid,
                        d.department
                   FROM tbl_employeelist e
                   LEFT JOIN tbl_department d ON d.id = e.deptid
                  WHERE e.email = :email
                  LIMIT 1"
            );
            $stmt->execute(['email' => $ldapEmail]);
            $employee = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => 'Employee lookup failed: ' . $e->getMessage()];
        }

        if (!$employee) {
            return ['status' => 'error', 'message' => 'Employee not found in PMS database for email: ' . $ldapEmail];
        }

        $departmentId = (int)($employee['deptid'] ?? 0);
        $positionId = (int)($employee['posid'] ?? 0);
        if (!AccessControl::isEligibleByOrg($departmentId, $positionId)) {
            return [
                'status' => 'error',
                'message' => 'Your department/position is not part of the approved payroll access group.',
            ];
        }

        $userAccess = new UserAccess();
        $assignedAccess = $userAccess->getByEmployeeId((int)($employee['id'] ?? 0));
        $resolvedAccessLevel = AccessControl::resolveAccessLevel(
            $departmentId,
            $positionId,
            $assignedAccess['access_level'] ?? null,
            (int)($assignedAccess['access_status'] ?? 0)
        );

        if ($resolvedAccessLevel === null) {
            return [
                'status' => 'error',
                'message' => 'No payroll system access has been assigned to your account yet. Please contact the administrator.',
            ];
        }

        $fullname = trim(implode(' ', array_filter([
            $employee['firstname'] ?? '',
            !empty($employee['middlename']) ? strtoupper(substr((string)$employee['middlename'], 0, 1)) . '.' : '',
            $employee['lastname'] ?? '',
        ])));

        $rolesData = $this->loadRoles((string)($employee['empid'] ?? ''));

        $payload = [
            'username'   => $ldapUsername,
            'email'      => $ldapEmail,
            'fullname'   => $fullname,
            'employee_id' => (int)($employee['id'] ?? 0),
            'empcomid'   => $employee['empid'] ?? '',
            'deptid'     => $departmentId,
            'posid'      => $positionId,
            'role_id'    => $rolesData['role_id'],
            'department' => $employee['department'] ?? '',
            'roles'      => $rolesData['roles'],
            'access_level' => $resolvedAccessLevel,
            'access_level_label' => AccessControl::getAccessLevelLabel($resolvedAccessLevel),
        ];

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['user'] = $payload;
        }

        return [
            'status'  => 'success',
            'message' => 'Login successful.',
            'data'    => $payload,
        ];
    }

    private function loadRoles(string $employeeId): array
    {
        if ($employeeId === '') {
            return ['role_id' => null, 'roles' => []];
        }

        try {
            $conn = $this->connect();
            $stmt = $conn->prepare(
                "SELECT role_id, roles
                   FROM mst_employee
                  WHERE employee_id = :employee_id"
            );
            $stmt->execute(['employee_id' => $employeeId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return ['role_id' => null, 'roles' => []];
        }

        $roles  = [];
        $roleId = null;

        foreach ($rows as $row) {
            if ($roleId === null && isset($row['role_id'])) {
                $roleId = $row['role_id'];
            }

            foreach (explode('|', (string)($row['roles'] ?? '')) as $roleName) {
                $roleName = trim($roleName);
                if ($roleName !== '') {
                    $roles[] = $roleName;
                }
            }
        }

        return [
            'role_id' => $roleId,
            'roles'   => array_values(array_unique($roles)),
        ];
    }
}
?>
