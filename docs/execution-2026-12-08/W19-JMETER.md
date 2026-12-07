# W19 — JMeter performance work

## Completed locally

- Installed and verified Apache JMeter 5.6.3.
- Added `tests/performance/jmeter-local-fixture.jmx` and a loopback-only runner.
- Ran one virtual user for ten `GET /health` requests against a disposable HTTP fixture bound to `127.0.0.1`.
- Result: 10/10 samples succeeded, 0 errors; min 1 ms, p50 1 ms, p95 26 ms, max 26 ms, active-window throughput 238.095 samples/second. The short fixture run is not stable enough to use as an application SLO.

## Boundary

The fixture returns a small static JSON response. These measurements validate the JMeter plan and runner only; they are not SOMI application, staging, or production performance results. No application SLA was approved, so no claim about SOMI response time or capacity is made. A representative run still needs an approved isolated staging URL, an agreed load profile and accepted thresholds.

Evidence: `tests/performance/jmeter-local-fixture.jmx`, `tests/performance/run_jmeter_fixture.py`, and `evidence/jmeter-fixture/`.
