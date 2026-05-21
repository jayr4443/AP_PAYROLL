<?php
if (!isset($_ENV['APP_URL'])) {
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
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

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user'])) {
    header('Location: ' . $appBasePath . '/index.php?controller=login');
    exit;
}

$rawController = isset($_GET['controller']) && $_GET['controller'] !== ''
    ? strtolower(trim($_GET['controller']))
    : strtolower(basename(dirname($_SERVER['PHP_SELF'])));
$currentPage = ($rawController === 'employee') ? 'employeecode' : $rawController;

if (!AccessControl::canAccessController($_SESSION['user'], $currentPage)) {
    header('Location: ' . $appBasePath . '/index.php?controller=' . AccessControl::getLandingController($_SESSION['user']));
    exit;
}

$currentUserName = trim((string)($_SESSION['user']['fullname'] ?? $_SESSION['user']['username'] ?? 'User'));
$currentUserMeta = trim(implode(' | ', array_filter([
    (string)($_SESSION['user']['department'] ?? ''),
    (string)($_SESSION['user']['access_level_label'] ?? ''),
])));

// Initials avatar — first letter of firstname + first letter of lastname
$_avatarFirst = strtoupper(substr((string)($_SESSION['user']['firstname'] ?? ''), 0, 1));
$_avatarLast  = strtoupper(substr((string)($_SESSION['user']['lastname']  ?? ''), 0, 1));
$_avatarInitials = $_avatarFirst . $_avatarLast;
if ($_avatarInitials === '') {
    $_avatarInitials = strtoupper(substr($currentUserName, 0, 2));
}
// Deterministic Sneat colour based on first initial
$_avatarPalette = ['primary', 'success', 'info', 'warning', 'danger', 'secondary'];
$_avatarColor   = 'bg-label-' . $_avatarPalette[ord(strtolower($_avatarFirst ?: 'a')) % count($_avatarPalette)];

$canUpload = AccessControl::canAccessController($_SESSION['user'], 'payrollupload');
$canGenerate = AccessControl::canAccessController($_SESSION['user'], 'payrollreport');
$canAdmin = AccessControl::canAccessController($_SESSION['user'], 'companycode');
$canUserAccessMaintenance = AccessControl::canAccessController($_SESSION['user'], 'useraccess');
$canAuditTrail = AccessControl::canAccessController($_SESSION['user'], 'audittrail');
$landingController = AccessControl::getLandingController($_SESSION['user']);
$_al = AccessControl::normalizeAccessLevel($_SESSION['user']['access_level'] ?? null);
$canNotifBell = $_al !== null && (
    in_array($_al, [
        AccessControl::ROLE_SUPER_ADMIN,
        AccessControl::ROLE_ADMIN,
    ], true)
    || $canUpload
);
?>
<!DOCTYPE html>
<html
  lang="en"
  class="light-style layout-menu-fixed"
  dir="ltr"
  data-theme="theme-default"
  data-app-base="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>"
  data-assets-path="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/"
  data-template="vertical-menu-template-free"
