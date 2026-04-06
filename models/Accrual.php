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
            "SELECT ps.summary_id,
                    ps.month_period,
                    ps.period_cover,
                    ps.payroll_classification,
                    cc.company_code,
                    cc.code_id AS company_code_id
               FROM tbl_payroll_summary ps
               LEFT JOIN tbl_company_code cc ON cc.code_id = ps.company_code_id
              WHERE ps.summary_id IN ({$placeholders})
              ORDER BY ps.uploaded_at ASC"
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
            "SELECT pd.detail_id,
                    pd.overtime,
                    pd.gross_income,
                    COALESCE(vw.cost_center, '') AS cost_center
               FROM tbl_payroll_details pd
               LEFT JOIN vw_cost_center_details vw ON vw.cc_id = pd.cc_id
              WHERE pd.summary_id = :summary_id
              ORDER BY pd.detail_id ASC"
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
