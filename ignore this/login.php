<?php
require_once '../core/Database.php';
require_once '../core/Response.php';

class Login extends Database
{

    public function __construct()
    {
        // Empty constructor - prevents PHP from using login() as constructor
    }

    public function login($data)
    {
        $username = $data['username'] ?? '';
        $password = $data['password'] ?? '';

        try {
            // -------------------------------
            // Step 1: LDAP Authentication
            // -------------------------------
            $adServer = "CBKHIAD.cbkhi.group.local";
            $ldap = ldap_connect($adServer);
            ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
            ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);

            $ldaprdn = $username . '@cbkhi.group.local';
            $bind = @ldap_bind($ldap, $ldaprdn, $password);

            if (!$bind) {
                $ldapError = ldap_error($ldap);
                if (stripos($ldapError, "Invalid Credentials") !== false) {
                    Response::error("Incorrect password.");
                }
                Response::error("LDAP Error: " . $ldapError);
            }

            // -------------------------------
            // Step 2: LDAP Search to get email
            // -------------------------------
            $baseDn = "DC=cbkhi,dc=group,DC=local";
            $filter = "(sAMAccountName=$username)";
            $attributes = ["mail", "sAMAccountName"];

            $search = @ldap_search($ldap, $baseDn, $filter, $attributes);
            if (!$search) {
                $ldapError = ldap_error($ldap);
                @ldap_close($ldap);
                Response::error("LDAP Search Error: " . $ldapError);
            }

            $entries = @ldap_get_entries($ldap, $search);
            if ($entries['count'] == 0) {
                @ldap_close($ldap);
                Response::error("Username does not exist in LDAP.");
            }

            $ldapUsername = $entries[0]["samaccountname"][0] ?? $username;
            $ldapEmail = $entries[0]["mail"][0] ?? null;

            if (!$ldapEmail) {
                @ldap_close($ldap);
                Response::error("LDAP account found but email is missing.");
            }

            @ldap_close($ldap);

            // -------------------------------
            // Step 3: Fetch employee info from PMS DB (db_appraisal)
            // -------------------------------
            $conn2 = $this->connect2();

            $stmt = $conn2->prepare("
                SELECT e.empid, e.firstname, e.lastname, e.middlename, d.department
                FROM tbl_employeelist e
                LEFT JOIN tbl_department d ON d.id = e.deptid
                WHERE e.email = :email
            ");
            $stmt->execute(['email' => $ldapEmail]);
            $employee = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$employee) {
                Response::error("Employee not found in PMS database. Email: " . $ldapEmail);
            }

            // Build full name
            $fullname = $employee['firstname'];
            if (!empty($employee['middlename'])) {
                $fullname .= ' ' . strtoupper(substr($employee['middlename'], 0, 1)) . '.';
            }
            $fullname .= ' ' . $employee['lastname'];

            // -------------------------------
            // Step 4: Get roles from PMS DB (cbkhi_payroll)
            // -------------------------------
            $conn = $this->connect();

            $stmtRole = $conn->prepare("
                SELECT r.role_id, r.roles
                FROM mst_employee r
                WHERE r.employee_id = :empid
            ");
            $stmtRole->execute(['empid' => $employee['empid']]);
            $rolesRaw = $stmtRole->fetchAll(PDO::FETCH_ASSOC);

            $roles = [];
            $role_id = null; // move role_id outside
            foreach ($rolesRaw as $r) {
                $role_id = $r['role_id']; // take the first role_id (or overwrite if multiple)
                $roleList = explode('|', $r['roles']);
                foreach ($roleList as $roleName) {
                    $roles[] = trim($roleName);
                }
            }

            // -------------------------------
            // Step 5: Return combined data
            // -------------------------------
            Response::success("Login successful", [
                "username" => $ldapUsername,
                "email" => $ldapEmail,
                "fullname" => $fullname,
                "empcomid" => $employee['empid'],  // renamed
                "role_id" => $role_id,             // moved outside
                "department" => $employee['department'],
                "roles" => $roles                   // array of role names
            ]);

        } catch (Exception $e) {
            Response::error("System Exception: " . $e->getMessage());
        }
    }
}
