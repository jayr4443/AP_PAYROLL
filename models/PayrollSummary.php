<?php
require_once 'core/Database.php';

class PayrollSummary extends Database
{
    public function getAll(): array
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT summary_id,
                    month_period,
                    period_cover,
                    payroll_classification,
                    run_type,
                    uploaded_at,
                    company_name,
                    company_code
               FROM vw_payroll_summary
              ORDER BY uploaded_at DESC"
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById(int $summaryId): ?array
    {
        $conn = $this->connect();
        $stmt = $conn->prepare(
            "SELECT summary_id,
                    company_code_id,
                    month_period,
                    period_cover,
                    payroll_classification,
                    run_type,
                    uploaded_at,
                    company_name,
                    company_code
               FROM vw_payroll_summary
              WHERE summary_id = :id"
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
