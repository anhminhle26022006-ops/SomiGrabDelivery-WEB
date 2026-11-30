<?php
declare(strict_types=1);
define('SOMI_FRONT_CONTROLLER', true);

// Only public assets and explicit API endpoints may bypass the front controller.
$requestPath = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if (preg_match('#(?:^|/)\.env#i', $requestPath)) {
    http_response_code(404);
    exit('Not found');
}
if (PHP_SAPI === 'cli-server' && $requestPath !== '/') {
    $candidate = realpath(__DIR__ . '/' . ltrim($requestPath, '/'));
    $publicRoot = realpath(__DIR__ . '/public');
    if ($candidate !== false && $publicRoot !== false
        && str_starts_with($candidate, $publicRoot . DIRECTORY_SEPARATOR) && is_file($candidate)
        && !str_starts_with(basename($candidate), '_')) {
        return false;
    }
    if (!in_array($requestPath, ['/admin', '/admin/', '/index.php'], true)) {
        http_response_code(404);
        exit('Not found');
    }
}
if (preg_match('#/admin/?$#D', $requestPath)) {
    $basePath = preg_replace('#/admin/?$#D', '', $requestPath);
    header('Location: ' . $basePath . '/index.php?' . http_build_query(['page' => 'admin'] + $_GET), true, 303);
    exit;
}
require_once __DIR__ . '/app/Services/SessionGuard.php';
require_once __DIR__ . '/app/Services/RequestOrigin.php';
$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'home';
$allowedPages = ['home', 'how', 'customers', 'shippers', 'pricing', 'auth', 'reset-password', 'customer', 'shipper', 'admin'];
if (!in_array($page, $allowedPages, true)) {
    http_response_code(404);
    $page = 'home';
}
$hasCustomerWorkspace = false;
$hasShipperWorkspace = false;
$shipperVerificationStatus = null;
$shipperIdentityReviewStatus = null;
$shipperRejectionReason = null;
$pendingShipperApplications = [];
$adminView = $_GET['view'] ?? 'index';
if (!is_string($adminView) || !in_array($adminView, [
    'index', 'users', 'customers', 'shippers', 'orders', 'complaints',
    'disputes', 'payments', 'reviews', 'notifications', 'audit-logs',
    'backend', 'categories', 'policies', 'nationality', 'refunds',
    'bank-accounts', 'operations', 'promotions'
], true)) {
    $adminView = 'index';
}
if (in_array($page, ['customer', 'shipper', 'admin'], true)) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => somi_session_is_secure(),
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
    $sessionUserId = $_SESSION['somi_user_id'] ?? null;
    $sessionRole = strtoupper((string) ($_SESSION['somi_role'] ?? ''));
    if (!is_int($sessionUserId) || $sessionUserId < 1) {
        header('Location: ?page=auth&next=' . rawurlencode($page), true, 303);
        exit;
    }
    header('Cache-Control: no-store');
    try {
        $sessionUser = null;
        if (!somi_require_active_session($sessionUser)) {
            header('Location: ?page=auth', true, 303);
            exit;
        }
        $userRoleCodes = json_decode($sessionUser['roles'], true, 512, JSON_THROW_ON_ERROR);
        $hasCustomerWorkspace = in_array('CUSTOMER', $userRoleCodes, true);
        $hasShipperWorkspace = in_array('SHIPPER', $userRoleCodes, true);
        if (!in_array($sessionRole, $userRoleCodes, true) || $sessionRole !== strtoupper($page)) {
            header('Location: ?page=auth&next=' . rawurlencode($page), true, 303);
            exit;
        }
        if ($page === 'shipper') {
            $shipperVerificationStatus = $sessionUser['verification_status'];
            $shipperIdentityReviewStatus = $sessionUser['review_status'];
            $shipperRejectionReason = $sessionUser['rejection_reason'];
        }
    } catch (Throwable $error) {
        error_log('[SOMI workspace] ' . get_class($error) . ' ' . somi_database_diagnostic($error) . ' page=' . $page);
        http_response_code(503);
        exit('Workspace temporarily unavailable. Please try again later.');
    }
    session_write_close();
}
$shipperView = is_string($_GET['view'] ?? null) ? $_GET['view'] : 'dashboard';
$allowedShipperViews = ['dashboard', 'offers', 'detail', 'active', 'history', 'earnings', 'account', 'registration', 'chat', 'support', 'cancel', 'withdraw', 'report', 'notifications'];
if (!in_array($shipperView, $allowedShipperViews, true)) $shipperView = 'dashboard';
$shipperViewPages = [
    'dashboard' => 'dashboard', 'offers' => 'offers', 'detail' => 'active', 'active' => 'active',
    'history' => 'history', 'earnings' => 'earnings', 'account' => 'account', 'registration' => 'account',
    'chat' => 'support', 'support' => 'support', 'cancel' => 'active', 'withdraw' => 'earnings',
    'report' => 'earnings', 'notifications' => 'dashboard',
];
$shipperPage = $shipperViewPages[$shipperView];

