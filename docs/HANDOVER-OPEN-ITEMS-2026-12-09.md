# SOMI QA/QC handover — 09/12/2026

This note is for the next developer/QA owner. It distinguishes completed local/CI checks from work that remains blocked or failed. Do not treat a mock, fixture, or historical report as live acceptance.

## Repository snapshot

- Repository: `anhminhle26022006-ops/SomiGrabDelivery-WEB`.
- Current branch: `MINH-ANH`, HEAD `065592f7a29341abf73de33c1dcb70af16fcb517`; pushed to `origin/MINH-ANH`. This handover document is a new local file and has not been committed.
- Latest feature commits on `MINH-ANH`: `79aba43` (customer voucher picker and FAQ fallback), `7c1d3b7` (Gemini HTTPS CA setup and live-runner fallback detection), `065592f` (safe cURL error-number logging).
- `origin/dev` and `origin/main` are both at `cd5e57313b2a18b369409f4f6fd3cae0cd215b42`; they do not contain the three commits above. Local `main` is stale at `3ca2485` and reports 27 commits behind `origin/main`.
- Nothing from this HEAD was deployed. Verify which branch the hosted service deploys before attributing its UI to this code.

## Most recent CI result — fix this first

GitHub Actions run [#30](https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/actions/runs/48305534972), on HEAD `065592f`, **failed**. This happened after the three commits above; run #26 is older evidence and is not a pass for this HEAD.

1. `syntax-and-unit`: source syntax and the pure suite (7/7) passed. The `php -n tests/qa_no_curl.php` step failed with exit 255. That script still expects the old `GEMINI_CLIENT_UNAVAILABLE` 503 exception. The new no-cURL path returns FAQ fallback, and `php -n` also disables mbstring while the fallback calls `mb_strtolower`; update the test/runtime contract and ensure the fallback works in the no-cURL fixture.
2. `integration-and-browser`: isolated DB/HTTP checks failed. The PostgreSQL log shows `relation "order_quotes" does not exist` when the new voucher service test inserts a quote. `tests/vouchers.php` creates the feature migration schema but does not create the customer-order `order_quotes` table. The failed assertion aborts the test transaction; later voucher seed attempts then log duplicate-code errors. Add a temporary `order_quotes` fixture with the required columns before exercising `availableForQuote`, and keep tests isolated.
3. The case-ID execution was skipped after the DB/HTTP failure, and the 150-case indexing step failed. Re-run it after the two failures above are fixed and inspect the generated register.
4. Extended service/concurrency cases, browser UI matrix, Selenium assistant smoke, JMeter loopback smoke, and Clover export completed successfully in run #30. Coverage exported as **67.25% (1,986 / 2,953 executable lines, 66 files)**. This is overall fixture coverage, not Sonar New Code coverage or a Quality Gate pass.
5. `sonar-analysis` was skipped. No Quality Gate result exists for this HEAD.

## 150-case run and outstanding cases

The latest full index recorded in `docs/QAQC-UPDATED-STATUS.md` is run #24 on older commit `e26bd74`: **133 Pass, 16 Blocked, 1 Partial**. These counts are historical relative to HEAD `065592f`; regenerate the register after fixing CI.

- The 16 blocked cases were 11 live Gemini probes (provider HTTP 503/429), `TC-I-019` (three-role isolated staging flow), `TC-Q-010`–`TC-Q-012` (isolated performance/cold-start/deployment prerequisites), and `TC-Q-014` (review/acceptance prerequisites).
- `TC-Q-013` was Partial, awaiting independent retest and severity/exit-criteria review.
- The previous full run must not be represented as 150 passed. Blocked and Partial remain open until rerun evidence satisfies each case.

## SonarCloud / Quality Gate

- The user's earlier SonarCloud screenshot for `main@d3f7da6` showed Quality Gate **Failed**: Reliability `E`, Security `C`, and new-code coverage `0.0%` against `>=80%`.
- A later status report says code fixes addressed 10 workflow security findings and two fixture findings, but no fresh analysis has confirmed that the gate now passes.
- In CI, `sonar-analysis` is gated by repository variable `SONAR_ENABLED == 'true'` and requires repository secret `SONAR_TOKEN`. Run #30 skipped the job. Verify both settings and confirm the secret belongs to the correct SonarCloud project; never place it in Git or a report.
- Earlier CLI output reported that manual analysis conflicted with SonarCloud Automatic Analysis. Verify the project's analysis mode before rerunning the manual scanner; avoid running both modes concurrently.
- CI coverage from run #30 is 67.25% overall. Sonar's new-code coverage is a separate metric and remains unknown until a fresh scan completes.

## Postman, security, staging, and performance

- The Newman collection completed **3/3 requests and 6/6 assertions against local fixtures** per the latest QA status. This does not mean the collection was run in the signed-in Postman UI against a test deployment. Authenticated Postman UI execution remains open and needs separate admin/customer test sessions.
- Local HTTP/API fixture checks were previously 58/58, but the latest run #30 DB/HTTP job failed; rerun before citing the prior total as current.
- OWASP ZAP 2.17.1 is installed, but no active scan was run. The known Render service was described as shared/containing real data. Do not run ZAP, order/payment mutations, load tests, concurrency tests, fault injection, or live Gemini probes against that service.
- No isolated staging service with synthetic DB/storage, provider sandboxes, test accounts, cleanup plan, and approved load profile has been confirmed. This blocks `TC-I-019`, the relevant Q performance/deployment cases, authenticated Postman, ZAP, and full shipping E2E.
- Independent teammate review and final user acceptance are still pending.

## Gemini status

- The repository's `docs/execution-2026-12-09/evidence/gemini-live/results.json` records 11 requests, **0 Pass / 0 Fail / 11 Blocked**, with provider HTTP 503 for all 11 probes. The earlier QA status summarized provider responses as 503/429.
- The local ignored `.env` currently has a Gemini key and CA bundle configured. A separate one-prompt request from the Codex execution environment, using the CA bundle, timed out after 35 seconds with HTTP 0. That only proves the test environment got no HTTP response; it does not determine whether the hosted service can connect or whether the key is valid.
- New unit tests passed 32/32 for the FAQ fallback and transport contract, but they made zero real Gemini requests. The live runner now marks fallback text as `BLOCKED` so FAQ output cannot be counted as model success.
- After fixing CI, run `php tests/gemini_live_semantic.php` only from an environment with outbound HTTPS and a valid key/quota. Record actual status codes and regenerate the case index. Do not copy `.env` into Git or expose the key.

## Voucher picker changes on `MINH-ANH`

The customer order form now asks the backend for eligible vouchers and displays selectable offer cards instead of a manual code field. The server recalculates and revalidates the selected voucher at quote creation. Chatbot FAQ guidance was updated accordingly. UI syntax/unit checks passed locally, but the new quote-backed voucher eligibility test is part of the CI failure above and needs to pass before acceptance.

## Suggested next sequence

1. Fix `tests/qa_no_curl.php` plus mbstring behavior under `php -n`.
2. Create the missing temporary `order_quotes` table in `tests/vouchers.php`; rerun voucher and HTTP/database suites, then resolve any remaining fixture failures.
3. Rerun GitHub Actions on `MINH-ANH`; require both main jobs and the 150-case index to pass before relying on the report.
4. Enable Sonar analysis with the correct project mode and GitHub variable/secret; fix current Quality Gate findings from the new scan and confirm coverage requirements.
5. Obtain isolated staging and approvals; run the blocked Postman/ZAP/E2E/performance work and 11 live Gemini semantic probes there.
6. Obtain independent review and user acceptance. Only then decide whether to merge `MINH-ANH` into `dev`/`main` and deploy.

## Evidence references

- Current earlier status report: `docs/QAQC-UPDATED-STATUS.md` (its run #24/#26 figures predate this HEAD).
- Historical task evidence and boundaries: `docs/execution-2026-12-08/` and `docs/execution-2026-12-05/`.
- Live Gemini report: `docs/execution-2026-12-09/evidence/gemini-live/results.json`.
- Gemini setup: `docs/GEMINI-SETUP.md`.
