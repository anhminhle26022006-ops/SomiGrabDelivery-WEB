# W21 — Basic security checks

## Executed

- The full local quality run passed the API fixture checks (58/58): authentication and role guards, origin/method/content-type checks, invalid JSON, request validation, duplicate review behavior, and rejection without unintended application-table writes.
- OWASP ZAP 2.17.1 was installed and the CLI version check passed.

## Not executed

- The Postman collection is prepared for a test environment, but the collection was not run through the signed-in Postman UI. The 58 API checks above ran through the repository's local HTTP fixture, not Postman.
- No ZAP scan was pointed at the Render URL. The supplied handover describes that service as shared/containing real data and explicitly says not to active-scan it. There is no confirmed isolated staging target in this checkout.

Status: API security checks passed on synthetic fixtures; ZAP scan and authenticated Postman run are pending an authorized staging environment and test accounts.
