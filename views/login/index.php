<?php
if (!isset($_ENV['APP_URL'])) {
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
    Dotenv\Dotenv::createImmutable(dirname(__DIR__, 2))->safeLoad();
}

$appUrl   = $_ENV['APP_URL'] ?? getenv('APP_URL') ?: '';
$basePath = rtrim((string)(parse_url($appUrl, PHP_URL_PATH) ?: ''), '/');

if ($basePath === '') {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (preg_match('#^(.*?/ap_payroll)(?:/|$)#i', $scriptName, $m)) {
        $basePath = $m[1];
    } else {
        $basePath = '/ap_payroll';
    }
}
?>
<!DOCTYPE html>
<html
  lang="en"
  class="light-style customizer-hide"
  dir="ltr"
  data-theme="theme-default"
  data-app-base="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>"
  data-assets-path="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/"
  data-template="vertical-menu-template-free"
>
  <head>
    <meta charset="utf-8" />
    <meta
      name="viewport"
      content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0"
    />

    <title>Login | APAS</title>

    <meta name="description" content="" />

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/img/favicon/favicon.ico" />

    <!-- Fonts (self-hosted) -->
    <?php include dirname(__DIR__) . '/partials/fonts-public-sans.php'; ?>

    <!-- Icons -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/vendor/fonts/boxicons.css" />

    <!-- Core CSS -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/vendor/css/core.css" class="template-customizer-core-css" />
    <link rel="stylesheet" href="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/vendor/css/theme-default.css" class="template-customizer-theme-css" />
    <link rel="stylesheet" href="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/css/demo.css" />

    <!-- Page CSS -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/vendor/css/pages/page-auth.css" />
    
    <!-- Helpers -->
    <script src="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/vendor/js/helpers.js"></script>
    <script src="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/js/sneat/config.js"></script>
    <script src="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/js/app-env.js"></script>

    <script src="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/vendor/libs/jquery/jquery-3.7.1.min.js"></script>
  </head>

  <body>
    <!-- Content -->
    <div class="container-xxl">
      <div class="authentication-wrapper authentication-basic container-p-y">
        <div class="authentication-inner">
          <div class="card">
            <div class="card-body">
              <!-- Title -->
                <div class="text-center mb-4">
                    <h4 class="fw-bold text-dark">AP Payroll Automation System</h4>
                </div>
              <!-- /Title -->

              <form id="loginForm" class="mb-3">
                <div class="mb-3">
                  <label for="username" class="form-label">Username</label>
                  <input
                    type="text"
                    class="form-control"
                    id="username"
                    name="username"
                    placeholder="Enter your username"
                    autofocus
                  />
                </div>
                <div class="mb-3 form-password-toggle">
                  <label class="form-label" for="password">Password</label>
                  <div class="input-group input-group-merge">
                    <input
                      type="password"
                      id="password"
                      class="form-control"
                      name="password"
                      placeholder="&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;"
                      aria-describedby="password"
                    />
                    <span class="input-group-text cursor-pointer"><i class="bx bx-hide"></i></span>
                  </div>
                </div>
                <div class="mb-3">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="rememberMe" name="remember_me" value="1" />
                    <label class="form-check-label" for="rememberMe">Remember me</label>
                  </div>
                </div>
                <div class="mb-3">
                  <button class="btn btn-primary d-grid w-100" type="submit">Sign in</button>
                </div>
              </form>

            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Toast container (required by showToast in main.js) -->
    <div id="toast-container" class="toast-container position-fixed top-0 end-0 p-3" style="z-index:1090;"></div>

    <!-- Core JS -->
    <!-- jQuery is loaded in <head> from assets/vendor/libs/jquery/jquery-3.7.1.min.js -->
    <script src="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/vendor/libs/popper/popper.js"></script>
    <script src="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/vendor/js/bootstrap.js"></script>
    <script src="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/vendor/js/menu.js"></script>

    <!-- Main JS -->
    <script src="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/js/main.js"></script>
    <script src="<?php echo htmlspecialchars($basePath, ENT_QUOTES); ?>/assets/js/login.js"></script>
  </body>
</html>
