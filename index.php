<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

$controller = $_GET['controller'] ?? 'Employee';
$action = $_GET['action'] ?? 'getAll';
require_once "controllers/" . ucfirst($controller) . "Controller.php";
$controllerClass = ucfirst($controller) . "Controller";
// echo $controllerClass;
$ctrl = new $controllerClass();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ctrl->$action($_POST);
} else {
    // Only call action for AJAX/API
    if (isset($_GET['action'])) {
        $ctrl->$action();
    } else {
        include "views/$controller/index.php"; // only when not using AJAX
    }
}
?>