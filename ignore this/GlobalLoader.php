<?php 
require_once 'core/Database.php'; 
class GlobalLoader extends Database
{
    public function getAllCompanyCodes()
    {
        try {
            $conn = $this->connect();

            $sql = "SELECT id, company_code, company_name FROM tbl_companycode WHERE code_status = 'ACTIVE' ORDER BY company_code ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function getAllGlAccounts()
    {
        try {
            $conn = $this->connect();

            $sql = "SELECT id, account_code FROM tbl_gl_account WHERE account_status = 'ACTIVE' ORDER BY account_code ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function getAllAssignments()
    {
        try {
            $conn = $this->connect();

            $sql = "SELECT id, assignment_name FROM tbl_assignment WHERE assignment_status = 'ACTIVE'";
            $stmt = $conn->prepare($sql);
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function getAllCategory()
    {
        try {
            $conn = $this->connect();

            $sql = "SELECT id, name FROM tbl_category WHERE status = 1";
            $stmt = $conn->prepare($sql);
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    public function getAllDepartments()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT * FROM vw_department ORDER BY department ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    public function getAllStores()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT id, store FROM tbl_store ORDER BY store ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }
}
?>