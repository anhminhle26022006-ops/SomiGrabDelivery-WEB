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
with socket.socket() as s:
 if s.connect_ex(('127.0.0.1',55439))==0:raise SystemExit('Port already occupied; no existing server modified')
init={'exit_code':0} if (data/'PG_VERSION').exists() else run('initdb',[bin/'initdb.exe','-D',data,'-U','postgres','--auth=trust','--encoding=UTF8','--locale=C'])
if init['exit_code']:raise SystemExit(1)
started=False;results=[]
try:
 r=run('postgres-start',[bin/'pg_ctl.exe','-D',data,'-l',out/'postgres.log','-o','-h 127.0.0.1 -p 55439','-w','-t','30','start'])
 if r['exit_code']:raise RuntimeError('Postgres startup failed')
 started=True
 r=run('createdb',[bin/'createdb.exe','-h','127.0.0.1','-p','55439','-U','postgres','somi_full_test'])
 if r['exit_code']:raise RuntimeError('createdb failed')
 for name in ['person3_backend','shipper_matching','shipper_policy_workflows']:
  env['SOMI_QA_CHECK_LOG']=str(out/(name+'.assertions.json'))
  results.append(run(name,[php,'tests/'+name+'.php']))
finally:
 if started:run('postgres-stop',[bin/'pg_ctl.exe','-D',data,'-w','-t','30','stop','-m','fast'])
 (out/'suite-results.json').write_text(json.dumps(dict(commit=commit,environment='Fresh disposable PostgreSQL cluster on loopback 127.0.0.1:55439; TEMP tables; local storage; no live payment/model transports',suites=results),indent=2),encoding='utf-8')
