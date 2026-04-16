<?php
require_once 'core/Database.php';

class PayrollDetails extends Database
{
    public function getBySummaryId(int $summaryId): array
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT pd.*,
                    vw.cost_center,
                    COALESCE(
                        NULLIF(TRIM(vw.department), ''),
                        apd.department,
                        NULLIF(TRIM(pd.department_name), ''),
                        ''
                    ) AS department
               FROM tbl_payroll_details pd
               LEFT JOIN vw_cost_center vw ON vw.cc_id = pd.cc_id
               LEFT JOIN tbl_department pd_dep ON pd_dep.department_id = pd.department_id
               LEFT JOIN db_appraisal.tbl_department apd ON apd.id = pd_dep.central_dept_id
              WHERE pd.summary_id = :sid
              ORDER BY pd.detail_id ASC"
        );
        $stmt->bindValue(':sid', $summaryId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function deleteBySummaryId(int $summaryId): bool
    {
        $conn = $this->connect();
        $stmt = $conn->prepare("DELETE FROM tbl_payroll_details WHERE summary_id = :sid");
        $stmt->bindValue(':sid', $summaryId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount() > 0;
    }
}
