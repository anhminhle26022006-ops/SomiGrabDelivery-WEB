"""Exercise real API entry points without sessions, database writes or provider calls."""
import json
import os
from pathlib import Path
import socket
import subprocess
import time
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get('SOMI_TEST_PHP', 'C:/xampp/php/php.exe')
with socket.socket() as sock:
    sock.bind(('127.0.0.1', 0))
    port = sock.getsockname()[1]
base = f'http://127.0.0.1:{port}'
server = subprocess.Popen([PHP, '-d', 'display_errors=0', '-S', f'127.0.0.1:{port}', 'index.php'],
                          cwd=ROOT, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
results = []
try:
    for _ in range(50):
        if server.poll() is not None:
            raise RuntimeError('Audit server exited')
        try:
            with socket.create_connection(('127.0.0.1', port), timeout=.2):
                break
        except OSError:
            time.sleep(.1)
    for endpoint, method, expected in [
        ('customer/orders.php', 'GET', 401),
        ('customer/vouchers.php', 'POST', 401),
        ('customer/reviews.php', 'GET', 401),
        ('customer/reviews.php', 'POST', 401),
        ('customer/assistant.php', 'POST', 401),
        ('admin/vouchers.php', 'GET', 401),
        ('admin/vouchers.php', 'POST', 401),
    ]:
        request = urllib.request.Request(base + '/public/api/' + endpoint,
            data=b'{}' if method == 'POST' else None, method=method,
            headers={'Content-Type': 'application/json', 'Origin': base})
        try:
            response = urllib.request.urlopen(request, timeout=8)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            raw = response.read()
            try:
                payload = json.loads(raw)
            except (ValueError, UnicodeError):
                payload = None
            results.append({'endpoint': endpoint, 'method': method,
                'expected_status': expected, 'actual_status': response.status,
                'json_response': isinstance(payload, dict),
                'pass': response.status == expected and isinstance(payload, dict)})
finally:
    server.terminate()
    server.wait(timeout=5)

print(json.dumps({'checks': results, 'database_writes': 0, 'provider_requests': 0}, indent=2))
raise SystemExit(0 if all(item['pass'] for item in results) else 1)
