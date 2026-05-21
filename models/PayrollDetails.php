<?php
require_once 'core/Database.php';

class PayrollDetails extends Database
{
    public function getBySummaryId(int $summaryId): array
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT detail_id,
                    summary_id,
                    cc_id,
                    department_id,
                    department_name,
                    manning,
                    overtime,
                    gross_income,
                    sss,
                    sss_mpf,
                    phic,
                    hdmf,
                    additional_hdmf,
                    wtax,
                    sss_cal_loan_total,
                    hdmf_cal_loan_total,
                    other_loan_deductions,
                    total_deductions,
                    net_pay,
                    sss_ec_share,
                    sss_er_share,
                    sss_mpf_er,
                    phic_er_share,
                    hdmf_er_share,
                    cost_center,
                    department_resolved AS department
               FROM vw_payroll_details_enriched
              WHERE summary_id = :sid
              ORDER BY detail_id ASC"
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
