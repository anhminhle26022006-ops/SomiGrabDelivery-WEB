"""Reproducible local/CI checks. Database suites require isolated fixture opt-in."""
import argparse,datetime,json,os,shutil,subprocess,sys
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
p=argparse.ArgumentParser();p.add_argument('--suite',choices=['lint','pure','database','browser','all'],default='pure');p.add_argument('--php',default='php');p.add_argument('--output',default='artifacts');a=p.parse_args();OUT=Path(a.output);OUT.mkdir(parents=True,exist_ok=True)
env=dict(os.environ,SOMI_TEST_PHP=a.php,GEMINI_API_KEY='',RESEND_API_KEY='');results=[]
def run(name,command):
 start=datetime.datetime.now(datetime.timezone.utc);r=subprocess.run(command,cwd=ROOT,env=env,capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=300)
 (OUT/(name+'.stdout.log')).write_text(r.stdout,encoding='utf-8');(OUT/(name+'.stderr.log')).write_text(r.stderr,encoding='utf-8');results.append({'name':name,'command':command,'exit_code':r.returncode,'pass':r.returncode==0,'started_utc':start.isoformat()});return r
version=run('runtime',[a.php,'-r','echo PHP_MAJOR_VERSION,".",PHP_MINOR_VERSION;']);
if version.stdout.strip()!='8.3':raise SystemExit('PHP8.3 required; see W01 runbook.')
if a.suite in ['all','lint']:
 phpfiles=sorted({*ROOT.glob('app/**/*.php'),*ROOT.glob('public/**/*.php'),*ROOT.glob('bin/**/*.php'),ROOT/'index.php'})
 # One process per source is portable across Windows and Linux; no shell expansion.
 errors=[]
 for f in phpfiles:
  r=subprocess.run([a.php,'-l',str(f)],capture_output=True,text=True,encoding='utf-8',errors='replace')
  if r.returncode:errors.append({'file':str(f.relative_to(ROOT)),'error':r.stderr})
 jsfiles=sorted(ROOT.glob('public/assets/js/**/*.js'))
 for f in jsfiles:
  r=subprocess.run(['node','--check',str(f)],capture_output=True,text=True,encoding='utf-8',errors='replace')
  if r.returncode:errors.append({'file':str(f.relative_to(ROOT)),'error':r.stderr})
 (OUT/'lint.json').write_text(json.dumps({'php_files':len(phpfiles),'js_files':len(jsfiles),'errors':errors},indent=2)+'\n');results.append({'name':'lint','pass':not errors,'exit_code':int(bool(errors))})
if a.suite in ['all','pure']:
 for f in ['environment.php','domain_entities.php','order_schedule.php','sepay.php','voucher_input.php','chatbot.php','exp05_refactor.php']:run('pure-'+Path(f).stem,[a.php,'tests/'+f])
if a.suite in ['all','database']:
 if env.get('SOMI_ALLOW_TEST_SCHEMA')!='1':raise SystemExit('SOMI_ALLOW_TEST_SCHEMA=1 is required for TEMP/isolated schema tests; never run against application tables.')
 run('health-config-077',[sys.executable,'tests/health_config.py'])
 env.update(SOMI_REVIEW_RACE_FIXTURE='1',SOMI_VOUCHER_RACE_FIXTURE='1')
 for f in ['vouchers.php','sqa_qc_migration.php','zero_amount_payment.php','customer_reviews.php','customer_reviews_concurrency.php','vouchers_concurrency.php','customer_orders.php','person1_backend.php','three_module_integration.php']:run('db-'+Path(f).stem,[a.php,'tests/'+f])
 env['SOMI_MODULE_HTTP_OUTPUT']=str((OUT/'modules-http.json').resolve());run('http-modules',[sys.executable,'tests/module_http.py'])
 for case in ('063','080','079','078'):
  run('local-TC-FULL-'+case,[a.php,'tests/full_local.php',case])
if a.suite in ['all','browser']:
 for name,f in [('voucher','admin_vouchers_browser.cjs'),('rating','customer_review_browser.cjs'),('chatbot','chatbot_browser.cjs')]:
  env['SOMI_AUDIT_OUTPUT']=str((OUT/('browser-'+name)).resolve());run('browser-'+name,['node','tests/'+f])
 env['SOMI_QA_UI_OUTPUT']=str(OUT.resolve())
 run('browser-order-display',['node','tests/qa_order_display.cjs'])
 run('browser-exp03',['node','tests/exp03_browser.cjs'])
 run('browser-full-local',['node','tests/full_local_browser.cjs'])
summary={'run_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'suite':a.suite,'checks':results,'passed':sum(r['pass'] for r in results),'total':len(results),'live_provider_calls':0,'note':'Browser API/model mocks; database tests use TEMP or dedicated schemas. Not live Render acceptance.'};(OUT/'summary.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2)+'\n',encoding='utf-8');print(json.dumps({'suite':a.suite,'passed':summary['passed'],'total':summary['total'],'output':str(OUT)}));raise SystemExit(0 if all(x['pass'] for x in results) else 1)
