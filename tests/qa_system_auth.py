"""Real loopback authentication, using only disposable PostgreSQL accounts."""
import os,subprocess,json,tempfile,time,urllib.request,urllib.error,http.cookiejar,socket
from pathlib import Path
PHP=os.environ['SOMI_TEST_PHP'];fixture='tests/qa_system_auth_fixture.php';env=dict(os.environ,SOMI_TEST_ADMIN_FINANCE='1');out=Path(os.environ['SOMI_AUDIT_OUTPUT']);checks=[];server=None
def cli(mode):return subprocess.check_output([PHP,fixture,mode],env=env,text=True,encoding='utf-8')
def check(ok,label):
 checks.append(dict(name=label,pass_=bool(ok)))
 if not ok:raise AssertionError(label)
def request(name,data=None,method=None,origin=None):
 headers={'Content-Type':'application/json','Origin':origin or base};r=urllib.request.Request(base+'/public/api/auth/'+name+'.php',data=json.dumps(data).encode() if data is not None else None,headers=headers,method=method or ('POST' if data is not None else 'GET'))
 try:res=opener.open(r,timeout=15)
 except urllib.error.HTTPError as e:res=e
 return res.status,json.loads(res.read()),res.headers
try:
 schema=json.loads(cli('init'))['schema'];env['SOMI_SYSTEM_AUTH_SCHEMA']=schema
 with socket.socket() as s:s.bind(('127.0.0.1',0));port=s.getsockname()[1]
 base=f'http://127.0.0.1:{port}';jar=http.cookiejar.CookieJar();opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
 with tempfile.TemporaryDirectory(prefix='somi-auth-session-') as sessions:
  server=subprocess.Popen([PHP,'-d','session.save_path='+sessions,'-S',f'127.0.0.1:{port}',fixture],env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
  for _ in range(60):
   try:urllib.request.urlopen(base+'/health',timeout=1);break
   except urllib.error.URLError:time.sleep(.1)
  check(server.poll() is None,'fixture owns loopback server')
  check(request('login')[0]==405,'login requires POST')
  check(request('login',{})[0]==422,'missing credentials rejected')
  body={'identifier':'user2@example.invalid','password':'Fixture-Test-123!','role':'CUSTOMER'}
  check(request('login',body,origin='https://untrusted.invalid')[0]==403,'cross-origin login rejected')
  check(request('login',body|{'password':'incorrect'})[0]==401,'wrong password rejected')
  for role,num in [('ADMIN',1),('CUSTOMER',2),('SHIPPER',3)]:
   status,payload,headers=request('login',{'identifier':f'user{num}@example.invalid','password':'Fixture-Test-123!','role':role})
   check(status==200,role+' login succeeds with seeded user')
   check('httponly' in headers.get('Set-Cookie','').lower(),role+' cookie is HttpOnly')
   check(request('profile')[0]==200,role+' authenticated profile readable')
   check(request('logout',{})[0]==200,role+' logout succeeds')
   check(request('profile')[0]==401,role+' logout revokes session access')
  check(request('login',body|{'role':'ADMIN'})[0]==401,'customer cannot select admin workspace')
  cli('suspend');check(request('login',body)[0]==401,'suspended account denied')
finally:
 if server:server.terminate();server.wait(timeout=5)
 if env.get('SOMI_SYSTEM_AUTH_SCHEMA'):cli('cleanup')
 (out/'auth-checks.json').write_text(json.dumps(dict(checks=checks,scope='Actual login/logout/profile on isolated seeded users; signup/OTP/password reset not executed here'),indent=2),encoding='utf-8')
print(json.dumps(dict(passed=len(checks),checks=checks)))
