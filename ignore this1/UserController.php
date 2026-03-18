<?php
require_once '../models/login.php';
require_once '../core/Response.php';

class UserController
{
    private $login;
    public function __construct()
    {
        $this->login = new Login();
    }

public function login()
{
    $data = [
        "username" => $_POST["username"] ?? "",
        "password" => $_POST["password"] ?? ""
    ];

    $result = $this->login->login($data);
Response::success("Load Category", $result);
    // if (is_array($result)) {
    //     Response::success("Load Category", $result);
    // } else {
    //     Response::error("Database error", "test only");
    // }
}

}

// 🔥 FIX: Handle AJAX "action" request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $controller = new UserController();

    if ($_POST['action'] === "login") {
        $controller->login();
    }
}
