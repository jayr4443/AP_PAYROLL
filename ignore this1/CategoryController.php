<?php
require_once 'core/Response.php';
require_once 'models/Category.php';
require_once 'models/logs.php';
class CategoryController
{
    private $category, $logs;

    public function __construct()
    {
        $this->category = new Category();
        $this->logs = new Logs();
    }

    public function getAll()
    {
        // Clean any output buffers before sending JSON
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $draw   = intval($_POST['draw'] ?? 0);
        $start  = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $search = $_POST['search']['value'] ?? '';

        $result = $this->category->getAll($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function insert_category($data)
    {
        $insertedId = $this->category->insert($data);

        if ($insertedId === "DUPLICATE") {
            Response::error("Category already exists: {$data['name']}");
            return;
        }

        if ($insertedId) {
            $this->logs->insert(
                "Add",
                "tbl_category",
                $insertedId,
                "Added new Category: {$data['name']}"
            );

            Response::success("Added new Category: {$data['name']}", [
                'id' => $insertedId,
                'category' => $data['name']
            ]);
        } else {
            Response::error("Failed to add Category: {$data['name']}");
        }
    }

    public function insert_multiple_category()
    {
        $category = $_POST['category'];
        $inserted = [];
        $skipped  = [];

        foreach($category as $cat) {
            $cat = trim($cat);

            if ($cat === "") {
                $skipped[] = "(empty)";
                continue;
            }

            if ($this->category->categoryExists($cat)) {
                $skipped[] = $cat;
                continue;
            }

            $data = [
                'name'   => $cat,
                'status' => 1
            ];

            $insertedId = $this->category->insert($data);

            if ($insertedId && $insertedId !== "DUPLICATE") {
                $inserted[] = $cat;

                $this->logs->insert(
                    "Add",
                    "tbl_category",
                    $insertedId,
                    "Added new category: {$cat}"
                );
            }
        }

        Response::success("Inserted category", [
            "inserted"  => $inserted,
            "skipped"   => $skipped
        ]);
    }

    public function update_category($data)
    {
        $result = $this->category->update($data);

        if($result) {
            $this->logs->insert(
                "Update",
                "tbl_category",
                $data['id'],
                "Updated Category: {$data['name']}"
            );

            Response::success("Updated Category: {$data['name']}");
        } else {
            Response::error("Failed to update Category: {$data['name']}");
        }
    }

    public function getAllCategoryItems()
    {
        // Clean any output buffers before sending JSON
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $draw   = intval($_POST['draw'] ?? 0);
        $start  = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $search = $_POST['search']['value'] ?? '';
        $showOnlyUncategorized = isset($_POST['showOnlyUncategorized']) && $_POST['showOnlyUncategorized'] === 'true';

        $result = $this->category->getAllCategoryItems($start, $length, $search, $showOnlyUncategorized);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function getUncategorizedCount()
    {
        try {
            $conn = $this->category->connect();
            $sql = "SELECT COUNT(*) FROM tbl_category_item WHERE category_id IS NULL";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            $count = $stmt->fetchColumn();
            
            Response::success("Count retrieved", ['count' => $count]);
        } catch (Exception $e) {
            Response::error("Failed to get count", ['error' => $e->getMessage()]);
        }
    }

    public function bulk_update_category_items()
    {
        $ids = $_POST['ids'] ?? [];
        $categoryId = $_POST['category_id'] ?? null;
        $status = $_POST['status'] ?? 'ACTIVE';
        
        if (empty($ids) || !$categoryId) {
            Response::error("Invalid data provided");
            return;
        }
        
        $updated = 0;
        $failed = 0;
        
        foreach ($ids as $id) {
            $data = [
                'id' => $id,
                'category_id' => $categoryId,
                'status' => $status
            ];
            
            $result = $this->category->updateCategoryItem($data);
            
            if ($result === true) {
                $updated++;
                $this->logs->insert(
                    "Bulk Update",
                    "tbl_category_item",
                    $id,
                    "Bulk assigned to category: {$categoryId}"
                );
            } else {
                $failed++;
            }
        }
        
        Response::success("Bulk assignment completed", [
            'updated' => $updated,
            'failed' => $failed,
            'total' => count($ids)
        ]);
    }

    public function update_category_item($data)
    {
        $result = $this->category->updateCategoryItem($data);

        if ($result === true) {
            $this->logs->insert(
                "Update",
                "tbl_category_item",
                $data['id'],
                "Updated Category Item: {$data['category_id']} - {$data['line_item_id']}"
            );

            Response::success("Updated Category Item: {$data['category_id']} - {$data['line_item_id']}", [
                'id' => $data['id'],
                'category_id' => $data['category_id'],
                'line_item_id' => $data['line_item_id']
            ]);
        } else {
            Response::error("Failed to update Category Item: {$data['category_id']} - {$data['line_item_id']}");
        }
    }
}
?>