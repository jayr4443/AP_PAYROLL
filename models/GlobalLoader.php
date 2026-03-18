<?php
require_once 'core/Database.php';

class GlobalLoader extends Database
{
    public function getAllCompanyCodes()
    {
        try {
            $conn = $this->connect();
            $sql = "SELECT code_id AS id, company_code, company_name
                    FROM tbl_company_code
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
                    FROM tbl_gl_accounts
                    WHERE account_status = 1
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
                    FROM tbl_category
                    WHERE category_status = 1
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
            $sql = "SELECT d.department_id AS id, cd.department
                    FROM tbl_department d
                    JOIN db_appraisal.tbl_department cd ON d.central_dept_id = cd.id
                    ORDER BY cd.department ASC";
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
                    FROM tbl_store
                    WHERE store_status = 1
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
