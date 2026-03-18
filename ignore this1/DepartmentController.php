<?php
require_once 'models/Department.php';
require_once 'models/logs.php';
require_once 'core/Response.php';

class DepartmentController
{
    private $department, $logs;

    public function __construct()
    {
        $this->department = new Department();
        $this->logs = new Logs();
    }

    public function getAll()
    {
        $draw   = $_POST['draw'];
        $start  = $_POST['start'];
        $length = $_POST['length'];
        $search = $_POST['search']['value'];

        $result = $this->department->getAll($start, $length, $search);

        Response::json([
            "draw"            => intval($draw),
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function insert_department($data)
    {
        $insertedId = $this->department->insert($data);

        if ($insertedId) {
            $this->logs->insert(
                "Add",
                "tbl_department",
                $insertedId, 
                "Added department/store: {$data['department']}"
            );

            Response::success("Added department/store: {$data['department']}");
        } else {
            Response::error("Database error: Failed to add department/store: {$data['department']}");
        }
    }

    public function update_department($data)
    {
        $result = $this->department->update($data);

        if ($result === true) {
            $this->logs->insert(
                "Update",
                "tbl_department",
                $data['id'], 
                "Updated department/store to: {$data['department']}"
            );

            Response::success("Updated department/store to: {$data['department']}");
        } else {
            Response::error("Database error: Failed to update department/store: {$data['department']}");
        }
    }
}
?>