$publicPages = ['home', 'how', 'customers', 'shippers', 'pricing'];
$pageTitles = [
    'home' => 'SOMI — Delivery on Your Time',
    'how' => 'How It Works — SOMI',
    'customers' => 'For Customers — SOMI',
    'shippers' => 'For Shippers — SOMI',
    'pricing' => 'Pricing — SOMI',
    'auth' => 'Sign in — SOMI',
    'reset-password' => 'Reset password — SOMI',
    'customer' => 'Customer Workspace — SOMI',
    'shipper' => 'Shipper Workspace — SOMI',
    'admin' => 'Admin Dashboard — SOMI',
];
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function assetUrl(string $path): string {
    return $path . '?v=' . (string) filemtime(__DIR__ . '/' . $path);
}
function somi_asset(string $path): string { return assetUrl($path); }
function linkTo(string $page, array $params = []): string {
    return '?' . http_build_query(array_merge(['page' => $page], $params));
}
?>
<!doctype html>
<html lang="en">
<head>
  <base href="<?= e(rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/') . '/') ?>">
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#14284b">
  <link rel="icon" type="image/x-icon" href="<?= e(assetUrl('public/assets/icons/favicon.ico')) ?>">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= e(assetUrl('public/assets/icons/favicon-32x32.png')) ?>">
  <title><?= e($pageTitles[$page]) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
  <?php if ($page === 'admin' || $page === 'shipper' || in_array($page, $publicPages, true)): ?>
  <link rel="stylesheet" href="<?= e(assetUrl('public/assets/vendor/bootstrap/bootstrap.min.css')) ?>">
  <script defer src="<?= e(assetUrl('public/assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
  <?php endif; ?>
  <link rel="stylesheet" href="<?= e(assetUrl('public/assets/css/app.css')) ?>">
  <?php if ($page === 'shipper' || in_array($page, $publicPages, true)): ?>
  <link rel="stylesheet" href="<?= e(assetUrl('public/assets/css/bootstrap-workspaces.css')) ?>">
  <?php endif; ?>
  <?php if (in_array($page, ['shipper', 'admin'], true)): ?>
  <link rel="stylesheet" href="<?= e(assetUrl('public/assets/css/modules/' . $page . '.css')) ?>">
  <?php endif; ?>
  <?php if ($page === 'admin'): ?>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&amp;display=swap" rel="stylesheet" media="print" onload="this.media='all'">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <script defer src="<?= e(assetUrl('public/assets/js/admin.js')) ?>"></script>
  <?php endif; ?>
  <script defer src="<?= e(assetUrl('public/assets/js/app.js')) ?>"></script>
  <?php if (in_array($page, ['pricing', 'customer'], true)): ?>
  <script type="application/json" id="approved-pricing-config"><?= json_encode(require __DIR__ . '/app/Config/delivery-pricing.php', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  <script defer src="<?= e(assetUrl('public/assets/js/delivery-price.js')) ?>"></script>
  <?php endif; ?>
</head>
<body data-page="<?= e($page) ?>"<?php if ($page === 'shipper'): ?> data-shipper-view="<?= e($shipperView) ?>"<?php endif; ?>>
<?php if (in_array($page, $publicPages, true)): ?>
  <?php require __DIR__ . '/app/Views/shared/public.php'; ?>
<?php elseif ($page === 'auth'): ?>
  <?php require __DIR__ . '/app/Views/shared/auth.php'; ?>
<?php elseif ($page === 'reset-password'): ?>
  <?php require __DIR__ . '/app/Views/shared/reset-password.php'; ?>
<?php elseif ($page === 'customer'): ?>
  <?php require __DIR__ . '/app/Views/customer/index.php'; ?>
<?php elseif ($page === 'shipper'): ?>
  <?php if ($shipperVerificationStatus !== 'APPROVED'): ?>
    <?php require __DIR__ . '/app/Views/shipper/pending.php'; ?>
  <?php else: ?>
    <?php require __DIR__ . '/app/Views/shipper/index.php'; ?>
  <?php endif; ?>
<?php else: ?>
  <?php require __DIR__ . '/app/Views/admin/live.php'; ?>
<?php endif; ?>
<?php if ($page === 'shipper'): ?><script defer src="<?= e(assetUrl('public/assets/js/shipper-navigation.js')) ?>"></script><script defer src="<?= e(assetUrl('public/assets/js/shipper.js')) ?>"></script><?php endif; ?>
</body>
</html>