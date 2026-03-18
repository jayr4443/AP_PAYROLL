<?php
require_once 'models/Assignment.php';
require_once 'models/logs.php';
require_once 'core/Response.php';
require_once 'models/Category.php';
class AssignmentController
{
    private $assignment, $logs;

    public function __construct()
    {
        $this->assignment = new Assignment();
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

        $result = $this->assignment->getAll($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function insert_glaccount($data)
    {
        $insertedId = $this->assignment->insert($data);

        if ($insertedId === "DUPLICATE") {
            Response::error("GL Account already exists: {$data['account_code']}");
            return;
        }

        if ($insertedId) {
            $this->logs->insert(
                "Add",
                "tbl_gl_account",
                $insertedId,
                "Added new GL Account: {$data['account_code']}"
            );

            Response::success("Added new GL Account: {$data['account_code']}", [
                'id' => $insertedId,
                'account_code' => $data['account_code']
            ]);
        } else {
            Response::error("Failed to add GL Account: {$data['account_code']}");
        }
    }

    public function insert_multiple_glaccount()
    {
        $accounts = $_POST['accounts'];
        $inserted = [];
        $skipped = [];

        foreach ($accounts as $account) {
            $account = trim($account);

            if ($account === "") {
                $skipped[] = "(empty)";
                continue;
            }

            if ($this->assignment->glAccountExists($account)) {
                $skipped[] = $account;
                continue;
            }

            $data = [
                'account_code' => $account,
                'account_status' => 'ACTIVE'
            ];

            $insertedId = $this->assignment->insert($data);

            if ($insertedId && $insertedId !== "DUPLICATE") {
                $inserted[] = $account;

                $this->logs->insert(
                    "Add",
                    "tbl_gl_account",
                    $insertedId,
                    "Added new GL Account: {$account}"
                );
            }
        }

        Response::success("Inserted GL Accounts",[
            "inserted" => $inserted,
            "skipped" => $skipped
        ]);
    }

    public function update_glaccount($data)
    {
        $result = $this->assignment->update($data);

        if ($result === true) {
            $this->logs->insert(
                "Update",
                "tbl_gl_account",
                $data['id'],
                "Updated GL Account: {$data['account_code']}"
            );

            Response::success("Updated GL Account: {$data['account_code']}");
        } else {
            Response::error("Failed to update GL Account: {$data['account_code']}");
        }
    }

    public function getAllAssignment()
    {
        // Clean any output buffers before sending JSON
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $draw   = intval($_POST['draw'] ?? 0);
        $start  = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $search = $_POST['search']['value'] ?? '';

        $result = $this->assignment->getAllAssignment($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function insert_assignment($data)
    {
        $insertedId = $this->assignment->insertAssignment($data);

        if ($insertedId) {
            $this->logs->insert(
                "Add",
                "tbl_assignment",
                $insertedId,
                "Added new Assignment: {$data['assignment_name']}"
            );
            
            Response::success("Added new Assignment: {$data['assignment_name']}", [
                'id' => $insertedId,
                'assignment_name' => $data['assignment_name']
            ]);
        } else {
            Response::error("Failed to add Assignment: {$data['assignment_name']}");
        }
    }

    public function update_assignment($data)
    {
        $result = $this->assignment->updateAssignment($data);

        if ($result === true) {
            $this->logs->insert(
                "Update",
                "tbl_assignment",
                $data['id'],
                "Updated Assignment: {$data['assignment_name']}"
            );

            Response::success("Updated Assignment: {$data['assignment_name']}", [
                'id' => $data['id'],
                'assignment_name' => $data['assignment_name']
            ]);
        } else {
            Response::error("Failed to update Assignment: {$data['assignment_name']}");
        }
    }

    public function getAllLineItems()
{
        // Clean any output buffers before sending JSON
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        $draw   = intval($_POST['draw'] ?? 0);
        $start  = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $search = $_POST['search']['value'] ?? '';

        $result = $this->assignment->getAllLineItems($start, $length, $search);

        Response::json([
            "draw"            => $draw,
            "recordsTotal"    => $result['totalRecords'],
            "recordsFiltered" => $result['filteredRecords'],
            "data"            => $result['data']
        ]);
    }

    public function insert_lineitems($data)
    {
        $insertedId = $this->assignment->insertLineItem($data);

        if ($insertedId) {
            $categoryModel = new Category();
            $categoryModel->autoCreateCategoryItem($insertedId);
            
            $this->logs->insert(
                "Add",
                "tbl_line_item",
                $insertedId,
                "Added new line item: {$data['line_name']} - {$data['gl_account_id']}"
            );

            Response::success("Added new Line Item: {$data['line_name']}", [
                "id" => $insertedId,
                "line_name" => $data['line_name'],
                "gl_account_id" => $data['gl_account_id'],
                "assignment_id" => $data['assignment_id'],
                "reference_key" => $data['reference_key']
            ]); 
        } else {
            Response::error("Failed to add the line item");
        }
    }

    public function update_lineitems($data)
    {
        $updated = $this->assignment->updateLineItem($data);

        if($updated) {
            $this->logs->insert(
                "Update",
                "tbl_line_item",
                $data['id'],
                "Updated line item: {$data['line_name']} - {$data['gl_account_id']}"
            );
            
            Response::success("Updated Line Item: {$data['line_name']}", $data);
        } else {
            Response::error("Failed to update the line item");
        }
    }
}
?>