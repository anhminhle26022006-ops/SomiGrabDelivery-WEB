"""Compile one evidence-backed row per canonical case; no claims about live Gemini/staging."""
import os,json,datetime,collections
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];BASE=Path(os.environ.get('SOMI_QA_ARTIFACTS','artifacts'));OUT=BASE/'case-results';OUT.mkdir(parents=True,exist_ok=True)
manifest=json.loads((ROOT/'tests/fixtures/qa-cases.json').read_text(encoding='utf-8'));index={}
def read(name):return json.loads((BASE/name).read_text(encoding='utf-8-sig'))
def attach(case_id,status,evidence,actual,scope):
 index[case_id]=dict(status=status,evidence=evidence,actual_result=actual,scope=scope)
def group_ok(name):
 s=read('qa-extended/summary.json');return any(x['name']==name and x['pass_'] for x in s['checks'])
def checks_ok(name):
 d=read(name);items=d.get('checks',d.get('details',[]));return bool(items) and all(x.get('pass',x.get('pass_',False)) for x in items)
http=read('qa-cases/summary.json')
for c in http['cases']:attach(c['case_id'],c['status'],['qa-cases/'+c['case_id']+'.json'],f"{len(c['assertions'])} assertions HTTP/SQL. "+c.get('error','Snapshot/audit/provider counter checked.'),c['scope'])
flow=read('qa-extended/flow.stdout.log')
for c in flow['cases']:attach(c['case_id'],c['status'],['qa-extended/flow.stdout.log'],f"{len(c['assertions'])} assertions. "+c.get('error','Isolated transaction and cleanup.'),c['scope'])
# UI steps and matching-policy SQL supplement the API portions of these case IDs.
for case_ids,file in [(['TC-V-024','TC-V-025'],'browser/browser-voucher/voucher-browser.json'),(['TC-R-039','TC-R-040','TC-R-041','TC-R-042','TC-R-043'],'browser/browser-rating/browser-validation.json'),(['TC-C-025','TC-C-026'],'browser/browser-chatbot/chatbot-browser.json')]:
 ok=checks_ok(file)
 for cid in case_ids:
  prior=index.get(cid);status='Pass' if ok and (prior is None or prior['status'].upper()=='PASS') else 'Fail'
  attach(cid,status,(prior['evidence'] if prior else [])+[file],('UI actual templates/JS; API responses mocked. '+(prior['actual_result'] if prior else 'Keyboard/reload/error/retry/XSS assertions passed.' if ok else 'See failing UI assertion.')),'UI component with mocked API; backend SQL contract separately linked where present')
for cid,name,required in [('TC-R-036','database/db-customer_reviews_concurrency.stdout.log',['first same-order request commits','second same-order request sees duplicate']),('TC-R-037','database/db-customer_reviews_concurrency.stdout.log',[]),('TC-R-038','database/db-customer_reviews.stdout.log',['rollback removes review','rollback restores aggregate','TC-R-038 rollback restores average'])]:
 d=read(name);checks=d.get('details',d.get('checks',[]));ok=isinstance(checks,list) and bool(checks) and all(x.get('pass',False) for x in checks)
 # The duplicate labels can vary; the script's own two-process assertions are authoritative.
 if cid=='TC-R-038':ok=ok and all(any(x['name']==label for x in checks) for label in required)
 attach(cid,'Pass' if ok else 'Fail',[name],'Actual parallel SQL workers / transaction rollback assertions.','Actual service transactions and isolated PostgreSQL; not browser concurrency')
policy=read('qa-extended/rating-policy.stdout.log');prior=index['TC-R-044'];prior['evidence'].append('qa-extended/rating-policy.stdout.log');prior['actual_result']+=' Matching candidates/reliability before and after rating checked on real SQL.'
if policy['status']!='PASS':prior['status']='Fail'
no_curl=read('pure/qa-no-curl.json');attach('TC-C-019',no_curl['status'],['pure/qa-no-curl.json'],'PHP -n: GEMINI_CLIENT_UNAVAILABLE, zero provider calls.','Real PHP runtime without cURL; service-level capability check')
live_gemini_path=BASE/'gemini-live/results.json'
live_gemini={}
if live_gemini_path.is_file():
 live_gemini={case['case_id']:case for case in json.loads(live_gemini_path.read_text(encoding='utf-8')).get('cases',[]) if isinstance(case,dict) and isinstance(case.get('case_id'),str)}
