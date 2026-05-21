<?php
require_once 'core/Response.php';
require_once 'core/MaintenanceSimilarity.php';
require_once 'models/Counter.php';
require_once 'models/AuditLogs.php';
require_once 'models/Notification.php';

class CounterController
{
    private $counter;
    private $auditLogs;
    private Notification $notif;

    public function __construct()
    {
        $this->counter   = new Counter();
        $this->auditLogs = new AuditLogs();
        $this->notif     = new Notification();
    }

    private function actorEmpId(): int { return (int)($_SESSION['user']['employee_id'] ?? 0); }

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

        $result = $this->counter->getAll($start, $length, $search, $statusFilter);

        if (!$result) {
            Response::error("Failed to fetch counters.");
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
     * Counter codes must be unique per company (batch + database) before any name-similarity prompt.
     *
     * @param list<array<string,mixed>> $rows
     */
    private function validateCounterBulkCodes(array $rows): ?string
    {
        $seenKey = [];
        foreach ($rows as $idx => $row) {
            $code = trim((string)($row['counter_code'] ?? ''));
            $cid  = (int)($row['company_code_id'] ?? 0);
            if ($code === '' || $cid <= 0) {
                continue;
            }
            $norm = strtoupper(str_replace(['.', ' ', '-', '_'], '', $code));
            $key  = $cid . '|' . $norm;
            $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
            if (isset($seenKey[$key])) {
                return 'Duplicate counter code in this batch for the same company (rows '
                    . $seenKey[$key] . ' and ' . $rowNo . '): ' . $code;
            }
            $seenKey[$key] = $rowNo;
        }
        foreach ($rows as $idx => $row) {
            $code = trim((string)($row['counter_code'] ?? ''));
            $cid  = (int)($row['company_code_id'] ?? 0);
            if ($code === '' || $cid <= 0) {
                continue;
            }
            if ($this->counter->isDuplicateCounterCode($code, $cid)) {
                $rowNo = (int)($row['rowNo'] ?? ($idx + 1));
                return 'Counter code already exists for this company (row ' . $rowNo . '): ' . $code;
            }
        }
        return null;
    }

    public function getCompanyCodes($post = [])
    {
        $result = $this->counter->getCompanyCodes();
        if ($result === false) {
            Response::error("Failed to load company codes.");
        }

        Response::json([
            'status' => 'success',
            'data' => $result
        ]);
    }

    public function insert($post)
    {
        $counterCode = (string)($post['counter_code'] ?? '');
        $counterName = (string)($post['counter_name'] ?? '');
        $companyCodeId = (int)($post['company_code_id'] ?? 0);

        $data = [
            'counter_code' => $counterCode,
            'counter_name' => $counterName,
            'company_code_id' => $companyCodeId,
            'counter_status'  => $this->normalizeStatus($post['counter_status'] ?? 'ACTIVE')
        ];

        if (trim($data['counter_code']) === '' || trim($data['counter_name']) === '' || $data['company_code_id'] <= 0) {
            Response::error("Counter code, name, and company code are required.");
        }

        if ($this->counter->isDuplicateCounterCode($data['counter_code'], $data['company_code_id'])) {
            Response::error("This counter code already exists for the selected company.");
        }

        if (!$this->wantsConfirmSimilar($post)) {
            $ref = $this->counter->listCounterNamesForCompany($data['company_code_id']);
            $sim = MaintenanceSimilarity::findSimilarNames(
                $data['counter_name'],
                $ref,
                'counter_id',
                'counter_name',
                null
            );
            if (!empty($sim)) {
                Response::json([
                    'status'  => 'confirm',
                    'message' => 'A similar counter name already exists for this company. Save anyway?',
                    'data'    => ['type' => 'similar_counter_name', 'matches' => $sim],
                ]);
            }
        }

        $result = $this->counter ->insert($data);

        if ($result === 'COMPANY_CODE_NOT_FOUND') {
            Response::error("Company code does not exist in database.");
        }

        if (!$result) {
            Response::error("Failed to insert counter.");
        }

        $this->auditLogs->insert(
            "Add",
            "tbl_counter",
            null,
            "Added counter {$data['counter_code']} - {$data['counter_name']}"
        );

        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_added', 'Counter Added',
            "You added counter {$data['counter_code']} — {$data['counter_name']}.");

        Response::success("Counter added successfully.");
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

        $codeErr = $this->validateCounterBulkCodes($rows);
        if ($codeErr !== null) {
            Response::error($codeErr);
        }

        if (!$this->wantsConfirmSimilar($post)) {
            $warn = [];
            foreach ($rows as $idx => $row) {
                $name = trim((string)($row['counter_name'] ?? ''));
                $cid  = (int)($row['company_code_id'] ?? 0);
                if ($name === '' || $cid <= 0) {
                    continue;
                }
                $ref = $this->counter->listCounterNamesForCompany($cid);
                $sim = MaintenanceSimilarity::findSimilarNames(
                    $name,
                    $ref,
                    'counter_id',
                    'counter_name',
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
                    'message' => 'One or more rows have a similar counter name to an existing record. Save anyway?',
                    'data'    => ['type' => 'similar_counter_name', 'rows' => $warn],
                ]);
            }
        }

