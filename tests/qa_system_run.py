"""Explicit local/mock whole-system regression. Never uses a developer's DB or keys."""
import os,json,subprocess,datetime,re
from pathlib import Path
R=Path(__file__).resolve().parents[1];OUT=Path(os.environ.get('SOMI_SYSTEM_OUTPUT','artifacts/system'));OUT.mkdir(parents=True,exist_ok=True)
PHP=os.environ.get('SOMI_TEST_PHP',str(R/'tests/.runtime/php83/php.exe'));mode=os.environ.get('SOMI_SYSTEM_MODE','local')
env=dict(os.environ,SOMI_TEST_PHP=PHP,GEMINI_API_KEY='',RESEND_API_KEY='',GEOAPIFY_API_KEY='',GEOAPIFY_BROWSER_API_KEY='',SUPABASE_URL='',SUPABASE_SECRET_KEY='',SUPABASE_SERVICE_ROLE_KEY='',SEPAY_ENVIRONMENT='sandbox',SEPAY_MERCHANT_ID='',SEPAY_SECRET_KEY='',SEPAY_IPN_SECRET='',SOMI_PUBLIC_URL='http://127.0.0.1',SOMI_STORAGE_DRIVER='local',SOMI_STORAGE_PROVIDER='filesystem',SOMI_DB_HOST='127.0.0.1',SOMI_DB_PORT=os.environ.get('SOMI_DB_PORT','1'),SOMI_DB_NAME=os.environ.get('SOMI_DB_NAME','unavailable_isolated_test'),SOMI_DB_USER='postgres',SOMI_DB_PASSWORD='fixture_ci_only',SOMI_DB_SSLMODE='disable',SOMI_DB_PERSISTENT='0',SOMI_DB_SET_SEARCH_PATH='0')
if mode=='database' and (env['SOMI_DB_NAME']!='somi_system_test' or env['SOMI_DB_PORT']!='5432' or os.environ.get('SOMI_ALLOW_TEST_SCHEMA')!='1'):raise SystemExit('Dedicated loopback somi_system_test database required.')
rows=[]
def run(name,cmd,scope):
 start=datetime.datetime.now(datetime.timezone.utc).isoformat();folder=OUT/name;folder.mkdir(exist_ok=True)
 e=dict(env,SOMI_AUDIT_OUTPUT=str(folder.resolve()),SOMI_QA_CHECK_LOG=str((folder/'assertions.json').resolve()))
 try:
  p=subprocess.run(cmd,cwd=R,env=e,capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=600 if name=='all-screen-smoke' else 240);code=p.returncode;stdout=p.stdout;stderr=p.stderr
 except subprocess.TimeoutExpired:code=124;stdout='';stderr='Timeout retained as failure; no result assumed.'
 (folder/'stdout.log').write_text(stdout,encoding='utf-8');(folder/'stderr.log').write_text(stderr,encoding='utf-8')
 row=dict(id=name,status='Pass' if code==0 else 'Fail',exit_code=code,scope=scope,evidence=[name+'/stdout.log',name+'/stderr.log'],started_utc=start);rows.append(row);print(name,row['status'],flush=True)
if mode=='local':
 for name in ['environment','domain_entities','order_schedule','sepay','voucher_input','chatbot','pricing_provider','geoapify_addresses','open_meteo','supabase_storage']:run('unit-'+name,[PHP,'tests/'+name+'.php'],'Real PHP logic with mock provider transports; no external calls')
 for name in ['geoapify_frontend','geoapify_maps']:run('unit-'+name,['node','tests/'+name+'.cjs'],'JS unit with mock DOM/maps')
 run('http-guards',['python','tests/person3_http.py'],'Real loopback HTTP anonymous origin/method/auth guards; no application DB access')
 for name in ['admin_flow_browser','person3_browser','bank_account_browser','shipper_storage_browser']:
  code=(R/('tests/'+name+'.cjs')).read_text(encoding='utf-8')
  code=code.replace("'C:/xampp/php/php.exe'","(process.env.SOMI_TEST_PHP||'php')")
  code=code.replace("channel:'chrome',", "...(process.env.SOMI_BROWSER_CHANNEL==='bundled'?{}:{channel:'chrome'}),")
  pos=code.find('await page.route(')
  if pos>=0:code=code[:pos]+"await page.route('**/*', route=>route.abort());\n"+code[pos:]
  capture="fs.mkdirSync(process.env.SOMI_AUDIT_OUTPUT,{recursive:true});for(const width of [390,1440]){await page.setViewportSize({width,height:1000});await page.screenshot({path:process.env.SOMI_AUDIT_OUTPUT+'/final-'+width+'.png',fullPage:true});}"
  code=code.replace('await browser.close();',capture+'await browser.close();')
  file=R/('tests/.runtime/system-'+name+'.cjs');file.parent.mkdir(parents=True,exist_ok=True);file.write_text(code,encoding='utf-8');run('ui-flow-'+name,['node',str(file)],'Existing action regression, real JS, mock API; external browser requests aborted')
 run('all-screen-smoke',['node','tests/qa_system_ui.cjs'],'Actual PHP templates/JS/CSS, mock API; screen smoke only, not full workflow acceptance')
elif mode=='database':
 for name in ['person1_backend','person1_scope','person3_backend','customer_orders','shipper_matching','shipper_dashboard','shipper_delivery','shipper_policy_workflows','scheduled_pickups','pickup_schedule_matching','manual_escrow','admin_console','admin_finance','admin_work_queue','migration_compat','zero_amount_payment','vouchers','customer_reviews','three_module_integration']:
  run('db-'+name,[PHP,'tests/'+name+'.php'],'Actual service and PostgreSQL TEMP tables; provider/file fixture where applicable')
 run('db-open-dispatch-race',[PHP,'tests/open_dispatch_race.php','--isolated'],'Parallel PHP workers with dedicated random schema')
 run('http-file-upload',['python','tests/person3_upload_http.py'],'Actual multipart HTTP upload/download/hash/retention against TEMP DB and temporary local files')
 run('auth-http',['python','tests/qa_system_auth.py'],'Actual auth endpoints and cookies, isolated test users/schema, no OTP or email delivery')
else:raise SystemExit('Invalid mode')
summary=dict(mode=mode,commit=os.environ.get('GITHUB_SHA','working-tree'),run_id=os.environ.get('GITHUB_RUN_ID','local'),checks=rows,passed=sum(x['status']=='Pass' for x in rows),total=len(rows),live_provider_calls=0,render_requests=0,note='Suite count is not individual test-case count. Baseline/addition mapping is separate. Failures retained.')
(OUT/'summary.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2),encoding='utf-8');raise SystemExit(int(any(x['status']=='Fail' for x in rows)))
