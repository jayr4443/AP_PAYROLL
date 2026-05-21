<?php
/**
 * Standalone 404 — not using layout/header.php (invalid ?controller= would fail access checks).
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
if (!isset($_ENV['APP_URL'])) {
    Dotenv\Dotenv::createImmutable(dirname(__DIR__, 2))->safeLoad();
}
require_once dirname(__DIR__, 2) . '/core/AccessControl.php';

$appUrl = $_ENV['APP_URL'] ?? getenv('APP_URL') ?: '';
$appBasePath = rtrim((string)(parse_url($appUrl, PHP_URL_PATH) ?: ''), '/');
if ($appBasePath === '') {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (preg_match('#^(.*?/ap_payroll)(?:/|$)#i', $scriptName, $m)) {
        $appBasePath = $m[1];
    } else {
        $appBasePath = '/ap_payroll';
    }
}

$isLoggedIn = !empty($_SESSION['user']);
if ($isLoggedIn) {
    $homeHref = $appBasePath . '/index.php?controller=' . rawurlencode(AccessControl::getLandingController($_SESSION['user']));
} else {
    $homeHref = $appBasePath . '/index.php?controller=login';
}
$homeLabel = $isLoggedIn ? 'Back to dashboard' : 'Go to login';
?><!DOCTYPE html>
<html lang="en" class="light-style" dir="ltr" data-theme="theme-default" data-assets-path="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="theme-color" content="#696cff" />
    <title>Page not found — AP Payroll</title>
    <link rel="icon" type="image/x-icon" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/img/favicon/favicon.ico" />
    <?php include dirname(__DIR__) . '/partials/fonts-public-sans.php'; ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/fonts/boxicons.css" />
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/css/core.css" />
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/css/theme-default.css" />
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/css/theme-overrides.css" />
    <style>
        :root {
            --e404-primary: #696cff;
            --e404-primary-soft: rgba(105, 108, 255, 0.14);
            --e404-ink: #2b323f;
            --e404-muted: #697a8d;
            --e404-card: rgba(255, 255, 255, 0.82);
            --e404-border: rgba(105, 108, 255, 0.12);
        }

        @keyframes e404-float {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(2%, -3%) scale(1.03); }
        }

        @keyframes e404-drift {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }

        body.e404-body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Public Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            color: var(--e404-ink);
            background: #e8eaf6;
            background-image:
                radial-gradient(ellipse 120% 80% at 10% 20%, rgba(105, 108, 255, 0.22) 0%, transparent 50%),
                radial-gradient(ellipse 100% 70% at 90% 80%, rgba(121, 196, 255, 0.2) 0%, transparent 45%),
                radial-gradient(ellipse 80% 60% at 50% 100%, rgba(255, 171, 145, 0.12) 0%, transparent 40%);
            overflow-x: hidden;
        }

        .e404-bg-blobs {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 0;
        }

        .e404-bg-blobs::before,
        .e404-bg-blobs::after {
            content: '';
            position: absolute;
            border-radius: 50%;
            filter: blur(72px);
            opacity: 0.55;
            animation: e404-float 18s ease-in-out infinite;
        }

        .e404-bg-blobs::before {
            width: min(420px, 55vw);
            height: min(420px, 55vw);
            top: -8%;
            left: -5%;
            background: linear-gradient(135deg, #696cff, #9ca8ff);
        }

        .e404-bg-blobs::after {
            width: min(380px, 50vw);
            height: min(380px, 50vw);
            bottom: -10%;
            right: -8%;
            background: linear-gradient(315deg, #03c3ec, #696cff);
            animation-delay: -6s;
        }

        .e404-wrap {
            position: relative;
            z-index: 1;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: clamp(1.25rem, 4vw, 2.5rem);
        }

        .e404-card {
            width: 100%;
            max-width: 520px;
            padding: clamp(1.75rem, 4vw, 2.5rem);
            border-radius: 1.25rem;
            background: var(--e404-card);
            border: 1px solid var(--e404-border);
            box-shadow:
                0 0 0 1px rgba(255, 255, 255, 0.6) inset,
                0 24px 48px -12px rgba(67, 89, 113, 0.12),
                0 12px 24px -8px rgba(105, 108, 255, 0.08);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            text-align: center;
        }

        .e404-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.35rem 0.85rem;
            margin-bottom: 1.25rem;
            font-size: 0.6875rem;
            font-weight: 600;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--e404-primary);
            background: var(--e404-primary-soft);
            border-radius: 100px;
        }

        .e404-num {
            font-size: clamp(4.5rem, 14vw, 6.5rem);
            font-weight: 700;
            line-height: 0.95;
            letter-spacing: -0.06em;
            margin: 0 0 0.5rem;
            background: linear-gradient(120deg, #434968 0%, #696cff 45%, #03c3ec 100%);
            background-size: 200% 200%;
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            animation: e404-drift 10s ease infinite;
        }

        .e404-card h1 {
            margin: 0 0 0.75rem;
            font-size: clamp(1.25rem, 3.5vw, 1.5rem);
            font-weight: 600;
            color: var(--e404-ink);
            letter-spacing: -0.02em;
        }

        .e404-card p.lead {
            margin: 0 auto 1.5rem;
            max-width: 28rem;
            font-size: 0.9375rem;
            line-height: 1.65;
            color: var(--e404-muted);
        }

        .e404-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            justify-content: center;
            align-items: center;
        }

        .e404-actions .btn-primary {
            padding: 0.625rem 1.35rem;
            font-weight: 600;
            border-radius: 0.5rem;
            box-shadow: 0 0.25rem 0.75rem rgba(105, 108, 255, 0.35);
        }

        .e404-actions .btn-outline-secondary {
            padding: 0.625rem 1.15rem;
            font-weight: 500;
            border-radius: 0.5rem;
            border-color: rgba(67, 89, 113, 0.2);
            color: var(--e404-muted);
        }

        .e404-actions .btn-outline-secondary:hover {
            border-color: var(--e404-primary);
            color: var(--e404-primary);
            background: rgba(105, 108, 255, 0.06);
        }

        .e404-foot {
            margin-top: 1.75rem;
            padding-top: 1.25rem;
            border-top: 1px solid rgba(67, 89, 113, 0.08);
            font-size: 0.8125rem;
            color: #a1acb8;
        }
    </style>
</head>
<body class="e404-body">
    <div class="e404-bg-blobs" aria-hidden="true"></div>
    <main class="e404-wrap">
        <article class="e404-card" aria-labelledby="e404-title">
            <div class="e404-badge">
                <i class="bx bx-compass" aria-hidden="true"></i>
                <span>404 — Not found</span>
            </div>
            <p class="e404-num" aria-hidden="true">404</p>
            <h1 id="e404-title">This page doesn’t exist</h1>
            <p class="lead">
                The link may be wrong, the page may have moved, or you might not have permission to open it. Double-check the URL or head back to a safe place in AP Payroll.
            </p>
            <div class="e404-actions">
                <a href="<?php echo htmlspecialchars($homeHref, ENT_QUOTES); ?>" class="btn btn-primary">
                    <i class="bx bx-home-circle me-1"></i><?php echo htmlspecialchars($homeLabel, ENT_QUOTES); ?>
                </a>
                <a href="javascript:history.back()" class="btn btn-outline-secondary">
                    <i class="bx bx-left-arrow-alt me-1"></i>Previous page
                </a>
            </div>
            <p class="e404-foot mb-0">AP Payroll Automation · Contact your administrator if you need access.</p>
        </article>
    </main>
</body>
</html>
