<?php
require_once 'core/Response.php';
require_once 'models/GLAccounts.php';
require_once 'models/AuditLogs.php';
require_once 'models/Notification.php';

class GLAccountsController
{
    private $glAccounts;
    private $auditLogs;
    private Notification $notif;

    public function __construct()
    {
        $this->glAccounts = new GLAccounts();
        $this->auditLogs  = new AuditLogs();
        $this->notif      = new Notification();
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

        $result = $this->glAccounts->getAll($start, $length, $search, $statusFilter);

        if (!$result) {
            Response::error("Failed to fetch GL accounts.");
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
            'account_number' => trim($post['account_number'] ?? ''),
            'account_name' => strtoupper(trim($post['account_name'] ?? '')),
            'assignment' => trim($post['assignment'] ?? ''),
            'reference_key' => trim($post['reference_key'] ?? ''),
            'account_type' => strtoupper(trim($post['account_type'] ?? 'S')),
            'spgl_indicator' => strtoupper(trim($post['spgl_indicator'] ?? '')),
            'account_status' => $this->normalizeStatus($post['account_status'] ?? 'ACTIVE')
        ];

        if (!$data['account_number'] || !$data['account_name'] || !$data['assignment'] || !$data['account_type']) {
            Response::error("Account number, name, assignment, and account type are required.");
        }

        if ($this->glAccounts->isDuplicate($data['account_name'])) {
            Response::error("Duplicate account name.");
        }

        $result = $this->glAccounts->insert($data);

        if (!$result) {
            Response::error("Failed to insert GL account.");
        }

        $this->auditLogs->insert(
            "Add",
            "tbl_gl_accounts",
            null,
            "Added GL account: {$data['account_number']} - {$data['account_name']}"
        );

        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_added', 'GL Account Added',
            "You added GL account {$data['account_number']} — {$data['account_name']}.");

        Response::success("GL account added successfully.");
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

        $result = $this->glAccounts->bulkInsert($rows);
        if ($result === false) {
            Response::error("Failed to save GL accounts.");
        }

        if ($result['saved'] > 0) {
            $this->auditLogs->insert(
                "Add",
                "tbl_gl_accounts",
                null,
                "Added {$result['saved']} GL account row(s)"
            );
            $n = (int)$result['saved'];
            $this->notif->notifyPrivilegedActor(
                $this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
                'record_added', 'GL Account Added',
                'You added ' . $n . ' GL account' . ($n === 1 ? '' : 's') . '.'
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
            'account_id'       => (int)($post['id'] ?? 0),
            'account_number'  => trim($post['account_number'] ?? ''),
            'account_name'  => strtoupper(trim($post['account_name'] ?? '')),
            'assignment' => trim($post['assignment'] ?? ''),
            'reference_key' => trim($post['reference_key'] ?? ''),
            'account_type' => strtoupper(trim($post['account_type'] ?? 'S')),
            'spgl_indicator' => strtoupper(trim($post['spgl_indicator'] ?? '')),
            'account_status'   => $this->normalizeStatus($post['account_status'] ?? '')
        ];

        if (!$data['account_id']) {
            Response::error("Invalid GL account ID.");
        }

        if (!$data['account_number'] || !$data['account_name'] || !$data['assignment'] || !$data['account_type']) {
            Response::error("Account number, name, assignment, and account type are required.");
        }

        if ($this->glAccounts->isDuplicate($data['account_name'], $data['account_id'])) {
            Response::error("Duplicate account name.");
        }

        $result = $this->glAccounts->update($data);

        if (!$result) {
            Response::error("Failed to update GL account.");
        }

        $this->auditLogs->insert(
            "Update",
            "tbl_gl_accounts",
            $data['account_id'],
            "Updated GL account {$data['account_number']} - {$data['account_name']}"
        );

        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_updated', 'GL Account Updated',
            "You updated GL account {$data['account_number']} — {$data['account_name']}.");

        Response::success("GL account updated successfully.");
    }
}


?>
