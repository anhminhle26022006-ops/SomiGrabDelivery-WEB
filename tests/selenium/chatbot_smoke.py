"""Selenium UI smoke test for the real customer assistant template and JS.

The local HTTP server renders the PHP test fixture, serves repository assets,
and mocks only the assistant API. No provider request or application DB write
is made by this browser test.
"""

from __future__ import annotations

import json
import os
import subprocess
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlsplit

from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait


ROOT = Path(__file__).resolve().parents[2]
PHP = os.environ.get("SOMI_TEST_PHP", "php")
requests: list[dict[str, object]] = []


class Handler(BaseHTTPRequestHandler):
    def log_message(self, _format: str, *_args: object) -> None:
        return

    def _send(self, status: int, body: bytes, content_type: str) -> None:
        self.send_response(status)
        self.send_header("Content-Type", content_type)
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self) -> None:
        request = urlsplit(self.path)
        if request.path in ("", "/"):
            rendered = subprocess.run(
                [
                    PHP,
                    "-r",
                    "$_SERVER['REQUEST_URI']='/__workspace-test';"
                    "parse_str($argv[1],$_GET);$_GET['role']='customer';"
                    "require 'tests/workspace_render_fixture.php';",
                    request.query,
                ],
                cwd=ROOT,
                capture_output=True,
                check=True,
            ).stdout
            self._send(200, rendered, "text/html; charset=utf-8")
            return

        if request.path.startswith("/public/assets/"):
            relative = request.path.lstrip("/")
            asset = (ROOT / relative).resolve()
            if ROOT not in asset.parents or not asset.is_file():
                self._send(404, b"not found", "text/plain; charset=utf-8")
                return
            media = "text/plain; charset=utf-8"
            if asset.suffix == ".css":
                media = "text/css; charset=utf-8"
            elif asset.suffix == ".js":
                media = "application/javascript; charset=utf-8"
            elif asset.suffix == ".svg":
                media = "image/svg+xml"
            self._send(200, asset.read_bytes(), media)
            return

        self._send(200, b'{"items":[]}', "application/json")

    def do_POST(self) -> None:
        length = int(self.headers.get("Content-Length", "0"))
        body = self.rfile.read(length)
        try:
            payload = json.loads(body or b"{}")
        except json.JSONDecodeError:
            payload = {}
        if urlsplit(self.path).path.endswith("/assistant.php"):
            requests.append(payload)
            result = {"answer": "Selenium fixture answer <img src=x onerror=alert(1)>"}
            self._send(200, json.dumps(result).encode(), "application/json; charset=utf-8")
            return
        self._send(200, b'{"items":[]}', "application/json")


def main() -> int:
    server = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    driver = None
    checks: list[dict[str, object]] = []
    output = Path(os.environ.get("SOMI_AUDIT_OUTPUT", ROOT / "tests/.runtime/selenium"))
    output.mkdir(parents=True, exist_ok=True)
    try:
        options = webdriver.ChromeOptions()
        options.add_argument("--headless=new")
        options.add_argument("--window-size=1440,1000")
        options.add_argument("--disable-gpu")
        driver = webdriver.Chrome(options=options)
        driver.execute_cdp_cmd(
            "Page.addScriptToEvaluateOnNewDocument",
            {"source": "localStorage.setItem('somi-language','vi');"},
        )
        wait = WebDriverWait(driver, 10)
        driver.get(f"http://127.0.0.1:{server.server_port}/?page=customer&view=assistant")
        message = wait.until(EC.visibility_of_element_located((By.ID, "ca-message")))
        send = driver.find_element(By.CSS_SELECTOR, "[data-send]")

        message.send_keys("   ")
        send.click()
        checks.append({"name": "blank input does not call API", "pass": len(requests) == 0})

        message.clear()
        message.send_keys("  How to use a voucher?  ")
        send.click()
        wait.until(
            EC.text_to_be_present_in_element(
                (By.CSS_SELECTOR, "[data-assistant]"),
                "Selenium fixture answer <img src=x onerror=alert(1)>",
            )
        )
        checks.append(
            {
                "name": "question is trimmed and sent once",
                "pass": len(requests) == 1
                and requests[0].get("message") == "How to use a voucher?",
            }
        )
        checks.append(
            {
                "name": "provider HTML is rendered as text",
                "pass": driver.find_elements(By.CSS_SELECTOR, "[data-assistant] img") == [],
            }
        )
        driver.save_screenshot(str(output / "chatbot-desktop.png"))
        driver.set_window_size(390, 844)
        driver.save_screenshot(str(output / "chatbot-mobile.png"))

        result = {
            "checks": checks,
            "count": len(checks),
            "passed": sum(bool(check["pass"]) for check in checks),
            "provider_requests": 0,
            "database_writes": 0,
            "scope": "real PHP fixture/template/JS; local HTTP and mocked assistant API",
        }
        (output / "selenium-chatbot.json").write_text(
            json.dumps(result, ensure_ascii=False, indent=2) + "\n", encoding="utf-8"
        )
        print(json.dumps(result, ensure_ascii=False))
        return 0 if all(check["pass"] for check in checks) else 1
    finally:
        if driver is not None:
            driver.quit()
        server.shutdown()
        server.server_close()
        thread.join(timeout=2)


if __name__ == "__main__":
    raise SystemExit(main())
