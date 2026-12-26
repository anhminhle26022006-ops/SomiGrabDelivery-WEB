<?php
declare(strict_types=1);

// Configuration readiness only. No DB, session or external provider calls.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$ready = false;
try {
    require_once __DIR__ . '/../../app/Config/environment.php';
    somi_load_env();
    $ready = true;
    foreach (['HOST', 'PORT', 'NAME', 'USER', 'PASSWORD', 'SSLMODE'] as $key) {
        if (trim((string) getenv('SOMI_DB_' . $key)) === '') {
            $ready = false;
            break;
        }
    }
} catch (Throwable $error) {
    $ready = false;
}
http_response_code($ready ? 200 : 503);
if ($method === 'GET') {
    echo $ready ? '{"status":"ok"}' : '{"status":"unavailable"}';
}
