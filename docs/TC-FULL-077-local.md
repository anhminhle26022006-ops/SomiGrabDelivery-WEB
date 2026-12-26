# TC-FULL-077 • 2026-12-26 • local regression on proposed changes to 14f53a3

Windows, XAMPP PHP 8.0.30, Python 3.13. Temporary document root, synthetic values only.
Uses the application environment loader. No test router, database or provider calls.
GET returns only {"status":"ok"} or {"status":"unavailable"}. Checks exact response,
no-store, and absence of secret marker in headers. Malformed means invalid .env syntax.
Checks presence of six settings only. No credential validation or database connectivity check.
This supplements the previous startup test. Render deployment and independent review remain pending.

Run with PHP on PATH. The optional Apache invocation uses the default Windows XAMPP layout.

    python tests/health_config.py
    complete GET /public/api/health.php 200
    missing_HOST GET /public/api/health.php 503
    missing_PORT GET /public/api/health.php 503
    missing_NAME GET /public/api/health.php 503
    missing_USER GET /public/api/health.php 503
    missing_PASSWORD GET /public/api/health.php 503
    missing_SSLMODE GET /public/api/health.php 503
    malformed GET /public/api/health.php 503
    head HEAD /public/api/health.php 200
    post POST /public/api/health.php 405
    PASS 10/10
    python tests/health_config.py C:\xampp\apache\bin\httpd.exe
    complete GET /health 200
    missing_HOST GET /health 503
    missing_PORT GET /health 503
    missing_NAME GET /health 503
    missing_USER GET /health 503
    missing_PASSWORD GET /health 503
    missing_SSLMODE GET /health 503
    malformed GET /health 503
    head HEAD /health 200
    post POST /health 405
    PASS 10/10
