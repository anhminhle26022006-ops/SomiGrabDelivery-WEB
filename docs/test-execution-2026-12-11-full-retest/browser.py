import os,sys,json,subprocess,datetime,socket,hashlib
from pathlib import Path
root=Path.cwd(); out=root/'outputs/full-retest-20261210'; data=out/'pgdata'; bin=root/'tests/.runtime/acceptance-local/pgsql/bin'; php=root/'tests/.runtime/php83/php.exe'
flags=subprocess.CREATE_NO_WINDOW
commit=subprocess.check_output(['git','rev-parse','HEAD'],text=True).strip()
env=dict(os.environ,SOMI_DB_HOST='127.0.0.1',SOMI_DB_PORT='55439',SOMI_DB_NAME='somi_full_test',SOMI_DB_USER='postgres',SOMI_DB_PASSWORD='fixture_local_only',SOMI_DB_SSLMODE='disable',SOMI_ALLOW_TEST_SCHEMA='1',SOMI_STORAGE_DRIVER='local',SOMI_STORAGE_PROVIDER='filesystem',GEMINI_API_KEY='',RESEND_API_KEY='',SOMI_PAYOUT_MODE='manual')
def run(name,args):
 started=datetime.datetime.now(datetime.timezone.utc).isoformat()
 with (out/(name+'.stdout.log')).open('w',encoding='utf-8') as stdout, (out/(name+'.stderr.log')).open('w',encoding='utf-8') as stderr:
  p=subprocess.run([str(a) for a in args],env=env,cwd=root,stdout=stdout,stderr=stderr,timeout=240,creationflags=flags)
 r=dict(name=name,commit=commit,started_utc=started,finished_utc=datetime.datetime.now(datetime.timezone.utc).isoformat(),exit_code=p.returncode,status='PASS' if p.returncode==0 else 'FAIL',command=[str(a) for a in args],stdout=name+'.stdout.log',stderr=name+'.stderr.log')
 print(name,r['status'],flush=True);return r

env.update(SOMI_TEST_PHP=str(php),PYTHONIOENCODING='utf-8',SOMI_PHONE_OTP_MODE='demo',SOMI_DB_PERSISTENT='0',SOMI_DB_SET_SEARCH_PATH='0')

env.update(NODE_PATH='C:/Users/My PC/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules',PLAYWRIGHT_BROWSERS_PATH=str(Path(os.environ['LOCALAPPDATA'])/'ms-playwright'),SOMI_BROWSER_CHANNEL='chrome',SOMI_QA_UI_OUTPUT=str(out/'ui-matrix'))
results=[]
for name,file in [('person3-browser','tests/.runtime/system-person3_browser.cjs'),('bank-browser','tests/.runtime/system-bank_account_browser.cjs'),('admin-browser','tests/.runtime/system-admin_flow_browser.cjs'),('shipper-storage-browser','tests/.runtime/system-shipper_storage_browser.cjs'),('qa-ui-matrix','tests/qa_ui_matrix.cjs')]:
 env['SOMI_AUDIT_OUTPUT']=str(out/name);Path(env['SOMI_AUDIT_OUTPUT']).mkdir(exist_ok=True)
 try:results.append(run(name,['node',file]))
 except Exception as e:results.append(dict(name=name,status='ERROR',error=str(e),commit=commit))
 (out/'browser-results.json').write_text(json.dumps(dict(commit=commit,suites=results),indent=2),encoding='utf-8')

