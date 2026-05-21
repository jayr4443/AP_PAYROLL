<?php
require_once 'models/Login.php';
require_once 'core/Response.php';
require_once 'core/SessionCookie.php';

class LoginController
{
    private Login $model;

    public function __construct()
    {
        $this->model = new Login();
    }

    public function login($post = []): void
    {
        $remember = !empty($post['remember_me'])
            && !in_array((string)$post['remember_me'], ['0', 'false', 'off', ''], true);

        $result = $this->model->authenticate([
            'username' => trim((string)($post['username'] ?? '')),
            'password' => (string)($post['password'] ?? ''),
        ]);

        if (($result['status'] ?? 'error') === 'success') {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
                ap_payroll_refresh_session_cookie(
                    $remember ? AP_PAYROLL_REMEMBER_ME_LIFETIME : 0
                );
            }
            Response::success($result['message'] ?? 'Login successful.', $result['data'] ?? []);
            return;
        }

        Response::error($result['message'] ?? 'Login failed.');
    }

    public function logout(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();

        $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://172.30.5.9/ap_payroll'), '/');
        // $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost:8080/ap_payroll'), '/');
        header('Location: ' . $appUrl . '/index.php?controller=login');
        exit;
    }
}
?>