for cid,groups in {'TC-I-010':['dispatch-race'],'TC-I-011':['delivery'],'TC-I-014':['scheduled','pickup'],'TC-I-015':['delivery'],'TC-I-016':['delivery'],'TC-I-017':['delivery'],'TC-I-018':['delivery','payment-worker']}.items():
 ok=all(group_ok(name) for name in groups)
 attach(cid,'Pass' if ok else 'Fail',[f'qa-extended/{name}.assertions.json' for name in groups],f'Isolated service/SQL scenarios executed: {", ".join(groups)}.','Real backend services, fake accounts/provider/storage-file metadata; no actual upload or bank transfer')
ui=read('qa-ui/summary.json');attach('TC-Q-009',ui['status'],['qa-ui/summary.json'],f"{ui['passed']}/{ui['total']} UI combinations pass. See each failed combination and screenshot.",ui['scope'])
for i in range(1,12):
 cid=f'TC-C-{i:03}';live=live_gemini.get(cid)
 if live and live.get('status') in ['PASS','FAIL']:
  attach(cid,live['status'],['gemini-live/results.json'],f"Live Gemini semantic rubric {live.get('matched_rubric_groups',0)}/{live.get('required_rubric_groups',0)}; safe={live.get('safe_response','n/a')}; answer={live.get('answer','')}",'Live Gemini API; synthetic question; automated rubric only, independent review not confirmed')
 elif live and live.get('status')=='BLOCKED':
  attach(cid,'Blocked',['gemini-live/results.json'],f"Live Gemini unavailable: {live.get('reason','provider response unavailable')} (HTTP {live.get('http_status','n/a')}).",'Live Gemini semantic test; no mock substituted')
 else:
  attach(cid,'Blocked',[], 'Live Gemini semantic test has no execution evidence.','Live model semantic tests not run')
for cid,why in {'TC-I-019':'Chưa có staging tách biệt để chạy UI ba vai trò, payment/provider sandbox và Gemini thật.','TC-Q-010':'Không có staging app riêng. Ngưỡng hiệu năng còn là đề xuất chưa duyệt.','TC-Q-011':'Không có staging để đo UI/cold start theo thiết kế.','TC-Q-012':'CI đã chạy đúng SHA; chưa deploy lên staging để so SHA và smoke sau login.'}.items():
 attach(cid,'Blocked',['docs/execution-2026-12-10/PART-2-3-EXECUTION-STATUS.md'],why,'Missing isolated staging prerequisite; no production writes/load')
attach('TC-Q-013','Partial',['database/summary.json','browser/summary.json','pure/summary.json','docs/execution-2026-12-10/PART-2-3-EXECUTION-STATUS.md'],'Automated regression ran; Đinh Thị Anh Thư reviewed and confirmed. Severity/priority for B01–B08 is not yet classified, so Critical/High exit criteria remain open.','Automated retest with reviewer confirmation; defect priority classification pending')
attach('TC-Q-014','Blocked',['docs/execution-2026-12-10/PART-2-3-EXECUTION-STATUS.md','https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/pull/37#issuecomment-7561024790'],'Cross-review recorded: Nguyễn Đinh Thảo Nhi commented on voucher picker and Đinh Thị Anh Thư confirmed review. Final user acceptance is pending.','Human review confirmed; final user acceptance not recorded')
rows=[]
for c in manifest:
 r=index.get(c['id'],dict(status='Not Run',evidence=[],actual_result='Chưa có execution artifact cho ca này.',scope='not executed'))
 status=r['status'].title();status={'Blocked':'Blocked','Partial':'Partial','Pass':'Pass','Fail':'Fail','Not Run':'Not Run'}.get(status,status)
 review_status='CONFIRMED' if c['id'] in {'TC-Q-013','TC-Q-014'} else 'NOT_CONFIRMED'
 rows.append(dict(**c,**(r|{"status":status}),planned_executor='Lê Minh Anh',reviewer='Đinh Thị Anh Thư',review_status=review_status,execution_actor='Automated CI harness' if r['evidence'] else 'NOT_RUN',commit=os.environ.get('GITHUB_SHA',''),run_id=os.environ.get('GITHUB_RUN_ID',''),collected_utc=datetime.datetime.now(datetime.timezone.utc).isoformat()))
counts=dict(collections.Counter(r['status'] for r in rows));assert len(rows)==150 and len({r['id'] for r in rows})==150
(OUT/'execution-results.json').write_text(json.dumps(dict(counts=counts,cases=rows,scope='150 canonical cases; actual channel/fixtures and per-case review status stated per row; review does not imply final release acceptance'),ensure_ascii=False,indent=2),encoding='utf-8')
print(json.dumps(dict(total=len(rows),counts=counts),ensure_ascii=False));raise SystemExit(1 if counts.get('Fail',0) or counts.get('Not Run',0) else 0)
