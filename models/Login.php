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

        // ── 1. LDAP authentication ───────────────────────────────────────────
        if (!function_exists('ldap_connect')) {
            return ['status' => 'error', 'message' => 'LDAP extension is not enabled on the server.'];
        }

        $ldap = @ldap_connect('CBKHIAD.cbkhi.group.local');
        if (!$ldap) {
            return ['status' => 'error', 'message' => 'Unable to connect to LDAP server.'];
        }

        ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);

        $bound = @ldap_bind($ldap, $username . '@cbkhi.group.local', $password);

        if (!$bound) {
            $error = ldap_error($ldap);
            @ldap_unbind($ldap);

            if (stripos($error, 'Invalid Credentials') !== false) {
                return ['status' => 'error', 'message' => 'Incorrect username or password.'];
            }

            return ['status' => 'error', 'message' => 'LDAP bind failed: ' . $error];
        }

        // ── 2. Fetch email from LDAP ─────────────────────────────────────────
        $safeUsername = preg_replace('/[^A-Z0-9._-]/i', '', $username);
        $search = @ldap_search(
            $ldap,
            'DC=cbkhi,DC=group,DC=local',
            '(sAMAccountName=' . $safeUsername . ')',
            ['mail', 'sAMAccountName']
        );

        if (!$search) {
            $error = ldap_error($ldap);
            @ldap_unbind($ldap);
            return ['status' => 'error', 'message' => 'LDAP search failed: ' . $error];
        }

        $entries = @ldap_get_entries($ldap, $search);
        @ldap_unbind($ldap);

        if (($entries['count'] ?? 0) < 1) {
            return ['status' => 'error', 'message' => 'User authenticated but not found in LDAP directory.'];
        }

        $ldapUsername = (string)($entries[0]['samaccountname'][0] ?? $username);
        $ldapEmail    = trim((string)($entries[0]['mail'][0] ?? ''));

        if ($ldapEmail === '') {
            return ['status' => 'error', 'message' => 'LDAP account has no email address mapped.'];
        }

        // ── 3. Look up employee in PMS database ──────────────────────────────
        try {
            $conn2 = $this->connect2();
            $stmt  = $conn2->prepare(
                "SELECT e.id, e.empid, e.firstname, e.middlename, e.lastname,
                        e.deptid, e.posid, d.department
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
            return ['status' => 'error', 'message' => 'No employee record found for your account email (' . $ldapEmail . ').'];
        }

        // ── 4. Check User Access maintenance ────────────────────────────────
        // Access is granted solely by tbl_user_access — no department/position
        // whitelist is applied here. If a record exists and is active, the user
        // may log in with the level that was assigned in the maintenance screen.
        $userAccess     = new UserAccess();
        $assignedAccess = $userAccess->getByEmployeeId((int)($employee['id'] ?? 0));

        if (empty($assignedAccess)) {
            return [
                'status'  => 'error',
                'message' => 'No access record found for employee_id=' . (int)($employee['id'] ?? 0) . ' (email: ' . $ldapEmail . '). Please contact the administrator.',
            ];
        }

        if ((int)($assignedAccess['access_status'] ?? 0) !== 1) {
            return [
                'status'  => 'error',
                'message' => 'Your account access has been deactivated. Please contact the administrator.',
            ];
        }

        $accessLevel = AccessControl::normalizeAccessLevel($assignedAccess['access_level'] ?? null);

        if ($accessLevel === null) {
            return [
                'status'  => 'error',
                'message' => 'Your assigned access level is not recognized. Please contact the administrator.',
            ];
        }

        // ── 5. Build session payload ─────────────────────────────────────────
        $fullname = trim(implode(' ', array_filter([
            $employee['firstname'] ?? '',
            !empty($employee['middlename']) ? strtoupper(substr((string)$employee['middlename'], 0, 1)) . '.' : '',
            $employee['lastname'] ?? '',
        ])));

        $rolesData = $this->loadRoles((string)($employee['empid'] ?? ''));

        $payload = [
            'username'           => $ldapUsername,
            'email'              => $ldapEmail,
            'fullname'           => $fullname,
            'firstname'          => $employee['firstname'] ?? '',
            'lastname'           => $employee['lastname'] ?? '',
            'access_id'          => (int)($assignedAccess['access_id'] ?? 0),
            'employee_id'        => (int)($employee['id'] ?? 0),
            'empcomid'           => $employee['empid'] ?? '',
            'deptid'             => (int)($employee['deptid'] ?? 0),
            'posid'              => (int)($employee['posid'] ?? 0),
            'department'         => $employee['department'] ?? '',
            'role_id'            => $rolesData['role_id'],
            'roles'              => $rolesData['roles'],
            'access_level'       => $accessLevel,
            'access_level_label' => AccessControl::getAccessLevelLabel($accessLevel),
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
