# W20 — Static analysis / SonarQube

- SonarScanner CLI 8.1.0.6389 is installed and its CLI version check passed.
- The user confirmed they are signed in to Sonar in Chrome. No Sonar token is available in the process environment (`SONAR_TOKEN` and `SONARQUBE_TOKEN` are unset).
- No project analysis was submitted. The scanner requires an authorized token; this report does not extract browser credentials or store secrets.
- Prior handover evidence includes a successful PHPStan report (`docs/execution-2026-12-05/evidence/W14-phpstan.json`). This is static analysis evidence, not a SonarQube dashboard or current HEAD cloud scan.

To run a SonarCloud analysis after a token is configured locally as `SONAR_TOKEN`, use the organization/project settings for `anhminhle26022006-ops` / `anhminhle26022006-ops_SomiGrabDelivery-WEB`. Keep the token out of source control and chat. Uploading source requires the project owner's authorization.

Status: partially complete; SonarCloud submission is waiting on an authorized token.
