# QA/QC status update — 09/12/2026

This update supersedes the 08/12 snapshot below for branch, CI, Sonar, and Postman status. The earlier work-assignment table remains historical context and is not a current acceptance claim.

## Current verified state

- Working branch and remote: `MINH-ANH` at `b165b0f2309f3dfba43075a70ab1f795855c3ef4`; local and `origin/MINH-ANH` match, working tree clean after the commit.
- `dev` remains at `d3f7da6`; `main` remains at `3ca2485`. The QA fixes were committed only to `MINH-ANH` as requested.
- Commit `b165b0f` fixes the two findings shown in the supplied Sonar screenshot: the voucher browser test now awaits submission through a bounded waiter, and the workspace fixture has a document title.
- Local browser suite: 4/4 jobs passed (runtime, Voucher, Rating, Chatbot). PHP and JavaScript syntax checks for the edited files passed.
- GitHub Actions run 20 on `b165b0f`: both `syntax-and-unit` and `integration-and-browser` passed, including database/HTTP, case execution, browser, Selenium, JMeter, and UI matrix steps.
- Postman collection via Newman: 3/3 requests and 6/6 assertions passed against local fixtures.
- SonarScanner uploaded analysis for `d3f7da6`. The matching SonarCloud check failed its Quality Gate: new-code coverage 0% (required 80%), Security Rating C (required A), and Reliability Rating E (required A). The screenshot’s two Reliability findings are fixed on `MINH-ANH`; there is no Sonar analysis/check yet for `b165b0f`, so the ratings are not reported as cleared.
- The 150-case register remains 133 Pass, 16 Blocked, 1 Partial. The blocked/partial cases are not counted as passing.

## Remaining completion requirements

- Sonar needs a new analysis with an authorized token and a Clover coverage report; the previous analysis log also warned that `sonar.tests` was unset and PostgreSQL SQL files were being parsed by the PL/SQL analyzer. Do not send the token in chat.
- The supplied Sonar screenshot is filtered to `Type: Bug`, so it does not show the file/line for the Security Rating C finding. The authenticated Chrome UI could not be read by the available browser-control tool.
- Live Gemini semantic cases remain unrun: the local PHP cURL request failed certificate verification (error 60), and the Windows HTTP attempt timed out. No successful provider response was received.
- Full staging E2E and representative performance testing still require an isolated staging URL/accounts and an approved load profile. The historic handover identifies the known Render environment as shared/real-data.
- Independent teammate review and final user acceptance remain unrecorded.

# QA/QC task status — updated 08/12/2026

## Scope and branch

- Current branch: `MINH-ANH`; starting commit for this continuation: `78dd135`.
- QA/QC scope follows `QAQC_updated.xlsx`: assess existing SOMI features and CI; this workbook says not to add new business features.
- Historical W01–W18 reports and evidence registers from the supplied handover archive are now available under `docs/execution-2026-12-05/`. New local verification is under `docs/execution-2026-12-08/`.
- No push, deployment, production database write, real payment, email, or Gemini request was made.

## Verified results from 08/12/2026

| Check | Result | What it proves |
|---|---:|---|
| Combined local runner | 17/17 jobs passed | PHP runtime/lint, pure tests, isolated PostgreSQL/HTTP fixtures, and mocked browser suites |
| Source syntax | 255 PHP + 50 JavaScript files, no syntax errors | Syntax only; not full application acceptance |
| API HTTP fixture | 58/58 checks passed | Local sessions/guards, origin/method/content-type handling, validation, duplicate review, and synthetic database assertions |
| Selenium UI smoke | 3/3 checks passed | Actual PHP assistant template/JS, blank-input guard, trimmed request, and safe text rendering; assistant API mocked |
| Playwright UI regression | 34/34 checks passed | Voucher, Rating, and chatbot UI fixtures with mocked APIs |
| JMeter harness smoke | 10/10 local fixture requests; 0 failures | JMeter plan and local harness work; these are not SOMI performance measurements |
| Designed case inventory | 150 cases | All 150 remain `NOT RUN` as complete step-by-step cases in the supplied coverage register; do not infer pass from related assertions |

The combined test details and logs are saved in `docs/execution-2026-12-08/evidence/`. DB suites used a dedicated local PostgreSQL fixture on loopback and cleaned their schemas. Gemini/provider calls were zero.

## Work assignment W01–W25

