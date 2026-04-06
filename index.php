<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/core/Response.php';
require_once __DIR__ . '/core/AccessControl.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

$isAuthenticated = !empty($_SESSION['user']);
$defaultController = $isAuthenticated ? AccessControl::getLandingController($_SESSION['user']) : 'login';
$controller = strtolower($_GET['controller'] ?? $defaultController);
$action = $_GET['action'] ?? 'getAll';
$isPublicController = ($controller === 'login');

if (!$isAuthenticated && !$isPublicController) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['action'])) {
        Response::json(['status' => 'error', 'message' => 'Please log in first.']);
    }

    $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost:8080/ap_payroll'), '/');
    header('Location: ' . $appUrl . '/index.php?controller=login');
    exit;
}

if ($isAuthenticated && $controller === 'login' && !isset($_GET['action']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost:8080/ap_payroll'), '/');
    header('Location: ' . $appUrl . '/index.php?controller=' . AccessControl::getLandingController($_SESSION['user']));
    exit;
}

if ($isAuthenticated && !$isPublicController && !AccessControl::canAccessController($_SESSION['user'], $controller)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['action'])) {
        Response::json(['status' => 'error', 'message' => 'You do not have access to this page.']);
    }

    $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost:8080/ap_payroll'), '/');
    header('Location: ' . $appUrl . '/index.php?controller=' . AccessControl::getLandingController($_SESSION['user']));
    exit;
}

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
        include __DIR__ . "/views/$controller/index.php"; // only when not using AJAX
    }
}
?>
