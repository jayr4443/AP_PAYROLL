<?php 
require_once 'models/DepartmentStore.php'; 
require_once 'models/logs.php';
require_once 'core/Response.php';

class DepartmentStoreController
{
    private $deptStore, $logs;

    public function __construct()
    {
        $this->deptStore = new DepartmentStore();
        $this->logs = new Logs();
    }

    public function getAll()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $draw   = intval($_POST['draw'] ?? 0);
        $start  = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $search = $_POST['search']['value'] ?? '';

        $result = $this->deptStore->getAll($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function getAllDepartments()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        $departments = $this->deptStore->getAllDepartments();
        Response::json([
            'status' => 'success',
            'data' => $departments
        ]);
    }

    public function getAllStores()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        $stores = $this->deptStore->getAllStores();
        Response::json([
            'status' => 'success',
            'data' => $stores
        ]);
    }

    public function insert_store()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        $data = [
            'store' => trim($_POST['store'] ?? '')
        ];

        if (empty($data['store'])) {
            Response::json(['status' => 'error', 'message' => 'Store name is required']);
            return;
        }

        $result = $this->deptStore->insertStore($data);

        if (is_numeric($result)) {
            $this->logs->insert(
                "Add",
                "tbl_store",
                $result,
                "Added new store: {$data['store']}"
            );

            Response::json([
                'status' => 'success',
                'message' => "Added new store: {$data['store']}"
            ]);
        } elseif ($result === "DUPLICATE") {
            Response::json([
                'status' => 'error',
                'message' => "Store '{$data['store']}' already exists"
            ]);
        } else {
            Response::json([
                'status' => 'error',
                'message' => is_string($result) ? $result : 'Failed to add store'
            ]);
        }
    }

    public function insert_multiple_store()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        $stores = $_POST['stores'] ?? [];
        $inserted = [];
        $skipped = [];

        foreach ($stores as $store) {
            $store = trim($store);

            if ($store === "") {
                continue;
            }

            if ($this->deptStore->storeExists($store)) {
                $skipped[] = $store;
                continue;
            }

            $data = ['store' => $store];
            $insertedId = $this->deptStore->insertStore($data);

            if (is_numeric($insertedId)) {
                $inserted[] = $store;

                $this->logs->insert(
                    "Add",
                    "tbl_store",
                    $insertedId,
                    "Added new store: {$store}"
                );
            } elseif ($insertedId === "DUPLICATE") {
                $skipped[] = $store;
            }
        }

        Response::json([
            'status' => 'success',
            'message' => 'Bulk insert completed',
            'data' => [
                'inserted' => $inserted,
                'skipped' => $skipped
            ]
        ]);
    }

    public function update_store()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        $data = [
            'id' => $_POST['id'] ?? '',
            'store' => trim($_POST['store'] ?? '')
        ];

        if (empty($data['store'])) {
            Response::json(['status' => 'error', 'message' => 'Store name is required']);
            return;
        }

        $result = $this->deptStore->updateStore($data);

        if ($result === true) {
            $this->logs->insert(
                "Update",
                "tbl_store",
                $data['id'],
                "Updated store: {$data['store']}"
            );

            Response::json([
                'status' => 'success',
                'message' => "Updated store: {$data['store']}"
            ]);
        } else {
            Response::json([
                'status' => 'error',
                'message' => is_string($result) ? $result : 'Failed to update store'
            ]);
        }
    }
}
?>