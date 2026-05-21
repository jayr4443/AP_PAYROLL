<?php
require_once 'models/PayrollReport.php';

class Accrual extends PayrollReport
{
    public function generateRows(array $summaryIds): array
    {
        if (empty($summaryIds)) return [];

        $conn         = $this->connect();
        $placeholders = implode(',', array_fill(0, count($summaryIds), '?'));

        $stmt = $conn->prepare(
            "SELECT summary_id,
                    month_period,
                    period_cover,
                    payroll_classification,
                    company_code,
                    company_code_id
               FROM vw_payroll_summary
              WHERE summary_id IN ({$placeholders})
              ORDER BY uploaded_at ASC"
        );
        $stmt->execute(array_values($summaryIds));

        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $summary) {
            $rows = array_merge($rows, $this->buildSummaryRows($summary, $conn));
        }

        return $rows;
    }

    protected function getDocType(): string
    {
        return 'KR';
    }

    protected function buildReference(bool $is1st, int $monthNum, int $year): string
    {
        return $this->formatMonthYearReference($monthNum, $year);
    }

    protected function getDocHeaderText(string $classification): string
    {
        return 'ACCRUAL | 13TH MONTH';
    }

    private function buildSummaryRows(array $summary, PDO $conn): array
    {
        $summaryId = (int)($summary['summary_id'] ?? 0);
        if ($summaryId <= 0) return [];

        $baseRow        = parent::buildRow($summary, $conn);
        $reference      = trim((string)($baseRow['reference'] ?? ''));
        $assignment     = $this->normalizeAssignment((string)($summary['payroll_classification'] ?? ''));
        $text           = $this->buildText($reference);
        $detailRows     = $this->loadDetailRows($summaryId, $conn);
        $rows           = [];
        $totalAmountDc  = 0.0;

        foreach ($detailRows as $detail) {
            $amountDc = $this->calculateAmountInDc($detail);
            $totalAmountDc += $amountDc;

            $rows[] = array_merge($baseRow, [
                'account_type'    => 'S',
                'account'         => '6030000',
                'spgl_indicator'  => '',
                'amount_in_dc'    => $amountDc,
                'tax_code'        => '',
                'payment_terms'   => '',
                'baseline_date'   => '',
                'value_date'      => '',
                'payment_method'  => '',
                'cost_center'     => trim((string)($detail['cost_center'] ?? '')),
                'profit_center'   => '',
                'assignment'      => $assignment,
                'text'            => $text,
                'reference_key_1' => '',
                'reference_key_2' => '',
                'reference_key_3' => '',
                'base_uom'        => '',
                'quantity'        => '',
                'amount_in_lc'    => $amountDc,
            ]);
        }

        if (!empty($rows)) {
            $balancingAmount = round($totalAmountDc * -1, 2);

            $rows[] = array_merge($baseRow, [
                'account_type'    => 'S',
                'account'         => '2211110',
                'spgl_indicator'  => '',
                'amount_in_dc'    => $balancingAmount,
                'tax_code'        => '',
                'payment_terms'   => '',
                'baseline_date'   => '',
                'value_date'      => '',
                'payment_method'  => '',
                'cost_center'     => '',
                'profit_center'   => '',
                'assignment'      => $assignment,
                'text'            => $text,
                'reference_key_1' => '',
                'reference_key_2' => '',
                'reference_key_3' => '',
                'base_uom'        => '',
                'quantity'        => '',
                'amount_in_lc'    => $balancingAmount,
            ]);
        }

        return $rows;
    }

    private function loadDetailRows(int $summaryId, PDO $conn): array
    {
        $stmt = $conn->prepare(
            "SELECT detail_id,
                    overtime,
                    gross_income,
                    COALESCE(cost_center, '') AS cost_center
               FROM vw_payroll_details_enriched
              WHERE summary_id = :summary_id
              ORDER BY detail_id ASC"
        );
        $stmt->bindValue(':summary_id', $summaryId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function calculateAmountInDc(array $detail): float
    {
        $grossIncome = (float)($detail['gross_income'] ?? 0);
        $overtime    = (float)($detail['overtime'] ?? 0);

        return round((($grossIncome - $overtime) / 12), 2);
    }

    private function normalizeAssignment(string $classification): string
    {
        $map = [
            'WHSE'      => 'WAREHOUSE',
            'WH'        => 'WAREHOUSE',
            'WRHS'      => 'WAREHOUSE',
            'MGR'       => 'MANAGER',
            'MNGR'      => 'MANAGER',
            'MGMT'      => 'MANAGER',
            'PRO'       => 'PROMO',
            'PROMO'     => 'PROMO',
            'OFC'       => 'OFFICE',
            'OFF'       => 'OFFICE',
            'OFFICE'    => 'OFFICE',
            'MANAGER'   => 'MANAGER',
            'WAREHOUSE' => 'WAREHOUSE',
        ];

        $upper = strtoupper(trim($classification));
        return $map[$upper] ?? $upper;
    }

    private function buildText(string $reference): string
    {
        $parts = array_filter(explode('-', strtoupper($reference)));
        $suffix = trim(implode(' ', $parts));

        return $suffix !== ''
            ? "ACCRUAL FTM {$suffix} | 13TH MONTH"
            : 'ACCRUAL FTM | 13TH MONTH';
    }
}
?>
