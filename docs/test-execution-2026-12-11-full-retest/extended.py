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
results=[]
try:
 r=run('extended-postgres-start',[bin/'pg_ctl.exe','-D',data,'-l',out/'postgres.log','-o','-h 127.0.0.1 -p 55439','-w','-t','30','start'])
 if r['exit_code']:raise RuntimeError('startup failed')
 jobs=['customer_orders','person1_backend','person1_scope','shipper_delivery','shipper_dashboard','admin_console','admin_finance','admin_work_queue','manual_escrow','scheduled_pickups','pickup_schedule_matching','customer_reviews','zero_amount_payment','migration_compat','sqa_qc_migration','three_module_integration','geoapify_addresses','pricing_provider','open_meteo','environment','order_schedule','sepay','vouchers','domain_entities']
 for name in jobs:
  env['SOMI_QA_CHECK_LOG']=str(out/(name+'.assertions.json'))
  results.append(run(name,[php,'tests/'+name+'.php']))
 for name in ['open_dispatch_race','customer_reviews_concurrency','vouchers_concurrency']:
  env['SOMI_QA_CHECK_LOG']=str(out/(name+'.assertions.json'))
  results.append(run(name,[php,'tests/'+name+'.php','--isolated']))
 for name in ['person3_http','person3_upload_http']:
  results.append(run(name,[sys.executable,'tests/'+name+'.py']))
finally:
 run('extended-postgres-stop',[bin/'pg_ctl.exe','-D',data,'-w','-t','30','stop','-m','fast'])
 (out/'extended-results.json').write_text(json.dumps(dict(commit=commit,suites=results),ensure_ascii=False,indent=2),encoding='utf-8')
