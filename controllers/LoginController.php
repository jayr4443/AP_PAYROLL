<?php
require_once 'models/Login.php';
require_once 'core/Response.php';

class LoginController
{
    private Login $model;

    public function __construct()
    {
        $this->model = new Login();
    }

    public function login($post = []): void
    {
        $result = $this->model->authenticate([
            'username' => trim((string)($post['username'] ?? '')),
            'password' => (string)($post['password'] ?? ''),
        ]);

        if (($result['status'] ?? 'error') === 'success') {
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

        $appUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost:8080/ap_payroll'), '/');
        header('Location: ' . $appUrl . '/index.php?controller=login');
        exit;
    }
}
?>
