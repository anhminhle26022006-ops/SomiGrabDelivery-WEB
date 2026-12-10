# QAQC evidence, 10 December 2026

This folder contains local test evidence and UI screenshots. GitHub Actions run #57 at commit `92316df` on `dev` also completed all three jobs successfully, including isolated PostgreSQL/HTTP, the 150 canonical case runner, extended concurrency, browser and Selenium fixtures, JMeter loopback, coverage export, and Sonar Quality Gate. The run did not contact live Gemini or certify Render staging.

- `test-run-summary.json` lists the exact CI/local outcomes and remaining blockers.
- `ui-matrix/summary.json` records 48 automated UI combinations; the folder contains their screenshots.
- `verification/` contains local lint, pure-suite, and browser-suite logs.

The 80 additional `TC-FULL` cases in the workbook remain **Not Run**. The existing baseline register records 138/150 canonical cases as Pass and 12 as Blocked. A green workflow means the CI jobs completed; it does not convert case-level blockers or prove staging acceptance.
