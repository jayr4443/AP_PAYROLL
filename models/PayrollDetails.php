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
                    vw.department
               FROM tbl_payroll_details pd
               LEFT JOIN vw_cost_center_details vw ON vw.cc_id = pd.cc_id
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
