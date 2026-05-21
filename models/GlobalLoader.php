<?php
require_once 'core/Database.php';

class GlobalLoader extends Database
{
    public function getAllCompanyCodes()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT code_id AS id, company_code, company_name
                    FROM vw_company_codes
                    WHERE code_status = 1
                    ORDER BY company_code ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[GlobalLoader::getAllCompanyCodes] ' . $e->getMessage());
            return [];
        }
    }

    public function getAllGlAccounts()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT account_id AS id, account_number AS account_code
                    FROM vw_gl_accounts_active
                    ORDER BY account_number ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[GlobalLoader::getAllGlAccounts] ' . $e->getMessage());
            return [];
        }
    }

    public function getAllAssignments()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT assignment_id AS id, assignment_name
                    FROM tbl_assignment
                    ORDER BY assignment_name ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[GlobalLoader::getAllAssignments] ' . $e->getMessage());
            return [];
        }
    }

    public function getAllCategory()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT category_id AS id, category_name AS name
                    FROM vw_category_active
                    ORDER BY category_name ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[GlobalLoader::getAllCategory] ' . $e->getMessage());
            return [];
        }
    }

    public function getAllDepartments()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT department_id AS id, department_name AS department
                    FROM vw_department_unified
                    ORDER BY department_name ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[GlobalLoader::getAllDepartments] ' . $e->getMessage());
            return [];
        }
    }

    public function getAllStores()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT store_id AS id, store_name AS store
                    FROM vw_store_active
                    ORDER BY store_name ASC";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[GlobalLoader::getAllStores] ' . $e->getMessage());
            return [];
        }
    }
}
?>
