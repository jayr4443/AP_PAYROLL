<?php
require_once 'core/Response.php';
require_once 'models/Store.php';
require_once 'models/AuditLogs.php';

class StoreController
{
    private $store;
    private $auditLogs;

    public function __construct()
    {
        $this->store = new Store();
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

        $result = $this->store->getAll($start, $length, $search, $statusFilter);

        if (!$result) {
            Response::error("Failed to fetch stores.");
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
            'store_name' => strtoupper(trim($post['store_name'] ?? '')),
            'store_status' => $this->normalizeStatus($post['store_status'] ?? 'ACTIVE')
        ];

        if (!$data['store_name']) {
            Response::error("Store name is required.");
        }

        if ($this->store->isDuplicate($data['store_name'])) {
            Response::error("Store name already exists.");
        }

        $result = $this->store->insert($data);

        if (!$result) {
            Response::error("Failed to insert store.");
        }

        $this->auditLogs->insert(
            "Add",
            "tbl_store",
            null,
            "Added store {$data['store_name']}"
        );

        Response::success("Store added successfully.");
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

        $result = $this->store->bulkInsert($rows);
        if ($result === false) {
            Response::error("Failed to save stores.");
        }

        if ($result['saved'] > 0) {
            $this->auditLogs->insert(
                "Add",
                "tbl_store",
                null,
                "Bulk added {$result['saved']} store row(s)"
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
            'store_id'       => (int)($post['id'] ?? 0),
            'store_name'  => strtoupper(trim($post['store_name'] ?? '')),
            'store_status'  => trim($post['store_status'] ?? ''),
            'code_status'   => $this->normalizeStatus($post['code_status'] ?? '')
        ];

        if (!$data['store_id']) {
            Response::error("Invalid store ID.");
        }

        if (!$data['store_name']) {
            Response::error("Store name is required.");
        }

        if ($this->store->isDuplicate(
            $data['store_name'],
            $data['store_id']
        )) {
            Response::error("Store name already exists.");
        }

        $result = $this->store->update($data);

        if (!$result) {
            Response::error("Failed to update store.");
        }

        $this->auditLogs->insert(
            "Update",
            "tbl_store",
            $data['store_id'],
            "Updated store {$data['store_name']}"
        );

        Response::success("Store updated successfully.");
    }
}
?>