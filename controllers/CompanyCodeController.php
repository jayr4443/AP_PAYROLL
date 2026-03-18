<?php
require_once 'core/Response.php';
require_once 'models/CompanyCode.php';
require_once 'models/AuditLogs.php';

class CompanyCodeController
{
    private $companyCode;
    private $auditLogs;

    public function __construct()
    {
        $this->companyCode = new CompanyCode();
        $this->auditLogs = new AuditLogs();
    }

    public function getAll($post)
    {
        $draw   = $post['draw'] ?? 1;
        $start  = $post['start'] ?? 0;
        $length = $post['length'] ?? 10;
        $statusFilter = $this->normalizeListStatus($post['status_filter'] ?? 'all');

        $search = '';
        if (!empty($post['search']['value'])) {
            $search = trim($post['search']['value']);
        }

        $result = $this->companyCode->getAll($start, $length, $search, $statusFilter);

        if (!$result) {
            Response::error("Failed to fetch company codes.");
        }

        Response::json([
            'draw' => (int)$draw,
            'recordsTotal' => $result['totalRecords'],
            'recordsFiltered' => $result['filteredRecords'],
            'data' => $result['data']
        ]);
    }

    private function normalizeListStatus($value): string
    {
        $raw = strtolower(trim((string)$value));
        if (in_array($raw, ['1', 'active'], true)) {
            return 'active';
        }
        if (in_array($raw, ['0', 'inactive'], true)) {
            return 'inactive';
        }
        return 'all';
    }

    private function normalizeStatus($value): int
    {
        $raw = strtoupper(trim((string)$value));
        return in_array($raw, ['1', 'ACTIVE'], true) ? 1 : 0;
    }

    public function insert($post)
    {
        $data = [
            'company_code' => strtoupper(trim($post['company_code'] ?? '')),
            'company_name' => trim($post['company_name'] ?? ''),
            'code_status'  => $this->normalizeStatus($post['code_status'] ?? 'ACTIVE')
        ];

        if (!$data['company_code'] || !$data['company_name']) {
            Response::error("Company code and name are required.");
        }

        if ($this->companyCode->isDuplicate($data['company_code'], $data['company_name'])) {
            Response::error("Company code or name already exists.");
        }

        $result = $this->companyCode->insert($data);

        if (!$result) {
            Response::error("Failed to insert company code.");
        }

        $this->auditLogs->insert(
            "Add",
            "tbl_company_code",
            null,
            "Added company code {$data['company_code']} - {$data['company_name']}"
        );

        Response::success("Company code added successfully.");
    }

    public function bulkInsert($post)
    {
        $rows = $post['rows'] ?? [];
        if (is_string($rows)) {
            $decoded = json_decode($rows, true);
            $rows = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($rows) || count($rows) === 0) {
            Response::error("No rows to save.");
        }

        $result = $this->companyCode->bulkInsert($rows);
        if ($result === false) {
            Response::error("Failed to save company codes.");
        }

        if ($result['saved'] > 0) {
            $this->auditLogs->insert(
                "Add",
                "tbl_company_code",
                null,
                "Bulk added {$result['saved']} company code row(s)"
            );
        }

        Response::json([
            'status' => 'success',
            'message' => 'Bulk save completed.',
            'data' => $result
        ]);
    }

    public function update($post)
    {
        $data = [
            'code_id'       => (int)($post['id'] ?? 0),
            'company_code'  => strtoupper(trim($post['company_code'] ?? '')),
            'company_name'  => trim($post['company_name'] ?? ''),
            'code_status'   => $this->normalizeStatus($post['code_status'] ?? '')
        ];

        if (!$data['code_id']) {
            Response::error("Invalid company ID.");
        }

        if (!$data['company_code'] || !$data['company_name']) {
            Response::error("Company code and name are required.");
        }

        if ($this->companyCode->isDuplicate(
            $data['company_code'],
            $data['company_name'],
            $data['code_id']
        )) {
            Response::error("Company code already exists.");
        }

        $result = $this->companyCode->update($data);

        if (!$result) {
            Response::error("Failed to update company code.");
        }

        $this->auditLogs->insert(
            "Update",
            "tbl_company_code",
            $data['code_id'],
            "Updated company code {$data['company_code']} - {$data['company_name']}"
        );

        Response::success("Company code updated successfully.");
    }
}
?>