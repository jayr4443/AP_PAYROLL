<?php

/** Seconds — “Remember me” session cookie + server GC alignment */
const AP_PAYROLL_REMEMBER_ME_LIFETIME = 604800;

/**
 * Re-send the PHP session cookie so the browser keeps the session for $lifetimeSeconds,
 * or until the browser closes when $lifetimeSeconds is 0.
 */
function ap_payroll_refresh_session_cookie(int $lifetimeSeconds): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $params = session_get_cookie_params();
    $secure = !empty($params['secure']);
    if (!$secure && !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        $secure = true;
    }

    $path = $params['path'] !== '' ? $params['path'] : '/';
    $domain   = $params['domain'] ?? '';
    $sameSite = $params['samesite'] ?? 'Lax';

    $expires = $lifetimeSeconds > 0 ? time() + $lifetimeSeconds : 0;

    if (PHP_VERSION_ID >= 70300) {
        setcookie(session_name(), session_id(), [
            'expires'  => $expires,
            'path'     => $path,
            'domain'   => $domain,
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);
    } else {
        setcookie(session_name(), session_id(), $expires, $path, $domain, $secure, true);
    }
}
