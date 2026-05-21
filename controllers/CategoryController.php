<?php
require_once 'core/Response.php';
require_once 'core/MaintenanceSimilarity.php';
require_once 'models/Category.php';
require_once 'models/AuditLogs.php';
require_once 'models/Notification.php';

class CategoryController
{
    private $category;
    private $auditLogs;
    private Notification $notif;

    public function __construct()
    {
        $this->category  = new Category();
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

        $result = $this->category->getAll($start, $length, $search, $statusFilter);

        if (!$result) {
            Response::error("Failed to fetch categories.");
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

    private function wantsConfirmReassign(array $post): bool
    {
        $v = $post['confirm_reassign_category'] ?? '';
        return in_array(strtolower(trim((string)$v)), ['1', 'true', 'yes'], true);
    }

    public function insert($post)
    {
        $data = [
            'category_name' => trim($post['category_name'] ?? ($post['name'] ?? '')),
            'category_status' => $this->normalizeStatus($post['category_status'] ?? 'ACTIVE')
        ];

        if (!$data['category_name']) {
            Response::error("Category name is required.");
        }

        if ($this->category->isDuplicate($data['category_name'])) {
            Response::error("Category name already exists.");
        }

        if (!$this->wantsConfirmSimilar($post)) {
            $ref = $this->category->listAllForSimilarity();
            $sim = MaintenanceSimilarity::findSimilarNames(
                $data['category_name'],
                $ref,
                'category_id',
                'category_name',
                null
            );
            if (!empty($sim)) {
                Response::json([
                    'status'  => 'confirm',
                    'message' => 'A similar category name already exists. Save anyway?',
                    'data'    => ['type' => 'similar_category_name', 'matches' => $sim],
                ]);
            }
        }

        $result = $this->category->insert($data);

        if (!$result) {
            Response::error("Failed to insert category.");
        }

        $this->auditLogs->insert(
            "Add",
            "tbl_category",
            null,
            "Added category: {$data['category_name']}"
        );

        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_added', 'Category Added',
            "You added category \"{$data['category_name']}\".");

        Response::success("Category added successfully.");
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

        if (!$this->wantsConfirmSimilar($post)) {
            $ref  = $this->category->listAllForSimilarity();
            $warn = [];
            foreach ($rows as $idx => $row) {
                $name = trim((string)($row['category_name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                if ($this->category->isDuplicate($name)) {
                    continue;
                }
                $sim = MaintenanceSimilarity::findSimilarNames(
                    $name,
                    $ref,
                    'category_id',
                    'category_name',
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
                    'message' => 'One or more rows have a similar category name to an existing record. Save anyway?',
                    'data'    => ['type' => 'similar_category_name', 'rows' => $warn],
                ]);
            }
        }

        $result = $this->category->bulkInsert($rows);
        if ($result === false) {
            Response::error("Failed to save categories.");
        }

        if ($result['saved'] > 0) {
            $this->auditLogs->insert(
                "Add",
                "tbl_category",
                null,
                "Added {$result['saved']} category row(s)"
            );
            $n = (int)$result['saved'];
            $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
                'record_added', 'Category Added',
                'You added ' . $n . ' categor' . ($n === 1 ? 'y' : 'ies') . '.');
        }

        Response::json([
            'status' => 'success',
            'message' => "Added {$result['saved']} category row(s).",
            'data' => $result
        ]);
    }

    public function update($post)
    {
        $data = [
            'category_id'       => (int)($post['id'] ?? 0),
            'category_name'  => trim($post['category_name'] ?? ($post['name'] ?? '')),
            'category_status'   => $this->normalizeStatus($post['category_status'] ?? '')
        ];

        if (!$data['category_id']) {
            Response::error("Invalid category ID.");
        }

        if (!$data['category_name']) {
            Response::error("Category name is required.");
        }

        if ($this->category->isDuplicate(
            $data['category_name'],
            $data['category_id']
        )) {
            Response::error("Category name already exists.");
        }

        if (!$this->wantsConfirmSimilar($post)) {
            $ref = $this->category->listAllForSimilarity();
            $sim = MaintenanceSimilarity::findSimilarNames(
                $data['category_name'],
                $ref,
                'category_id',
                'category_name',
                $data['category_id']
            );
            if (!empty($sim)) {
                Response::json([
                    'status'  => 'confirm',
                    'message' => 'A similar category name already exists. Save anyway?',
                    'data'    => ['type' => 'similar_category_name', 'matches' => $sim],
                ]);
            }
        }

        $result = $this->category->update($data);

        if (!$result) {
            Response::error("Failed to update category.");
        }

        $this->auditLogs->insert(
            "Update",
            "tbl_category",
            $data['category_id'],
            "Updated category {$data['category_name']}"
        );

        $this->notif->notifyPrivilegedActor($this->actorEmpId(), $_SESSION['user']['access_level'] ?? null,
            'record_updated', 'Category Updated',
            "You updated category \"{$data['category_name']}\".");

        Response::success("Category updated successfully.");
    }

    public function getAllCategoryItems($post)
    {
        $draw   = $post['draw'] ?? 1;
        $start  = $post['start'] ?? 0;
        $length = $post['length'] ?? 10;
        $showOnlyUncategorized = !empty($post['showOnlyUncategorized']) &&
            in_array(strtolower((string)$post['showOnlyUncategorized']), ['1', 'true', 'yes'], true);

        $search = '';
        if (!empty($post['search']['value'])) {
            $search = trim($post['search']['value']);
        }

        $result = $this->category->getAllCategoryItems($start, $length, $search, $showOnlyUncategorized);
        if (!$result) {
            Response::error("Failed to fetch category items.");
        }

        Response::json([
            'draw' => (int)$draw,
            'recordsTotal' => $result['totalRecords'],
            'recordsFiltered' => $result['filteredRecords'],
            'data' => $result['data']
        ]);
    }

    public function updateCategoryItem($post)
    {
        $catItemId = (int)($post['cat_item_id'] ?? ($post['id'] ?? 0));
        $accountId = (int)($post['account_id'] ?? 0);
        $categoryId = (int)($post['category_id'] ?? 0);
        $status = $this->normalizeStatus($post['cat_item_status'] ?? ($post['status'] ?? 'ACTIVE'));

        if ($accountId <= 0) {
            Response::error("Invalid account selected.");
        }

        if ($categoryId <= 0) {
            Response::error("Category is required.");
        }

        if (!$this->wantsConfirmReassign($post)) {
            $cur = $this->category->getLatestCategoryByAccount($accountId);
            if ($cur !== null
                && (int)$cur['category_id'] > 0
                && (int)$cur['category_id'] !== $categoryId
            ) {
                Response::json([
                    'status'  => 'confirm',
                    'message' => 'This account is already assigned to category "' . $cur['category_name'] . '". Change assignment to the selected category?',
                    'data'    => [
                        'type'             => 'reassign_category',
                        'previous_id'      => (int)$cur['category_id'],
                        'previous_name'    => $cur['category_name'],
                    ],
                ]);
            }
        }

        $result = $this->category->updateCategoryItemById($catItemId, $accountId, $categoryId, $status);
        if (!$result) {
            Response::error("Failed to update category item.");
        }

        $this->auditLogs->insert(
            "Update",
            "tbl_category_items",
            $catItemId > 0 ? $catItemId : null,
            "Updated category assignment for GL account ID {$accountId}"
        );

        Response::success("Category item updated successfully.");
    }

    public function bulkUpdateCategoryItems($post)
    {
        $ids = $post['ids'] ?? [];
        if (is_string($ids)) {
            $decoded = json_decode($ids, true);
            $ids = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($ids) || count($ids) === 0) {
            Response::error("Please select at least one account.");
        }

        $categoryId = (int)($post['category_id'] ?? 0);
        if ($categoryId <= 0) {
            Response::error("Category is required.");
        }

        $status = $this->normalizeStatus($post['cat_item_status'] ?? ($post['status'] ?? 'ACTIVE'));

        if (!$this->wantsConfirmReassign($post)) {
            $reassign = $this->category->findAccountsToReassign($ids, $categoryId);
            if (!empty($reassign)) {
                Response::json([
                    'status'  => 'confirm',
                    'message' => (count($reassign) === 1
                        ? 'One selected account is already assigned to another category. Change assignment?'
                        : count($reassign) . ' selected accounts are already assigned to another category. Change assignment?'),
                    'data'    => [
                        'type'     => 'reassign_category',
                        'accounts' => $reassign,
                    ],
                ]);
            }
        }

        $result = $this->category->bulkAssignCategoryItems($ids, $categoryId, $status);
        if ($result === false) {
            Response::error("Failed to bulk assign category items.");
        }

        if ($result['updated'] > 0) {
            $this->auditLogs->insert(
                "Update",
                "tbl_category_items",
                null,
                "Assigned category ID {$categoryId} to {$result['updated']} GL account(s)"
            );
        }

        Response::json([
            'status' => 'success',
            'message' => 'Bulk assignment completed.',
            'data' => $result
        ]);
    }

    public function getUncategorizedCount($post)
    {
        $count = $this->category->getUncategorizedCount();
        if ($count === false) {
            Response::error("Failed to fetch uncategorized count.");
        }

        Response::json([
            'status' => 'success',
            'data' => ['count' => (int)$count]
        ]);
    }
}
?>