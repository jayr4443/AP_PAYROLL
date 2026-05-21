<?php
require_once 'core/Database.php';
require_once 'core/AccessControl.php';
require_once __DIR__ . '/../core/LdapSettings.php';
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

        $ldap = @ldap_connect(LdapSettings::host());
        if (!$ldap) {
            return ['status' => 'error', 'message' => 'Unable to connect to LDAP server.'];
        }

        ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);

        $bound = @ldap_bind($ldap, LdapSettings::interactiveBindDn($username), $password);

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
            LdapSettings::baseDn(),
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
            $employee = $this->findEmployeelistRowForLdapUser($conn2, $ldapEmail, $ldapUsername);
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => 'Employee lookup failed: ' . $e->getMessage()];
        }

        if (!$employee) {
            return [
                'status'  => 'error',
                'message' => 'No employee record found for your LDAP account (mail: ' . $ldapEmail . ', username: ' . $ldapUsername . '). '
                    . 'Your PMS row must match LDAP mail or employee ID.',
            ];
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

        // ── 4b. Keep PMS email aligned with LDAP (used by payroll notification recipients, etc.) ──
        try {
            $connSync = $this->connect2();
            $syncStmt = $connSync->prepare(
                'UPDATE tbl_employeelist SET email = :mail WHERE id = :id'
            );
            $syncStmt->execute([
                'mail' => $ldapEmail,
                'id'   => (int)($employee['id'] ?? 0),
            ]);
        } catch (Throwable $e) {
            error_log('[Login::authenticate] LDAP→PMS email sync failed: ' . $e->getMessage());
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

        if (!empty($_SESSION['post_login_redirect']) && is_string($_SESSION['post_login_redirect'])) {
            $payload['redirect'] = $_SESSION['post_login_redirect'];
            unset($_SESSION['post_login_redirect']);
        } else {
            $landingController   = AccessControl::getLandingController($payload);
            $payload['redirect'] = 'index.php?controller=' . $landingController;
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

    /**
     * Resolve tbl_employeelist row for this LDAP user: match mailbox first, then empid ≈ sAMAccountName.
     *
     * @return array<string,mixed>|null
     */
    private function findEmployeelistRowForLdapUser(PDO $conn2, string $ldapEmail, string $ldapUsername): ?array
    {
        $baseSql = 'SELECT e.id, e.empid, e.firstname, e.middlename, e.lastname,
                           e.deptid, e.posid, d.department
                      FROM tbl_employeelist e
                      LEFT JOIN tbl_department d ON d.id = e.deptid';

        $stmt = $conn2->prepare(
            $baseSql . ' WHERE TRIM(LOWER(e.email)) = TRIM(LOWER(:email)) LIMIT 1'
        );
        $stmt->execute(['email' => $ldapEmail]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }

        $sam = trim($ldapUsername);
        if ($sam === '') {
            return null;
        }

        $stmt = $conn2->prepare(
            $baseSql . ' WHERE TRIM(LOWER(e.empid)) = TRIM(LOWER(:empid)) LIMIT 1'
        );
        $stmt->execute(['empid' => $sam]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }
}
?>
