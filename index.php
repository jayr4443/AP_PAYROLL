<?php
if (session_status() === PHP_SESSION_NONE) {
    // Allow “remember me” (24h) sessions to stay valid server-side until cookie expires
    ini_set('session.gc_maxlifetime', (string)86400);
    session_start();
}
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/core/Response.php';
require_once __DIR__ . '/core/AccessControl.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

/**
 * Map URL slug (e.g. payrollupload) to the real controller file/class on case-sensitive filesystems.
 * ucfirst('payrollupload') => PayrolluploadController.php which does not exist; actual file is PayrollUploadController.php.
 *
 * @return array{file: string, class: string}|null
 */
function resolve_controller(string $slug): ?array
{
    $slug = strtolower(trim($slug));
    if ($slug === '') {
        return null;
    }

    $expected = $slug . 'controller.php';
    foreach (glob(__DIR__ . '/controllers/*Controller.php') ?: [] as $file) {
        if (strtolower(basename($file)) === $expected) {
            return [
                'file'  => $file,
                'class' => basename($file, '.php'),
            ];
        }
    }

    return null;
}

/**
 * Base path for same-host redirects (e.g. /ap_payroll). From SCRIPT_NAME so Location stays on the
 * host the user used; avoids losing the session when APP_URL does not match (e.g. hostname vs IP).
 */
function ap_payroll_request_base_path(): string
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');

    return $dir === '' ? '' : $dir;
}

$isAuthenticated = !empty($_SESSION['user']);
$defaultController = $isAuthenticated ? AccessControl::getLandingController($_SESSION['user']) : 'login';
$rawController = isset($_GET['controller']) ? trim((string)$_GET['controller']) : '';
$controller = strtolower($rawController !== '' ? $rawController : $defaultController);
$action = $_GET['action'] ?? 'getAll';
$isPublicController = ($controller === 'login');

// Payroll Report email deep link: remember URL so user returns here after login
if (!$isAuthenticated && $controller === 'payrollreport' && isset($_GET['plt']) && is_string($_GET['plt']) && $_GET['plt'] !== '') {
    $_SESSION['post_login_redirect'] = 'index.php?' . http_build_query([
        'controller' => 'payrollreport',
        'plt'        => $_GET['plt'],
    ]);
    $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://172.30.5.9/ap_payroll'), '/');
    header('Location: ' . $appUrl . '/index.php?controller=login');
    exit;
}

if (!$isAuthenticated && !$isPublicController) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['action'])) {
        Response::json(['status' => 'error', 'message' => 'Please log in first.']);
    }

    $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://172.30.5.9/ap_payroll'), '/');
    // $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost:8080/ap_payroll'), '/');
    header('Location: ' . $appUrl . '/index.php?controller=login');
    exit;
}

// Authenticated users must not open the login UI or login API; send to landing (logout is the exception).
$loginAction = isset($_GET['action']) ? (string)$_GET['action'] : '';
if ($isAuthenticated && $controller === 'login' && strcasecmp($loginAction, 'logout') !== 0) {
    $base = ap_payroll_request_base_path();
    header(
        'Location: ' . $base . '/index.php?controller=' . rawurlencode(AccessControl::getLandingController($_SESSION['user']))
    );
    exit;
}

$resolvedController = resolve_controller($controller);
if ($resolvedController === null) {
    http_response_code(404);
    include __DIR__ . '/views/errors/404.php';
    exit;
}

if ($isAuthenticated && !$isPublicController && !AccessControl::canAccessController($_SESSION['user'], $controller)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['action'])) {
        Response::json(['status' => 'error', 'message' => 'You do not have access to this page.']);
    }

    $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://172.30.5.9/ap_payroll'), '/');
    // $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost:8080/ap_payroll'), '/');
    header('Location: ' . $appUrl . '/index.php?controller=' . AccessControl::getLandingController($_SESSION['user']));
    exit;
}

require_once $resolvedController['file'];
$controllerClass = $resolvedController['class'];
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
