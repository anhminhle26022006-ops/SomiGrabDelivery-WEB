# QA/QC continuation — 08/12/2026

This folder records the current local run on `MINH-ANH` and separates fixture checks from tasks that require external access.

## Evidence index

- `evidence/local-suite/summary.json`: combined 17-job PHP 8.3 quality run.
- `evidence/local-suite/modules-http.json`: 58 synthetic HTTP/API checks.
- `evidence/selenium/`: Selenium result and desktop/mobile screenshots.
- `evidence/jmeter-fixture/`: JMeter JTL and metrics for the temporary loopback fixture only.
- `evidence/MANIFEST.sha256`: checksums of evidence files.
- `W10-SELENIUM.md`, `W19-JMETER.md`, `W20-SONAR.md`, `W21-SECURITY.md`, `W24-QUALITY-METRICS.md`, `W25-FINAL-REVIEW.md`: task-specific outcomes and limits.

## Re-run locally

```powershell
$env:SOMI_TEST_PHP = 'C:\path\to\php.exe'
$env:NODE_PATH = (Join-Path (Get-Location) 'tests\browser\node_modules')
$env:PLAYWRIGHT_BROWSERS_PATH = "$env:LOCALAPPDATA\ms-playwright"
$env:SOMI_BROWSER_CHANNEL = 'bundled'
$env:SOMI_DB_HOST = '127.0.0.1'
$env:SOMI_DB_PORT = '5433'
$env:SOMI_DB_NAME = 'somi_ci_test'
$env:SOMI_DB_USER = 'postgres'
$env:SOMI_DB_PASSWORD = 'fixture_ci_only'
$env:SOMI_DB_SSLMODE = 'disable'
$env:SOMI_ALLOW_TEST_SCHEMA = '1'
python scripts/verify-quality.py --suite all --php $env:SOMI_TEST_PHP --output artifacts/recheck
```

The PostgreSQL fixture must be started only on loopback and stopped after the run. Do not substitute the production `.env` values. The Selenium and JMeter commands are documented in their W10/W19 notes.