        $result = $this->counter->bulkInsert($rows);
        if ($result === false) {
            Response::error("Failed to save counters.");
        }

        if ($result['saved'] > 0) {
            $this->auditLogs->insert(
                "Add",
                "tbl_counter",
                null,
                "Added {$result['saved']} counter row(s)"
            );
            $n = (int)$result['saved'];
            $this->notif->notifyPrivilegedActor(
                $this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
                'record_added', 'Counter Added',
                'You added ' . $n . ' counter' . ($n === 1 ? '' : 's') . '.'
            );
        }

        Response::json([
            'status' => 'success',
            'message' => "Added {$result['saved']} counter row(s).",
            'data' => $result
        ]);
    }

    public function update($post)
    {
        $counterCode = (string)($post['counter_code'] ?? '');
        $counterName = (string)($post['counter_name'] ?? '');
        $companyCodeId = (int)($post['company_code_id'] ?? 0);

        $data = [
            'counter_id'       => (int)($post['id'] ?? 0),
            'counter_code'  => $counterCode,
            'counter_name'  => $counterName,
            'company_code_id' => $companyCodeId,
            'counter_status'   => $this->normalizeStatus($post['counter_status'] ?? '')
        ];

        if (!$data['counter_id']) {
            Response::error("Invalid counter ID.");
        }

        if (trim($data['counter_code']) === '' || trim($data['counter_name']) === '' || $data['company_code_id'] <= 0) {
            Response::error("Counter code, name, and company code are required.");
        }

        if ($this->counter->isDuplicateCounterCode(
            $data['counter_code'],
            $data['company_code_id'],
            $data['counter_id']
        )) {
            Response::error("This counter code already exists for the selected company.");
        }

        if (!$this->wantsConfirmSimilar($post)) {
            $ref = $this->counter->listCounterNamesForCompany($data['company_code_id']);
            $sim = MaintenanceSimilarity::findSimilarNames(
                $data['counter_name'],
                $ref,
                'counter_id',
                'counter_name',
                $data['counter_id']
            );
            if (!empty($sim)) {
                Response::json([
                    'status'  => 'confirm',
                    'message' => 'A similar counter name already exists for this company. Save anyway?',
                    'data'    => ['type' => 'similar_counter_name', 'matches' => $sim],
                ]);
            }
        }

        $result = $this->counter->update($data);

        if ($result === 'COMPANY_CODE_NOT_FOUND') {
            Response::error("Company code does not exist in database.");
        }

        if (!$result) {
            Response::error("Failed to update counter.");
        }

        $this->auditLogs->insert(
            "Update",
            "tbl_counter",
            $data['counter_id'],
            "Updated counter {$data['counter_code']} - {$data['counter_name']}"
        );

        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_updated', 'Counter Updated',
            "You updated counter {$data['counter_code']} — {$data['counter_name']}.");

        Response::success("Counter updated successfully.");
    }
}
?>