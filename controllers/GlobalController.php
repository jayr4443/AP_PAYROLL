<?php
require_once 'core/Response.php';
require_once 'models/GlobalLoader.php';

class GlobalController
{
    private $globalLoader;

    public function __construct()
    {
        $this->globalLoader = new GlobalLoader();
    }

    public function getAllCompanyCodes($post = [])
    {
        $data = $this->globalLoader->getAllCompanyCodes();
        Response::json(['status' => 'success', 'data' => $data]);
    }

    public function getAllGlAccounts($post = [])
    {
        $data = $this->globalLoader->getAllGlAccounts();
        Response::json(['status' => 'success', 'data' => $data]);
    }

    public function getAllAssignments($post = [])
    {
        $data = $this->globalLoader->getAllAssignments();
        Response::json(['status' => 'success', 'data' => $data]);
    }

    public function getAllCategory($post = [])
    {
        $data = $this->globalLoader->getAllCategory();
        Response::json(['status' => 'success', 'data' => $data]);
    }

    public function getAllDepartments($post = [])
    {
        $data = $this->globalLoader->getAllDepartments();
        Response::json(['status' => 'success', 'data' => $data]);
    }

    public function getAllStores($post = [])
    {
        $data = $this->globalLoader->getAllStores();
        Response::json(['status' => 'success', 'data' => $data]);
    }
}
?>