>
  <head>
    <meta charset="utf-8" />
    <meta
      name="viewport"
      content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0"
    />

    <title>AP PAYROLL AUTOMATION SYSTEM</title>

    <meta name="description" content="" />

    <link rel="dns-prefetch" href="https://cdn.datatables.net" />

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/img/favicon/favicon.ico" />

    <!-- Fonts (self-hosted; views/partials/fonts-public-sans.php + assets/fonts/public-sans/) -->
    <?php include dirname(__DIR__) . '/partials/fonts-public-sans.php'; ?>
    <link href="https://cdn.datatables.net/v/bs5/dt-2.3.5/rg-1.6.0/sc-2.4.3/sr-1.4.3/datatables.min.css" rel="stylesheet" integrity="sha384-IAu2YTfI4qB07DS99TFo0pph7ZrZXIiurgMfblOByxqDQELg74RTLg4w2VaPGU4d" crossorigin="anonymous">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/libs/select2/select2.min.css" />
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/libs/select2/select2-bootstrap-5-theme.min.css" />
    
    <!-- Icons. Uncomment required icon fonts -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/fonts/boxicons.css" />

    <!-- Core CSS -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/css/core.css" class="template-customizer-core-css" />
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/css/theme-default.css" class="template-customizer-theme-css" />
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/css/demo.css" />
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/css/add.css" />
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/css/theme-overrides.css" />

    <!-- Vendors CSS -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css" />

    <!-- Page CSS -->
    <?php
    if (!empty($extraPageStylesheets) && is_array($extraPageStylesheets)) {
        foreach ($extraPageStylesheets as $sheetHref) {
            $sheetHref = (string) $sheetHref;
            if ($sheetHref === '') {
                continue;
            }
            $sheetUrl = $appBasePath . ((strpos($sheetHref, '/') === 0) ? $sheetHref : '/' . $sheetHref);
            echo '    <link rel="stylesheet" href="' . htmlspecialchars($sheetUrl, ENT_QUOTES, 'UTF-8') . "\" />\n";
        }
    }
    ?>

    <!-- Helpers -->
    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/js/helpers.js"></script>

    <!--! Template customizer & Theme config files MUST be included after core stylesheets and helpers.js in the <head> section -->
    <!--? Config:  Mandatory theme config file contain global vars & default theme options, Set your preferred theme option in this file.  -->
    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/sneat/config.js"></script>
    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/app-env.js"></script>

    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/libs/jquery/jquery-3.7.1.min.js"></script>
  </head>

  <body>
    <div id="ajax-top-loader" class="ajax-top-loader" aria-hidden="true"></div>
    <?php
    $masterDataPages = ['companycode', 'costcenter', 'counter', 'profitcenter', 'glaccounts', 'employeecode', 'category', 'useraccess', 'audittrail'];
    $isMasterDataPage = in_array($currentPage, $masterDataPages);
    ?>
    <!-- Layout wrapper -->
    <div class="layout-wrapper layout-content-navbar">
      <div class="layout-container">
        <!-- Menu -->

        <aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">
          <div class="app-brand demo">
            <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=<?php echo htmlspecialchars($landingController, ENT_QUOTES); ?>" class="app-brand-link">
              <span class="app-brand-logo demo">
                <img src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/img/icons/icon.png" alt="APAS" style="height:32px;width:auto;">
                <!-- <svg
                  width="25"
                  viewBox="0 0 25 42"
                  version="1.1"
                  xmlns="http://www.w3.org/2000/svg"
                  xmlns:xlink="http://www.w3.org/1999/xlink"
                >
                  <defs>
                    <path
                      d="M13.7918663,0.358365126 L3.39788168,7.44174259 C0.566865006,9.69408886 -0.379795268,12.4788597 0.557900856,15.7960551 C0.68998853,16.2305145 1.09562888,17.7872135 3.12357076,19.2293357 C3.8146334,19.7207684 5.32369333,20.3834223 7.65075054,21.2172976 L7.59773219,21.2525164 L2.63468769,24.5493413 C0.445452254,26.3002124 0.0884951797,28.5083815 1.56381646,31.1738486 C2.83770406,32.8170431 5.20850219,33.2640127 7.09180128,32.5391577 C8.347334,32.0559211 11.4559176,30.0011079 16.4175519,26.3747182 C18.0338572,24.4997857 18.6973423,22.4544883 18.4080071,20.2388261 C17.963753,17.5346866 16.1776345,15.5799961 13.0496516,14.3747546 L10.9194936,13.4715819 L18.6192054,7.984237 L13.7918663,0.358365126 Z"
                      id="path-1"
                    ></path>
                    <path
                      d="M5.47320593,6.00457225 C4.05321814,8.216144 4.36334763,10.0722806 6.40359441,11.5729822 C8.61520715,12.571656 10.0999176,13.2171421 10.8577257,13.5094407 L15.5088241,14.433041 L18.6192054,7.984237 C15.5364148,3.11535317 13.9273018,0.573395879 13.7918663,0.358365126 C13.5790555,0.511491653 10.8061687,2.3935607 5.47320593,6.00457225 Z"
                      id="path-3"
                    ></path>
                    <path
                      d="M7.50063644,21.2294429 L12.3234468,23.3159332 C14.1688022,24.7579751 14.397098,26.4880487 13.008334,28.506154 C11.6195701,30.5242593 10.3099883,31.790241 9.07958868,32.3040991 C5.78142938,33.4346997 4.13234973,34 4.13234973,34 C4.13234973,34 2.75489982,33.0538207 2.37032616e-14,31.1614621 C-0.55822714,27.8186216 -0.55822714,26.0572515 -4.05231404e-15,25.8773518 C0.83734071,25.6075023 2.77988457,22.8248993 3.3049379,22.52991 C3.65497346,22.3332504 5.05353963,21.8997614 7.50063644,21.2294429 Z"
                      id="path-4"
                    ></path>
                    <path
                      d="M20.6,7.13333333 L25.6,13.8 C26.2627417,14.6836556 26.0836556,15.9372583 25.2,16.6 C24.8538077,16.8596443 24.4327404,17 24,17 L14,17 C12.8954305,17 12,16.1045695 12,15 C12,14.5672596 12.1403557,14.1461923 12.4,13.8 L17.4,7.13333333 C18.0627417,6.24967773 19.3163444,6.07059163 20.2,6.73333333 C20.3516113,6.84704183 20.4862915,6.981722 20.6,7.13333333 Z"
                      id="path-5"
                    ></path>
                  </defs>
                  <g id="g-app-brand" stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                    <g id="Brand-Logo" transform="translate(-27.000000, -15.000000)">
                      <g id="Icon" transform="translate(27.000000, 15.000000)">
                        <g id="Mask" transform="translate(0.000000, 8.000000)">
                          <mask id="mask-2" fill="white">
                            <use xlink:href="#path-1"></use>
                          </mask>
                          <use fill="#696cff" xlink:href="#path-1"></use>
                          <g id="Path-3" mask="url(#mask-2)">
                            <use fill="#696cff" xlink:href="#path-3"></use>
                            <use fill-opacity="0.2" fill="#FFFFFF" xlink:href="#path-3"></use>
                          </g>
                          <g id="Path-4" mask="url(#mask-2)">
                            <use fill="#696cff" xlink:href="#path-4"></use>
                            <use fill-opacity="0.2" fill="#FFFFFF" xlink:href="#path-4"></use>
                          </g>
                        </g>
                        <g
                          id="Triangle"
                          transform="translate(19.000000, 11.000000) rotate(-300.000000) translate(-19.000000, -11.000000) "
                        >
                          <use fill="#696cff" xlink:href="#path-5"></use>
                          <use fill-opacity="0.2" fill="#FFFFFF" xlink:href="#path-5"></use>
                        </g>
                      </g>
                    </g>
                  </g>
                </svg> -->
              </span>
              <h4 class="fw-bolder m-2">APAS</h4>
            </a>

            <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto d-block d-xl-none">
              <i class="bx bx-chevron-left bx-sm align-middle"></i>
            </a>
          </div>

          <div class="menu-inner-shadow"></div>

          <ul class="menu-inner py-1">
            <!-- Upload Report -->
            <?php if ($canUpload): ?>
            <li class="menu-item<?php echo ($currentPage === 'payrollupload') ? ' active' : ''; ?>">
              <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=payrollupload" class="menu-link">
                <i class="menu-icon tf-icons bx bx-collection"></i>
                <div data-i18n="Upload">Upload Report</div>
              </a>
            </li>
            <?php endif; ?>

            <!-- Payroll Report (GL + Accrual combined) -->
            <?php if ($canGenerate): ?>
            <li class="menu-item<?php echo ($currentPage === 'payrollreport') ? ' active' : ''; ?>">
              <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=payrollreport" class="menu-link">
                <i class="menu-icon tf-icons bx bx-note"></i>
                <div data-i18n="Payroll Report">Payroll Report</div>
              </a>
            </li>
            <?php endif; ?>

            <?php if ($canAdmin): ?>
            <li class="menu-header small text-uppercase">
              <span class="menu-header-text">UTILITIES</span>
            </li>
            <li class="menu-item<?php echo $isMasterDataPage ? ' open' : ''; ?>">
              <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-file"></i>
                <div data-i18n="Master Data List">Master Data List</div>
              </a>
              <ul class="menu-sub">
                <li class="menu-item<?php echo ($currentPage === 'companycode') ? ' active' : ''; ?>">
                  <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=companycode" class="menu-link">
                    <div data-i18n="Company Code">Company Code</div>
                  </a>
                </li>
                <li class="menu-item<?php echo ($currentPage === 'costcenter') ? ' active' : ''; ?>">
                  <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=costcenter" class="menu-link">
                    <div data-i18n="Cost Center">Cost Center</div>
                  </a>
                </li>
                <li class="menu-item<?php echo ($currentPage === 'counter') ? ' active' : ''; ?>">
                  <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=counter" class="menu-link">
                    <div data-i18n="Counter">Counter</div>
                  </a>
                </li>
                <li class="menu-item<?php echo ($currentPage === 'profitcenter') ? ' active' : ''; ?>">
                  <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=profitcenter" class="menu-link">
                    <div data-i18n="Profit Center">Profit Center</div>
                  </a>
                </li>
                <li class="menu-item<?php echo ($currentPage === 'glaccounts') ? ' active' : ''; ?>">
                  <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=glaccounts" class="menu-link">
                    <div data-i18n="GL Account">GL Account</div>
                  </a>
                </li>

                <li class="menu-item<?php echo ($currentPage === 'employeecode') ? ' active' : ''; ?>">
                  <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=employeecode" class="menu-link">
                    <div data-i18n="Users">Employee Code</div>
                  </a>
                </li>

                <li class="menu-item<?php echo ($currentPage === 'category') ? ' active' : ''; ?>">
                  <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=category" class="menu-link">
                    <div data-i18n="Category">Category</div>
                  </a>
                </li>

                <?php if ($canUserAccessMaintenance): ?>
                <li class="menu-item<?php echo ($currentPage === 'useraccess') ? ' active' : ''; ?>">
                  <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=useraccess" class="menu-link">
                    <div data-i18n="User Access">User Access</div>
                  </a>
                </li>
                <?php endif; ?>
                <?php if ($canAuditTrail): ?>
                <li class="menu-item<?php echo ($currentPage === 'audittrail') ? ' active' : ''; ?>">
                  <a href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=audittrail" class="menu-link">
                    <div data-i18n="Audit Trail">Audit Trail</div>
                  </a>
                </li>
                <?php endif; ?>
              </ul>
            </li>
            <?php endif; ?>
          </ul>
        </aside>
        <!-- / Menu -->

        <!-- Layout container -->
        <div class="layout-page">
          <!-- Navbar -->

          <nav class="layout-navbar navbar navbar-expand-xl align-items-center bg-navbar-theme shadow-sm" id="layout-navbar">
            <div class="layout-menu-toggle navbar-nav align-items-xl-center me-3 me-xl-0 d-xl-none">
              <a class="nav-item nav-link px-0 me-xl-4" href="javascript:void(0)">
                <i class="bx bx-menu bx-sm"></i>
              </a>
            </div>

            <div class="navbar-nav-right d-flex align-items-center" id="navbar-collapse">

                <ul class="navbar-nav flex-row align-items-center ms-auto">

                    <!-- ── Notifications Bell (Super Admin & Admin only) ── -->
                    <?php if (!empty($canNotifBell)): ?>
                    <li class="nav-item dropdown me-2" id="notifDropdown">
                        <a class="nav-link position-relative p-2" href="javascript:void(0);"
                           data-bs-toggle="dropdown" data-bs-auto-close="outside"
                           aria-expanded="false" id="notifBellToggle"
                           style="line-height:1;">
                            <i class="bx bx-bell fs-4"></i>
                            <span id="notifBadge"
                                  class="position-absolute rounded-circle bg-danger border border-2 border-white"
                                  style="display:none;width:10px;height:10px;top:5px;right:5px;box-shadow:0 1px 3px rgba(0,0,0,.2);"
                                  role="status"
                                  aria-hidden="true"
                                  aria-label=""></span>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end shadow-lg p-0"
                             style="min-width:360px;max-width:400px;border-radius:10px;overflow:hidden;">
                            <!-- Header -->
                            <div class="d-flex align-items-center justify-content-between px-4 py-3 border-bottom bg-white">
                                <h6 class="mb-0 fw-bold">Notifications</h6>
                                <a href="javascript:void(0);" id="notifMarkAllRead"
                                   class="text-muted small text-decoration-none"
                                   title="Mark all as read">
                                    <i class="bx bx-check-double me-1"></i>Mark all read
                                </a>
                            </div>
                            <!-- List -->
                            <div style="max-height:380px;overflow-y:auto;" id="notifScrollArea">
                                <ul class="list-group list-group-flush mb-0" id="notifList">
                                    <li class="list-group-item text-center py-5 text-muted border-0">
                                        <i class="bx bx-bell-off fs-3 d-block mb-1"></i>
                                        No notifications yet
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </li>
                    <?php endif; ?>
                    <!-- / Notifications Bell -->

                    <!-- User -->
                    <li class="nav-item navbar-dropdown dropdown-user dropdown me-3">
                    <a class="nav-link dropdown-toggle hide-arrow" href="javascript:void(0);" data-bs-toggle="dropdown">
                        <div class="avatar">
                            <span class="avatar-initial rounded-circle <?php echo $_avatarColor; ?>" style="font-weight:700;">
                                <?php echo htmlspecialchars($_avatarInitials, ENT_QUOTES); ?>
                            </span>
                        </div>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                        <a class="dropdown-item" href="#">
                            <div class="d-flex">
                            <div class="flex-shrink-0 me-3">
                                <div class="avatar">
                                    <span class="avatar-initial rounded-circle <?php echo $_avatarColor; ?>" style="font-weight:700;">
                                        <?php echo htmlspecialchars($_avatarInitials, ENT_QUOTES); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="flex-grow-1">
                                <span class="fw-semibold d-block"><?php echo htmlspecialchars($currentUserName, ENT_QUOTES); ?></span>
                                <small class="text-muted"><?php echo htmlspecialchars($currentUserMeta, ENT_QUOTES); ?></small>
                            </div>
                            </div>
                        </a>
                        </li>
                        <li>
                        <div class="dropdown-divider"></div>
                        </li>
                        
                        <li>
                        <a class="dropdown-item" href="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=login&action=logout" id="logoutLink">
                            <i class="bx bx-power-off me-2"></i>
                            <span class="align-middle">Log Out</span>
                        </a>
                        </li>
                    </ul>
                    </li>
                    <!--/ User -->
                    
                </ul>
            </div>
          </nav>

          <!-- / Navbar -->

          <!-- Toast Container -->
          <div id="toast-container" class="toast-container position-fixed top-0 end-0 p-3" style="z-index:1090;"></div>

          <!-- Content wrapper -->
          <div class="content-wrapper">
            <!-- Content -->

            <div class="container-xxl flex-grow-1 container-p-y">
