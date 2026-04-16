<?php
require_once 'core/Response.php';
require_once 'models/AuditLogs.php';

class AudittrailController
{
    private $auditLogs;

    public function __construct()
    {
        $this->auditLogs = new AuditLogs();
    }

    public function getAll($post)
    {
        $draw = $post['draw'] ?? 1;
        $start = (int)($post['start'] ?? 0);
        $length = (int)($post['length'] ?? 10);

        $search = '';
        if (!empty($post['search']['value'])) {
            $search = trim((string)$post['search']['value']);
        }

        $actionFilter = trim((string)($post['action_filter'] ?? 'all'));
        $tableFilter = trim((string)($post['table_filter'] ?? ''));
        $dateFrom = isset($post['date_from']) ? trim((string)$post['date_from']) : '';
        $dateTo   = isset($post['date_to']) ? trim((string)$post['date_to']) : '';

        $result = $this->auditLogs->getPaginated(
            $start,
            $length,
            $search,
            $actionFilter,
            $tableFilter,
            $dateFrom !== '' ? $dateFrom : null,
            $dateTo !== '' ? $dateTo : null
        );
        if ($result === false) {
            Response::error('Failed to fetch audit logs.');
        }

        Response::json([
            'draw' => (int)$draw,
            'recordsTotal' => $result['totalRecords'],
            'recordsFiltered' => $result['filteredRecords'],
            'data' => $result['data'],
        ]);
    }
}
