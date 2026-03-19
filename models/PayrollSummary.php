<?php
require_once 'core/Database.php';

class PayrollSummary extends Database
{
    public function getAll(): array
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT ps.summary_id,
                    ps.month_period,
                    ps.period_cover,
                    ps.payroll_classification,
                    ps.run_type,
                    ps.uploaded_at,
                    cc.company_name,
                    cc.company_code
               FROM tbl_payroll_summary ps
               LEFT JOIN tbl_company_code cc ON cc.code_id = ps.company_code_id
              ORDER BY ps.uploaded_at DESC"
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById(int $summaryId): ?array
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT ps.summary_id,
                    ps.company_code_id,
                    ps.month_period,
                    ps.period_cover,
                    ps.payroll_classification,
                    ps.run_type,
                    ps.uploaded_at,
                    cc.company_name,
                    cc.company_code
               FROM tbl_payroll_summary ps
               LEFT JOIN tbl_company_code cc ON cc.code_id = ps.company_code_id
              WHERE ps.summary_id = :id"
        );
        $stmt->bindValue(':id', $summaryId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function deleteById(int $summaryId): bool
    {
        $conn = $this->connect();
        $stmt = $conn->prepare("DELETE FROM tbl_payroll_summary WHERE summary_id = :id");
        $stmt->bindValue(':id', $summaryId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount() > 0;
    }
}
