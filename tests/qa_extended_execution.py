"""Run extended isolated service/concurrency checks, retaining failures and all logs."""
import os,subprocess,json,datetime
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];OUT=Path(os.environ.get('SOMI_QA_EXTENDED_OUTPUT','artifacts/qa-extended'));OUT.mkdir(parents=True,exist_ok=True);PHP=os.environ.get('SOMI_TEST_PHP','php')
if os.environ.get('SOMI_ALLOW_TEST_SCHEMA')!='1' or os.environ.get('SOMI_DB_HOST') not in ['127.0.0.1','localhost']:raise SystemExit('Extended suite requires explicitly isolated local PostgreSQL, never a shared application database.')
env=dict(os.environ,GEMINI_API_KEY='',RESEND_API_KEY='',SOMI_STORAGE_DRIVER='local',SOMI_STORAGE_PROVIDER='filesystem');results=[]
for name,args in [('flow',['tests/qa_flow_cases.php']),('rating-policy',['tests/qa_rating_policy.php']),('delivery',['tests/shipper_delivery.php']),('scheduled',['tests/scheduled_pickups.php']),('pickup',['tests/pickup_schedule_matching.php']),('dispatch-race',['tests/open_dispatch_race.php','--isolated']),('order-regression',['tests/customer_orders.php']),('payment-worker',['tests/person1_backend.php'])]:
 env['SOMI_QA_CHECK_LOG']=str((OUT/(name+'.assertions.json')).resolve());started=datetime.datetime.now(datetime.timezone.utc).isoformat()
 try:r=subprocess.run([PHP,*args],cwd=ROOT,env=env,capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=240);code=r.returncode;stdout=r.stdout;stderr=r.stderr
 except subprocess.TimeoutExpired:code=124;stdout='';stderr='Isolated test timed out.'
 (OUT/(name+'.stdout.log')).write_text(stdout,encoding='utf-8');(OUT/(name+'.stderr.log')).write_text(stderr,encoding='utf-8');results.append(dict(name=name,exit_code=code,pass_=code==0,started_utc=started));print(name,code,flush=True)
(OUT/'summary.json').write_text(json.dumps(dict(checks=results,passed=sum(x['pass_'] for x in results),total=len(results),live_provider_calls=0,application_table_writes=0),indent=2),encoding='utf-8');raise SystemExit(1 if any(not x['pass_'] for x in results) else 0)
