"""Run the JMeter plan against a disposable HTTP fixture on loopback only."""

from __future__ import annotations

import csv
import json
import math
import os
import subprocess
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path


ROOT = Path(__file__).resolve().parents[2]
PLAN = Path(__file__).with_name("jmeter-local-fixture.jmx")
JMETER = Path(
    os.environ.get(
        "SOMI_JMETER",
        r"C:\Users\ACER\AppData\Local\Programs\Somi-QA-Tools\apache-jmeter-5.6.3\apache-jmeter-5.6.3\bin\jmeter.bat",
    )
)
OUTPUT = Path(os.environ.get("SOMI_JMETER_OUTPUT", ROOT / "artifacts/jmeter-fixture"))
OUTPUT.mkdir(parents=True, exist_ok=True)
sample_count = 0
counter_lock = threading.Lock()


class Handler(BaseHTTPRequestHandler):
    def log_message(self, _format: str, *_args: object) -> None:
        return

    def do_GET(self) -> None:
        global sample_count
        if self.path != "/health":
            self.send_error(404)
            return
        with counter_lock:
            sample_count += 1
        payload = b'{"ok":true,"scope":"fixture-only"}'
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)


def percentile(values: list[int], fraction: float) -> int:
    return sorted(values)[max(0, math.ceil(len(values) * fraction) - 1)]


def main() -> int:
    if not JMETER.is_file():
        raise SystemExit(f"JMeter CLI not found: {JMETER}")
    server = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    jtl = OUTPUT / "results.jtl"
    jtl.unlink(missing_ok=True)
    started = time.monotonic()
    try:
        command = [
            "cmd.exe",
            "/d",
            "/c",
            str(JMETER),
            "-j",
            str(OUTPUT / "jmeter.log"),
            "-n",
            "-t",
            str(PLAN),
            "-Jtarget_port",
            str(server.server_port),
            "-Jthreads",
            "1",
            "-Jloops",
            "10",
            "-l",
            str(jtl),
        ]
        run = subprocess.run(command, cwd=ROOT, capture_output=True, text=True, timeout=120)
    finally:
        server.shutdown()
        server.server_close()
        thread.join(timeout=2)
    duration = time.monotonic() - started
    (OUTPUT / "jmeter.stdout.log").write_text(run.stdout, encoding="utf-8")
    (OUTPUT / "jmeter.stderr.log").write_text(run.stderr, encoding="utf-8")
    samples: list[dict[str, str]] = []
    if jtl.is_file():
        with jtl.open(encoding="utf-8-sig", newline="") as stream:
            samples = list(csv.DictReader(stream))
    elapsed = [int(row["elapsed"]) for row in samples if row.get("elapsed", "").isdigit()]
    failed = sum(row.get("success", "").lower() != "true" for row in samples)
    stamps = [int(row["timeStamp"]) for row in samples if row.get("timeStamp", "").isdigit()]
    active_span_ms = (
        max(int(row["timeStamp"]) + int(row["elapsed"]) for row in samples)
        - min(stamps)
        if stamps and elapsed
        else 0
    )
    result = {
        "jmeter_exit_code": run.returncode,
        "target": "http://127.0.0.1:<ephemeral-port>/health",
        "scope": "disposable loopback fixture only; not SOMI app/staging/production performance",
        "threads": 1,
        "loops": 10,
        "samples": len(samples),
        "fixture_requests_received": sample_count,
        "failures": failed,
        "elapsed_ms": {
            "min": min(elapsed) if elapsed else None,
            "p50": percentile(elapsed, 0.50) if elapsed else None,
            "p95": percentile(elapsed, 0.95) if elapsed else None,
            "max": max(elapsed) if elapsed else None,
        },
        "active_span_ms": active_span_ms,
        "throughput_samples_per_second": round(
            len(samples) / (active_span_ms / 1000), 3
        )
        if active_span_ms > 0
        else None,
        "wall_seconds": round(duration, 3),
        "passed": run.returncode == 0 and len(samples) == 10 and failed == 0 and sample_count == 10,
    }
    (OUTPUT / "summary.json").write_text(
        json.dumps(result, ensure_ascii=False, indent=2) + "\n", encoding="utf-8"
    )
    print(json.dumps(result, ensure_ascii=False))
    return 0 if result["passed"] else 1


if __name__ == "__main__":
    raise SystemExit(main())
