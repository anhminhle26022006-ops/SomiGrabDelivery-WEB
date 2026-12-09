# QA/QC status update — 09/12/2026

This update supersedes the older snapshots below for current code, branch, CI, Sonar and Gemini status. Historical assignment rows remain context and are not current acceptance claims.

## Current verified state

- Follow-up code is pushed on `MINH-ANH` as `e26bd74`; `dev` and `main` were fast-forwarded to `cd5e573` before this QA follow-up.
- GitHub Actions run [#24](https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/actions/runs/48290008378) completed successfully on `e26bd7413fb57a3439a2d1094bce0ed40f443af2`: syntax/unit and integration/browser jobs passed. Sonar analysis was **skipped** because `SONAR_ENABLED=true` and the `SONAR_TOKEN` secret are not configured for Actions; this run does not prove a Sonar Quality Gate pass.
- The CA-bundle coverage follow-up is pushed as `b0069a5` and verified by GitHub Actions run [#26](https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/actions/runs/48293721243): syntax/unit and integration/browser jobs passed; Sonar analysis was again skipped.
- Run #24 executed 150 canonical cases: 133 Pass, 16 Blocked, 1 Partial. The 16 blockers are the 11 live Gemini probes (provider HTTP 503/429), TC-I-019 (three-role staging flow), and TC-Q-010–Q-012 plus TC-Q-014 (isolated performance/cold-start/deployment/review prerequisites). TC-Q-013 remains Partial pending independent retest and severity/exit-criteria review. The register does not mark any of these as passed.
- CI Clover coverage in run #26 was 67.63% (1,949/2,882 executable lines across 66 files). This is the collected overall fixture coverage, not Sonar's separate New Code metric; the latest source scan and Quality Gate remain unverified until Sonar analysis runs with configured credentials and the gate conditions pass.
- Run #24 also passed 11 database checks, 101 isolated API/SQL assertions, 4 browser regression checks, 3 Selenium assistant checks, and the 10-request JMeter loopback fixture (0 failures). These results cover local isolated fixtures, not live staging or production behavior.
- A follow-up test exercises both empty and configured `GEMINI_CA_BUNDLE` cURL options without contacting Google. The local chatbot suite passes 31/31, and run #26 passed its pure suite with zero provider requests.
- Existing code commit `b165b0f` fixes the two Sonar bugs in the supplied screenshot: the Voucher browser test now awaits submission through a bounded waiter, and the HTML fixture has a title.
- Local checks before this follow-up: lint 2/2, pure suite 7/7, browser suite 4/4 after installing its locked Playwright dependency. Earlier GitHub Actions run 20 on `b165b0f` passed both jobs across database/HTTP, case execution, browser, Selenium, JMeter and UI matrix.
- Newman collection: 3/3 requests and 6/6 assertions against local fixtures.
- Anonymous SonarCloud `sinceLeakPeriod` query confirmed exactly 12 New Code issues on the analyzed `main@d3f7da6`: 10 workflow security findings and the same 2 fixture bugs. This follow-up fixes the workflow findings, scopes tests and SQL correctly, and adds Clover export to CI; a new Sonar analysis is still required to verify the gate.
- Gemini API key and HTTPS connectivity were confirmed by a read-only Models API response (HTTP 200). Latest full live run attempted 11 synthetic prompts and received 11 provider errors (HTTP 503/429); none passed. Evidence is `docs/execution-2026-12-09/evidence/gemini-live/results.json`. The full 150-case index has not yet been regenerated with this live evidence.
- CI regenerated the 150-case register in run #24. Its counts match the latest totals above. The CI artifact did not contain the live Gemini report, so those 11 rows remain Blocked without CI evidence; a separate live run recorded HTTP 503/429 outcomes. Blocked/Partial cases are not counted as passes.

## Changes in this follow-up

- Pin GitHub Actions to full commit SHAs, require HTTPS on download redirects, disable npm lifecycle scripts, use local Playwright binary, require wheel-only Selenium installation, and replace literal fixture DB passwords with per-run values.
- Add `sonar-project.properties` with explicit source/test scope, PHP Clover import, and no PL/SQL parsing for PostgreSQL `.sql` files.
- Enable isolated Xdebug collection in CI and export a Clover report; a local exporter smoke check produced valid XML, and run #24 verified collection and import-file generation.
- Add an optional SonarCloud CI job gated by repository variable `SONAR_ENABLED=true` and secret `SONAR_TOKEN`; it waits for the Quality Gate.
- Add `GEMINI_CA_BUNDLE` support and a live semantic runner that records provider failures as Blocked instead of substituting mocks.
- Cover the optional CA-bundle configuration path in the chatbot unit suite without making a provider request.
- Initial GitHub Actions run 23 had no jobs because YAML rejected the unquoted pip `--only-binary=:all:` flag. That line is now quoted, `actionlint` passes, and run #24 passed.

## Remaining acceptance requirements

- SonarCloud still needs a fresh analysis. To enable the CI job, configure repository Actions variable `SONAR_ENABLED=true` and secret `SONAR_TOKEN`; never put the token in source or chat. The scan must confirm coverage >=80%, Security A and Reliability A.
- All 11 live Gemini semantic probes are still blocked by Google's HTTP 503/429 responses. Retry after the provider/quota is available, then regenerate the case index from the resulting report.
- TC-I-019 and Q10–Q12 require an isolated deployed staging environment, accounts and load profile; the known Render environment is shared/real-data. Q13 needs independent retest; Q14 needs a real reviewer and user acceptance.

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
