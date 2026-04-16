<?php
require_once 'core/Response.php';
require_once 'models/ProfitCenter.php';
require_once 'models/AuditLogs.php';
require_once 'models/Notification.php';

class ProfitCenterController
{
    private $profitCenter;
    private $auditLogs;
    private Notification $notif;

    public function __construct()
    {
        $this->profitCenter = new ProfitCenter();
        $this->auditLogs    = new AuditLogs();
        $this->notif        = new Notification();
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

        $result = $this->profitCenter->getAll($start, $length, $search, $statusFilter);

        if (!$result) {
            Response::error("Failed to fetch profit centers.");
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
        $centerCode = (string)($post['center_code'] ?? '');
        $centerDescription = (string)($post['center_description'] ?? '');

        $data = [
            'center_code' => $centerCode,
            'center_description' => $centerDescription,
            'center_status'  => $this->normalizeStatus($post['center_status'] ?? 'ACTIVE')
        ];

        if (trim($data['center_code']) === '' || trim($data['center_description']) === '') {
            Response::error("Profit center code and description are required.");
        }

        if ($this->profitCenter->isDuplicate($data['center_code'], $data['center_description'])) {
            Response::error("This profit center code and description already exists.");
        }

        $result = $this->profitCenter ->insert($data);

        if (!$result) {
            Response::error("Failed to insert profit center.");
        }

        $this->auditLogs->insert(
            "Add",
            "tbl_profit_center",
            null,
            "Added profit center {$data['center_code']} - {$data['center_description']}"
        );

        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_added', 'Profit Center Added',
            "You added profit center {$data['center_code']} — {$data['center_description']}.");

        Response::success("Profit center added successfully.");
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

        $result = $this->profitCenter->bulkInsert($rows);
        if ($result === false) {
            Response::error("Failed to save profit centers.");
        }

        if ($result['saved'] > 0) {
            $this->auditLogs->insert(
                "Add",
                "tbl_profit_center",
                null,
                "Added {$result['saved']} profit center row(s)"
            );
            $n = (int)$result['saved'];
            $this->notif->notifyPrivilegedActor(
                $this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
                'record_added', 'Profit Center Added',
                'You added ' . $n . ' profit center' . ($n === 1 ? '' : 's') . '.'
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
        $centerCode = (string)($post['center_code'] ?? '');
        $centerDescription = (string)($post['center_description'] ?? '');

        $data = [
            'center_id'       => (int)($post['id'] ?? 0),
            'center_code'  => $centerCode,
            'center_description'  => $centerDescription,
            'center_status'   => $this->normalizeStatus($post['center_status'] ?? '')
        ];

        if (!$data['center_id']) {
            Response::error("Invalid profit center ID.");
        }

        if (trim($data['center_code']) === '' || trim($data['center_description']) === '') {
            Response::error("Profit center code and description are required.");
        }

        if ($this->profitCenter->isDuplicate(
            $data['center_code'],
            $data['center_description'],
            $data['center_id']
        )) {
            Response::error("This profit center code and description already exists.");
        }

        $result = $this->profitCenter->update($data);

        if (!$result) {
            Response::error("Failed to update profit center.");
        }

        $this->auditLogs->insert(
            "Update",
            "tbl_profit_center",
            $data['center_id'],
            "Updated profit center {$data['center_code']} - {$data['center_description']}"
        );

        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_updated', 'Profit Center Updated',
            "You updated profit center {$data['center_code']} — {$data['center_description']}.");

        Response::success("Profit center updated successfully.");
    }
}
?>