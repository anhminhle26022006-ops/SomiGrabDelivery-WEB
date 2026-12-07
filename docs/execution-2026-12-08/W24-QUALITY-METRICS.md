# W24 — Quality metrics from actual runs

As of 08/12/2026, local fixture evidence reports:

| Metric | Measured value | Denominator / source |
|---|---:|---|
| Combined local runner jobs | 17 passed, 0 failed | 17 checks in `evidence/local-suite/summary.json` |
| Named assertions across local suites | 494 passed, 0 failed | Script outputs in `evidence/local-suite/`; separate from designed test cases |
| HTTP/API fixture assertions | 58 passed, 0 failed | `modules-http.json`; synthetic sessions and isolated schema |
| Playwright UI assertions | 34 passed, 0 failed | Voucher 8, Rating 15, Chatbot 11; mocked APIs |
| Selenium UI smoke assertions | 3 passed, 0 failed | `evidence/selenium/selenium-chatbot.json`; mocked assistant API |
| JMeter fixture requests | 10 succeeded, 0 errors | One virtual user, 10 loops, local `/health` fixture only |
| Designed test cases fully executed | 0 of 150 | The supplied `execution-coverage.json` keeps every designed case `NOT_RUN_AS_FULL_DESIGNED_CASE` |
| Tracked prior defects | 8 logged as fixed and automatically retested | Historical `bug-log.json`; severity labels are absent, so no severity rate is calculated |

The first five rates describe these fixture runs, not whole-system acceptance. The JMeter latency/throughput values measure the temporary harness and must not be reported as SOMI application performance. No Critical/High open-defect count is inferred from a log without severity data.
