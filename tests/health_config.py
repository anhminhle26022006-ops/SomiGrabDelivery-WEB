"""TC-FULL-077. Isolate test configuration from project secrets."""
import http.client
import os
from pathlib import Path
import shutil
import socket
import subprocess
import sys
import tempfile
import time

root = Path(__file__).resolve().parents[1]
apache = len(sys.argv) > 1
env = {k:v for k,v in os.environ.items() if not k.upper().startswith(('SOMI_', 'GEMINI_'))}
settings = dict(HOST='example.invalid', PORT='5432', NAME='fake_db', USER='fake_user',
                PASSWORD='SECRET_CANARY_077', SSLMODE='require')
with tempfile.TemporaryDirectory(dir=root.parent if apache else None) as folder:
    dest = Path(folder)
    for name in ['app/Config/environment.php','public/api/health.php','.htaccess']:
        (dest/name).parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(root/name, dest/name)
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    cmd = [os.environ.get('SOMI_TEST_PHP','php'),
           '-S',f'127.0.0.1:{port}']
    coverage = os.environ.get('SOMI_COVERAGE_DIR')
    if coverage and not apache:
        env['SOMI_COVERAGE_DIR'] = coverage
        bootstrap = dest/'tests/coverage/bootstrap.php'
        bootstrap.parent.mkdir(parents=True,exist_ok=True)
        shutil.copyfile(root/'tests/coverage/bootstrap.php',bootstrap)
        cmd[1:1] = ['-d','auto_prepend_file='+str(bootstrap)]
    if apache:
        conf = (root/'tests/health-xampp.conf').read_text()
        (dest/'local.conf').write_text(conf.replace('ROOT',dest.as_posix()).replace('18777',str(port)))
        cmd = [sys.argv[1],'-X','-f',str(dest/'local.conf')]
    p = subprocess.Popen(cmd,cwd=dest,env=env,stderr=subprocess.DEVNULL)
    try:
        for _ in range(40):
            if p.poll() is not None:
                raise RuntimeError('Server startup failed')
            try:
                socket.create_connection(('127.0.0.1',port),.3).close()
                break
            except OSError:
                time.sleep(.1)

        def case(label, code, method='GET', omit=None):
            data = ''.join(f'SOMI_DB_{k}={v}\n' for k,v in settings.items() if k!=omit)
            data += 'GEMINI_API_KEY=SECRET_CANARY_077\n'
            if label=='malformed':
                data += 'invalid line\n'
            (dest/'.env').write_text(data)
            c = http.client.HTTPConnection('127.0.0.1',port,timeout=4)
            path = '/health' if apache else '/public/api/health.php'
            c.request(method,path)
            r = c.getresponse()
            body = r.read()
            c.close()
            expected = b'{"status":"ok"}' if code==200 else b'{"status":"unavailable"}'
            if r.status!=code or body!=(expected if method=='GET' else b''):
                raise AssertionError(label)
            if 'no-store' not in r.getheader('Cache-Control','') or 'SECRET_CANARY' in str(r.getheaders()):
                raise AssertionError(label)
            print(label,method,path,r.status)

        case('complete',200)
        for key in settings:
            case('missing_'+key,503,omit=key)
        case('malformed',503)
        case('head',200,'HEAD')
        case('post',405,'POST')
        print('PASS 10/10')
    finally:
        p.terminate()
        p.wait(timeout=5)
