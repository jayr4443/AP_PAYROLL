<?php
require_once 'models/GlobalLoader.php';
require_once 'core/Response.php';
class GlobalController
{
    private $Global;

    public function __construct()
    {
        $this->Global = new GlobalLoader();
    }

    public function getAllCompanyCodes()
    {
        $companyCodes = $this->Global->getAllCompanyCodes();

        if(is_array($companyCodes)){
            Response::success("Load Company Codes", $companyCodes);
        } else {
            Response::error("Failed to load Company Codes", ['error' => $companyCodes]);
        }
    }

    public function getAllGlAccounts()
    {
        $glAccounts = $this->Global->getAllGlAccounts();

        if(is_array($glAccounts)) {
            Response::success("Load GL Accounts", $glAccounts);
        } else {
            Response::error("Failed to load GL Accounts", ['error' => $glAccounts]);
        }
    }

    public function getAllAssignments()
    {
        $assignments = $this->Global->getAllAssignments();

        if(is_array($assignments)) {
            Response::success("Load Assignments", $assignments);
        } else {
            Response::error("Failed to load Assignments", ['error' => $assignments]);
        }
    }

    public function getAllCategory()
    {
        $category = $this->Global->getAllCategory();

        if(is_array($category)) {
            Response::success("Load category", $category);
        } else {
            Response::error("Failed to load category", ['error' => $category]);
        }
    }

    public function getAllDepartments()
    {
        $departments = $this->Global->getAllDepartments();

        if (is_array($departments)) {
            Response::success("Load Departments", $departments);
        } else {
            Response::error("Failed to load Departments");
        }
    }

    public function getAllStores()
    {
        $stores = $this->Global->getAllStores();

        if (is_array($stores)) {
            Response::success("Load Stores", $stores);
        } else {
            Response::error("Failed to load Stores");
        }
    }
}
?>