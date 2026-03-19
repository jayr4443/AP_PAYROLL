<?php
require_once 'models/PayrollSummary.php';
require_once 'core/Response.php';

class PayrollSummaryController
{
    private $payrollSummary;

    public function __construct()
    {
        $this->payrollSummary = new PayrollSummary();
    }

    public function getAll(): void
    {
        $rows = $this->payrollSummary->getAll();
        Response::json(['status' => 'success', 'data' => $rows]);
    }

    public function getById(): void
    {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id <= 0) {
            Response::json(['status' => 'error', 'message' => 'Invalid or missing summary ID.']);
            return;
        }

        $row = $this->payrollSummary->getById($id);
        if ($row === null) {
            Response::json(['status' => 'error', 'message' => "No summary found for ID {$id}."]);
            return;
        }

        Response::json(['status' => 'success', 'data' => $row]);
    }

    public function delete(): void
    {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        if ($id <= 0) {
            Response::json(['status' => 'error', 'message' => 'Invalid or missing summary ID.']);
            return;
        }

        $deleted = $this->payrollSummary->deleteById($id);
        if (!$deleted) {
            Response::json(['status' => 'error', 'message' => "No record found for ID {$id}."]);
            return;
        }

        Response::json(['status' => 'success', 'message' => "Summary ID {$id} deleted."]);
    }
}