| ID | Status | Evidence / remaining boundary |
|---|---|---|
| W01 | Hoàn thành khảo sát local | `W01-SURVEY.md`, `W01-RUNBOOK.md`; local PHP 8.3/PostgreSQL/browser tools verified |
| W02 | Hoàn thành artifact hiện trạng | `W02-CURRENT-STATE.md`, supplied screenshots and Rating handover; not a live production acceptance |
| W03 | Hoàn thành artifact yêu cầu/test plan | `W03-BASELINE.md`, 150-case inventory and quality review |
| W04 | Hoàn thành inventory/flow artifact | Existing role/flow survey and supplied flow diagrams; inventory describes verified repository scope |
| W05 | Partial | Supplied cases cover Voucher/Rating/Chatbot/integration, not every Customer flow; local browser/UI tests pass, while the broader Customer case matrix and 150 full-case execution remain incomplete |
| W06 | Partial | Admin/shipper test scripts exist in the repository but were not run in the verified 17-job suite; the full Shipper/Admin test-case matrix and execution are incomplete |
| W07 | Regression UI partial | Voucher/Rating/chatbot browser fixtures and new Selenium assistant smoke pass; not every Customer/Shipper/Admin screen was exercised |
| W08 | API fixture checks pass; Postman run pending | 58/58 local HTTP checks pass. Postman collection exists but was not run in the signed-in UI; real test accounts/server are unavailable |
| W09 | Local DB suites pass | TEMP/dedicated fixture tests pass, including migration, constraints, concurrency and cross-module data. Not a broad live database audit |
| W10 | Selenium smoke complete for chatbot; broader suite uses Playwright | New Selenium run is 3/3; the Selenium scenario uses local PHP render and a mocked API. Playwright UI checks are 34/34 |
| W11 | Mock/validation checks pass; live Gemini pending | Voucher/chatbot/rating input and error cases pass locally; no live model semantic evaluation or provider call |
| W12 | Workflow documented; review pending | `docs/GIT-WORKFLOW.md`; branch is local and no PR/peer review was completed |
| W13 | CI configured and local suite passes | `.github/workflows/ci.yml`; no Actions run for current unpushed HEAD |
| W14 | Unit/API/static evidence partial | Local API/unit tests pass; prior PHPStan evidence is archived. No current SonarCloud analysis |
| W15 | Fixture integration passes | Three-module integration assertions pass; no end-to-end delivery flow on isolated staging |
| W16 | Automated regression passes; full designed run pending | Combined suite 17/17, about 494 named assertions across fixture scripts; 150 full cases remain unexecuted |
| W17 | Decision complete: no CD/staging | `W17-STAGING-DECISION.md`; supplied handover identifies Render as shared/real-data. No separate staging was confirmed |
| W18 | Handover package ready; acceptance pending | `docs/QAQC-evidence-2026-12-08.zip` contains historical and current evidence; human acceptance is still needed |
| W19 | JMeter harness verified; application performance blocked | 10 local `/health` fixture samples; no application SLA, approved staging target, or load profile |
| W20 | SonarScanner installed; cloud analysis pending | CLI verified; `SONAR_TOKEN` is not configured. No source upload or fabricated dashboard result |
| W21 | API security fixtures pass; ZAP scan pending | 58/58 local API checks include auth/role/input protections. ZAP installed, but no scan was run against shared Render or an unconfirmed target |
| W22 | Local UI/API/DB integration passes; staging E2E pending | Fixture integration tests pass and clean up; shipping workflow across real app services not run |
| W23 | Automated retest passes; full 150-case regression pending | All configured local jobs pass; cannot call the unrun designed cases PASS |
| W24 | Local metrics recorded; total-system coverage incomplete | Exact measured counts above; no defect severity distribution or live performance metric was inferred |
| W25 | Artifact review complete; team/user review pending | Repo, evidence, and status reconciled; independent member review and user acceptance cannot be asserted on their behalf |

## Remaining external prerequisites

1. Authorized isolated staging with synthetic accounts/data and provider sandbox for full Postman/ZAP/staging E2E and representative performance testing.
2. A locally configured Sonar token (or a GitHub Actions secret) to submit the current source to the SonarCloud project.
3. Run/push authorization for the current `MINH-ANH` HEAD if a current GitHub Actions run or PR evidence is required. Current local changes are not pushed.
4. Independent review by the assigned teammates and final user acceptance.

The attached project proposal and workbook remain source documents; their planned activities do not count as execution evidence by themselves.
