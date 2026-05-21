<?php
require_once 'core/Response.php';
require_once 'core/MaintenanceSimilarity.php';
require_once 'models/CompanyCode.php';
require_once 'models/AuditLogs.php';
require_once 'models/Notification.php';

class CompanyCodeController
{
    private $companyCode;
    private $auditLogs;
    private Notification $notif;

    public function __construct()
    {
        $this->companyCode = new CompanyCode();
        $this->auditLogs   = new AuditLogs();
        $this->notif       = new Notification();
    }

    private function actorEmpId(): int
    {
        return (int)($_SESSION['user']['employee_id'] ?? 0);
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

    private function wantsConfirmSimilar(array $post): bool
    {
        $v = $post['confirm_similar'] ?? '';
        return in_array(strtolower(trim((string)$v)), ['1', 'true', 'yes'], true);
    }

    /**
     * Company codes must be unique (batch + database) before any name-similarity prompt.
     *
     * @param list<array<string,mixed>> $rows
     */
    private function validateCompanyBulkCodes(array $rows): ?string
    {
        $seenNorm = [];
        foreach ($rows as $idx => $row) {
            $code = strtoupper(trim((string)($row['company_code'] ?? '')));
            if ($code === '') {
                continue;
            }
            $norm  = str_replace(['.', ' '], '', $code);
            $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
            if (isset($seenNorm[$norm])) {
                return 'Duplicate company code in this batch (rows ' . $seenNorm[$norm] . ' and '
                    . $rowNo . '): ' . $code;
            }
            $seenNorm[$norm] = $rowNo;
        }
        foreach ($rows as $idx => $row) {
            $code = strtoupper(trim((string)($row['company_code'] ?? '')));
            if ($code === '') {
                continue;
            }
            if ($this->companyCode->isDuplicate($code, '')) {
                $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
                return 'Company code already exists (row ' . $rowNo . '): ' . $code;
            }
        }
        return null;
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
            Response::error("Company code already exists.");
        }

        if (!$this->wantsConfirmSimilar($post)) {
            $ref = $this->companyCode->getAllForSimilarity();
            $sim = MaintenanceSimilarity::findSimilarNames(
                $data['company_name'],
                $ref,
                'code_id',
                'company_name',
                null
            );
            if (!empty($sim)) {
                Response::json([
                    'status'  => 'confirm',
                    'message' => 'A similar company name already exists. Save anyway?',
                    'data'    => ['type' => 'similar_company_name', 'matches' => $sim],
                ]);
            }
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

        $this->notif->notifyPrivilegedActor(
            $this->actorEmpId(),
            $_SESSION['user']['access_level'] ?? null,
            'record_added',
            'Company Code Added',
            "You added company code {$data['company_code']} — {$data['company_name']}."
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

        $codeErr = $this->validateCompanyBulkCodes($rows);
        if ($codeErr !== null) {
            Response::error($codeErr);
        }

        if (!$this->wantsConfirmSimilar($post)) {
            $ref  = $this->companyCode->getAllForSimilarity();
            $warn = [];
            foreach ($rows as $idx => $row) {
                $name = trim((string)($row['company_name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $sim = MaintenanceSimilarity::findSimilarNames(
                    $name,
                    $ref,
                    'code_id',
                    'company_name',
                    null
                );
                if (!empty($sim)) {
                    $warn[] = [
                        'rowNo'   => (int)($row['rowNo'] ?? ($idx + 1)),
                        'name'    => $name,
                        'matches' => $sim,
                    ];
                }
            }
            if (!empty($warn)) {
                Response::json([
                    'status'  => 'confirm',
                    'message' => 'One or more rows have a similar company name to an existing record. Save anyway?',
                    'data'    => ['type' => 'similar_company_name', 'rows' => $warn],
                ]);
            }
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
                "Added {$result['saved']} company code row(s)"
            );
            $n = (int)$result['saved'];
            $this->notif->notifyPrivilegedActor(
                $this->actorEmpId(),
                $_SESSION['user']['access_level'] ?? null,
                'record_added',
                'Company Code Added',
                'You added ' . $n . ' company code' . ($n === 1 ? '' : 's') . '.'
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

        if (!$this->wantsConfirmSimilar($post)) {
            $ref = $this->companyCode->getAllForSimilarity();
            $sim = MaintenanceSimilarity::findSimilarNames(
                $data['company_name'],
                $ref,
                'code_id',
                'company_name',
                $data['code_id']
            );
            if (!empty($sim)) {
                Response::json([
                    'status'  => 'confirm',
                    'message' => 'A similar company name already exists. Save anyway?',
                    'data'    => ['type' => 'similar_company_name', 'matches' => $sim],
                ]);
            }
        }

        // Warn if the user is trying to deactivate a code that still has active dependents
        if ($data['code_status'] === 0) {
            $usage = $this->companyCode->getActiveUsage($data['code_id']);
            if ($usage !== false) {
                $parts = [];
                if ($usage['counters'] > 0) {
                    $parts[] = $usage['counters'] . ' active counter' . ($usage['counters'] !== 1 ? 's' : '');
                }
                if ($usage['cost_centers'] > 0) {
                    $parts[] = $usage['cost_centers'] . ' active cost center' . ($usage['cost_centers'] !== 1 ? 's' : '');
                }
                if (!empty($parts)) {
                    Response::error(
                        'Cannot deactivate: this company code is still used by ' .
                        implode(' and ', $parts) . '. Please deactivate those records first.'
                    );
                }
            }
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

        $this->notif->notifyPrivilegedActor(
            $this->actorEmpId(),
            $_SESSION['user']['access_level'] ?? null,
            'record_updated',
            'Company Code Updated',
            "You updated company code {$data['company_code']} — {$data['company_name']}."
        );

        Response::success("Company code updated successfully.");
    }
}
?>