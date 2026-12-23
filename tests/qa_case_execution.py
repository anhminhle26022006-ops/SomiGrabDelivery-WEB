"""Case-ID HTTP execution with before/after SQL snapshots in a disposable schema."""
import os,json,socket,subprocess,time,datetime,urllib.request,urllib.error,traceback
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
PHP=os.environ.get('SOMI_TEST_PHP',str(ROOT/'tests/.runtime/php83/php.exe'))
OUT=Path(os.environ.get('SOMI_CASE_OUTPUT',ROOT/'artifacts/qa-cases'));OUT.mkdir(parents=True,exist_ok=True)
ENV=dict(os.environ,SOMI_HTTP_TEST='1',GEMINI_API_KEY='',RESEND_API_KEY='')
manifest=json.loads((ROOT/'tests/fixtures/qa-cases.json').read_text(encoding='utf-8'))
results=[];fixture=None;server=None;log=None;current=None

def cli(mode,values=None):
 cmd=[PHP,'tests/module_http_fixture.php',mode]
 if values is not None:cmd.append(json.dumps(values,ensure_ascii=False))
 return subprocess.check_output(cmd,cwd=ROOT,env=ENV,text=True,encoding='utf-8',stderr=subprocess.PIPE,timeout=60)
def snap():return json.loads(cli('qa-snapshot'))
def config(**values):return json.loads(cli('qa-config',values))
def check(ok,label,**values):
 current['assertions'].append(dict(check=label,pass_=bool(ok),**values))
 if not ok:raise AssertionError(label)
def request(endpoint,method='POST',body=None,role='a',origin=True,content='application/json',raw=None,fetch_site=None):
 if fetch_site not in (None,'same-origin'):raise ValueError('Unexpected fixture site')
 headers={'Content-Type':content,'Accept':'application/json'}
 if fetch_site:headers['Sec-Fetch-Site']=fetch_site
 if role:headers['Cookie']='PHPSESSID='+fixture['sessions'][role]
 if origin:headers['Origin']=base if origin is True else origin
 data=raw if raw is not None else (json.dumps(body,ensure_ascii=False).encode('utf-8') if body is not None else None)
 req=urllib.request.Request(base+endpoint,method=method,data=data,headers=headers)
 try:response=urllib.request.urlopen(req,timeout=45)
 except urllib.error.HTTPError as error:response=error
 with response:
  text=response.read().decode('utf-8','replace')
  try:payload=json.loads(text)
  except ValueError:payload={'not_json':True}
  current['http'].append(dict(endpoint=endpoint,method=method,status=response.status,body=payload,allow=response.headers.get("Allow"),fetch_site=fetch_site,request_bytes=len(data or b'')))
  return response.status,payload
ADMIN='/public/api/admin/vouchers.php';REVIEW='/public/api/customer/reviews.php';PREVIEW='/public/api/customer/vouchers.php';CHAT='/__qa/assistant'
def av(**overrides):
 now=datetime.datetime.now(datetime.timezone.utc)
 return dict(action='CREATE',code='TC_FIXED',title='Voucher test',currency_code='VND',discount_type='FIXED',discount_value=10000,min_order_minor='0',max_discount_minor=None,usage_limit=None,per_customer_limit=1,starts_at=(now-datetime.timedelta(hours=1)).isoformat(),ends_at=(now+datetime.timedelta(days=1)).isoformat(),active=True,**{})|overrides
def rp(**overrides):return dict(code='QA-DONE',rating=5,tags=['Giao đúng giờ'],comment='Giao cẩn thận')|overrides
def post_admin(data):return request(ADMIN,body=data,role='admin')
def seed_admin(data=None):
 status,p=post_admin(data or av());check(status==201,'Fixture voucher created');return p['voucher']
def run(case_id,fn):
 global current
 definition=next(x for x in manifest if x['id']==case_id)
 current=dict(case_id=case_id,title=definition['title'],started_utc=datetime.datetime.now(datetime.timezone.utc).isoformat(),status='RUNNING',assertions=[],http=[],planned_executor='Lê Minh Anh',reviewer='Đinh Thị Anh Thư',executed_by='Automated CI harness',review_status='NOT_REVIEWED',scope='real HTTP/kernel/SQL; chatbot uses shared handler with injected transport, no live Gemini')
 try:
  cli('qa-reset');current['before']=snap();fn();current['after']=snap();current['status']='PASS'
 except Exception as error:
  current['status']='FAIL';current['error']=str(error)
  try:current['after']=snap()
  except Exception:current['after']={'snapshot_unavailable':True}
 finally:
  current['finished_utc']=datetime.datetime.now(datetime.timezone.utc).isoformat();results.append(current)
  (OUT/(case_id+'.json')).write_text(json.dumps(current,ensure_ascii=False,indent=2),encoding='utf-8')
  print(case_id,current['status'],flush=True)

def admin_case(n):
 payload=av();expected=201
 overrides={2:dict(discount_type='PERCENT',discount_value=1500),3:dict(code='  tc_case_'+os.urandom(4).hex()+'  '),4:dict(code='AB'),5:dict(code='A'*41),6:dict(code='ABC!'),7:dict(code='tc_fixed'),8:dict(discount_value=0),9:dict(discount_value=-1),10:dict(discount_value=1.5),11:dict(discount_value=True),12:dict(discount_type='PERCENT',discount_value=10001),13:dict(min_order_minor='0'),14:dict(currency_code='EUR'),15:dict(active='false'),16:dict(ends_at=(datetime.datetime.now(datetime.timezone.utc)-datetime.timedelta(days=2)).isoformat()),17:dict(usage_limit=0),18:dict(usage_limit=None,max_discount_minor=None),20:dict(action='UPDATE',voucher_id=9999999),21:dict(starts_at='not-a-date')}
 if n in [7,19,22]:
  seed=seed_admin()
  if n==19:payload=av(action='UPDATE',voucher_id=seed['voucher_id'],title='Updated title',active=False)
 if n==23:
  config(list_201=True);before=snap();status,p=request(ADMIN,'GET',role='admin');items=p.get('items',[])
  check(status==200 and len(items)==200,'GET returns newest 200 of 201')
  check([datetime.datetime.fromisoformat(v['created_at']) for v in items]==sorted([datetime.datetime.fromisoformat(v['created_at']) for v in items],reverse=True),'Newest first')
  check(next(v for v in items if v['code']=='V_FIXED')['total_used']==2,'Two redemptions counted')
  check(before==snap(),'List does not mutate DB');return
 if n==22:
  before=snap()
  for expected_active in [False,True]:
   status,p=post_admin(dict(action='TOGGLE',voucher_id=seed['voucher_id']));check(status==200 and p['voucher']['active'] is expected_active,'Toggle persisted '+str(expected_active))
   status,p=request(ADMIN,'GET',role='admin');check(status==200 and p['items'][0]['active'] is expected_active,'GET confirms toggle')
  after=snap();check(len(after['vouchers'])==1 and len(after['audit_logs'])==len(before['audit_logs'])+2,'Two toggle audits, no duplicate voucher');return
 payload.update(overrides.get(n,{}))
 if n in [4,5,6,8,9,10,11,12,14,15,16,17,21]:expected=422
 if n==19:expected=200
 if n==7:expected=409
 if n==20:expected=404
 before=snap();status,p=post_admin(payload);check(status==expected,'HTTP expected',expected=expected,actual=status)
 listed_status,listed=request(ADMIN,'GET',role='admin');check(listed_status==200,'GET after request')
 after=snap()
 if expected in [200,201]:
  check(len(after['vouchers'])==1 and len(after['audit_logs'])==len(before['audit_logs'])+1,'One persisted voucher and one new audit')
  row=after['vouchers'][0];item=listed['items'][0]
  check(row['code']==payload['code'].strip().upper()==item['code'],'Code normalized and readable')
  check(str(row['discount_value'])==str(payload['discount_value']) and row['active'] is payload['active'] and row['title']==payload['title'],'Stored fields match request')
  check(after['audit_logs'][-1]['action']==('VOUCHER_UPDATED' if n==19 else 'VOUCHER_CREATED'),'Correct audit action')
  if n==18:check(row['usage_limit'] is None and row['max_discount_minor'] is None,'Optional null preserved')
  if n==19:check(str(row['voucher_id'])==str(seed['voucher_id']) and item['active'] is False,'UPDATE preserves ID and disables voucher')
 else:check(after==before,'Rejected request and subsequent GET do not change DB or audit')

def ui_contract_case(n):
 data=av(currency_code='USD',discount_value=100,starts_at='2026-12-05T10:00:00+07:00',ends_at='2026-12-06T10:00:00+07:00');seed=seed_admin(data)
 before=snap();data.update(action='UPDATE',voucher_id=seed['voucher_id'],title='Updated UI contract')
 status,p=post_admin(data);check(status==200,'UI wire contract update accepted')
 status,p=request(ADMIN,'GET',role='admin');row=p['items'][0];stored=snap()['vouchers'][0]
 check(status==200 and row['title']==stored['title']=='Updated UI contract','New title visible in API and SQL')
 check(str(row['discount_value'])==str(stored['discount_value'])=='100','USD 100 cents persists without conversion drift')
 expected=datetime.datetime.fromisoformat('2026-12-05T10:00:00+07:00');check(datetime.datetime.fromisoformat(stored['starts_at'])==expected,'Offset timestamp retains exact instant')
 check(len(before['vouchers'])==1 and len(snap()['audit_logs'])==len(before['audit_logs'])+1,'One update and audit')

def preview_case(n):
 seed=av();payload={'code':'TC_FIXED','subtotal_minor':'50000','currency_code':'VND'};expected=200;discount='10000';error=None
 if n in [27,28,29]:seed.update(discount_type='PERCENT',discount_value=1500);discount='7500'
 if n==28:payload['subtotal_minor']='10001';discount='1500'
 if n==29:seed['max_discount_minor']=6000;discount='6000'
 if n==30:payload['subtotal_minor']='5000';discount='5000'
 if n==31:payload['subtotal_minor']='0';discount='0'
 if n==32:payload['code']='  tc_fixed  '
 if n==33:payload['code']='UNKNOWN';expected=422;error='VOUCHER_UNAVAILABLE'
 if n==34:seed['active']=False;expected=422;error='VOUCHER_UNAVAILABLE'
 if n==35:payload['currency_code']='USD';expected=422;error='VOUCHER_CURRENCY_MISMATCH'
 now=datetime.datetime.now(datetime.timezone.utc)
 if n==36:seed.update(starts_at=(now+datetime.timedelta(hours=1)).isoformat(),ends_at=(now+datetime.timedelta(hours=2)).isoformat());expected=422;error='VOUCHER_EXPIRED'
 if n==37:seed.update(starts_at=(now-datetime.timedelta(hours=2)).isoformat(),ends_at=(now-datetime.timedelta(hours=1)).isoformat());expected=422;error='VOUCHER_EXPIRED'
 if n in [38,39]:seed['min_order_minor']='50000';payload['subtotal_minor']='49999' if n==38 else '50000'
 if n==38:expected=422;error='VOUCHER_MINIMUM_NOT_MET'
 if n==40:seed['usage_limit']=1;expected=422;error='VOUCHER_LIMIT_REACHED'
 if n==41:expected=422;error='VOUCHER_ALREADY_USED'
 if n in [42,43,44,45]:payload['subtotal_minor']=[-1,'1.5',True,'1000000000000000'][n-42];expected=422;error='VALIDATION_ERROR'
 seed_admin(seed)
 if n in [40,41]:config(redeem_for='other' if n==40 else 'own')
 before=snap();status,p=request(PREVIEW,body=payload);check(status==expected,'Preview HTTP expected',expected=expected,actual=status)
 if expected==200:check(p['voucher']['discount_minor']==discount,'Exact discount in minor units',expected=discount,actual=p['voucher']['discount_minor'])
 else:check(p.get('code')==error,'Specific rejection code',expected=error,actual=p.get('code'))
 check('payments' in before and before==snap(),'Preview does not write orders, payments, redemptions, vouchers or audit')

def rating_case(n):
 payload=rp();expected=201
 if 3<=n<=11:
  state=['PENDING_PAYMENT','SEARCHING_SHIPPER','NO_SHIPPER_FOUND','SHIPPER_ASSIGNED','PICKED_UP','IN_DELIVERY','RETURNING','RETURNED','CANCELLED'][n-3];config(state=state);expected=409
 if n==44:config(old_order=True)
 if n==12:config(missing_assignment=True);expected=409
 if n==13:config(latest_assignment=True)
 if n==14:expected=404
 if n==35:
  status,p=request(REVIEW,body=rp(rating=4));check(status==201,'Pre-existing four-star review seeded');payload=rp(rating=1);expected=409
 if 15<=n<=24:
  payload['rating']=[1,5,'3',0,6,-1,1.5,None,True,{}][n-15]
  if n>=18:expected=422
 if 25<=n<=31:
  payload['tags']=[[],[str(i)+'đ'*49 for i in range(8)],['tag']*9,['   '],['đ'*51],{'x':'y'},[42]][n-25]
  if n>=27:expected=422
 if n in [32,33]:payload['comment']='đ'*(500 if n==32 else 501);expected=201 if n==32 else 422
 if n==34:payload=rp(comment='   ',tags=[' tốt ','tốt'])
 before=snap()
 status,detail=request(REVIEW+'?code=QA-DONE','GET',role='b' if n==14 else 'a')
 if n==1:
  check(status==200 and detail['eligible'] is True and detail['review'] is None,'Completed unreviewed order is eligible')
  check(detail['shipper']['user_id']=='4' and detail['shipper']['rating_count']==0 and detail['shipper']['rating_average'] is None,'Correct unrated shipper')
  check(before==snap(),'Read-only detail');return
 if n==14:check(status==404,'Other owner cannot read order')
 if 3<=n<=12:check(status==200 and detail['eligible'] is False,'Ineligible detail before rejected POST')
 if n==13:check(status==200 and detail['shipper']['user_id']=='4','Latest COMPLETED S chosen, cancelled T excluded')
 status,p=request(REVIEW,body=payload,role='b' if n==14 else 'a');check(status==expected,'POST expected',expected=expected,actual=status)
 after=snap()
 if expected==201:
  check(len(after['order_reviews'])==1,'Exactly one review row');row=after['order_reviews'][0]
  check(int(row['order_id'])==1 and int(row['customer_id'])==2 and int(row['shipper_id'])==4,'Correct order/customer/shipper foreign keys')
  tags=json.loads(row['tags']) if isinstance(row['tags'],str) else row['tags'];expected_tags=['tốt'] if n==34 else payload['tags'];expected_comment=None if n==34 else payload['comment']
  check(int(row['rating'])==int(payload['rating']) and tags==expected_tags and row['comment']==expected_comment,'Exact rating/tags/comment in DB')
  check(str(p['review']['review_id'])==str(row['review_id']),'Response review ID matches persisted row')
  status,detail=request(REVIEW+'?code=QA-DONE','GET');check(status==200 and detail['eligible'] is False and detail['review']['rating']==int(payload['rating']),'GET confirms saved read-only review')
  score=next(v for v in after['shipper_profiles'] if int(v['user_id'])==4);check(int(score['customer_rating_count'])==1 and float(score['customer_rating_average'])==int(payload['rating']),'Profile count and average exact')
  if n==13:
   other=next(v for v in after['shipper_profiles'] if int(v['user_id'])==6);check(int(other['customer_rating_count'])==0,'Cancelled shipper untouched')
  if n==44:
   baseline=snap()
   for method in ['PUT','DELETE']:
    status,p=request(REVIEW,method,rp());check(status==405 and p.get('code')=='METHOD_NOT_ALLOWED','Review does not add edit/delete operation')
   check(baseline==snap(),'Edit/delete rejection preserves review and score')
 else:
  check(after==before,'Rejected POST leaves review, score and audit unchanged')
  if n==35:
   status,p=request(REVIEW+'?code=QA-DONE','GET');check(status==200 and p['review']['rating']==4 and p['eligible'] is False,'Duplicate cannot overwrite original review')

def chat_case(n):
 payload={'message':'Hi'};expected=422;mode='normal';calls=0
 variants={12:{'message':'   '},13:{},14:{'message':42},15:{'message':'a'*1501},16:{'message':'a'*1500},17:{'message':{'q':'Hi'}}}
 if n in variants:payload=variants[n]
 if n==16:expected=200;calls=1
 if n==18:mode='missing-key';expected=200
 if n in [20,21,22,23,24]:mode={20:'timeout',21:'429',22:'json',23:'empty',24:'long'}[n];expected=200;calls=1
 config(model_mode=mode);before=snap();status,p=request(CHAT,body=payload);check(status==expected,'Chat HTTP expected',expected=expected,actual=status)
 after=snap();check(len(after['qa_provider_calls'])==calls,'Exact mocked transport call count',expected=calls,actual=len(after['qa_provider_calls']))
 check(all(after[k]==before[k] for k in before if k!='qa_provider_calls'),'No order/payment/user mutation')
 if n==16:check(p.get('answer')=='Fixture response','1500-character message accepted with valid stub')
 if n==18:check('answer' in p and 'FAQ của SOMI' in p['answer'],'Missing key serves verified FAQ fallback')
 if n==24:check(len(p.get('answer',''))==4000 and p['answer']=='đ'*2500+'á'*1500,'Multiple model text parts concatenated and limited to 4000 Unicode characters')
 check('TC_PRIVATE_CANARY' not in json.dumps(p) and 'TC_QA_FAKE_KEY' not in json.dumps(p),'No provider body or key in response')

def quality_case(n):
 endpoints=[(REVIEW,'GET',None,'a','order.read_own'),(ADMIN,'GET',None,'admin','promotion.manage'),(PREVIEW,'POST',{'code':'NOTFOUND','subtotal_minor':'50000','currency_code':'VND'},'a','order.create'),(CHAT,'POST',{'message':'Hi'},'a','support.read_own')]
 if n in [1,2,3]:
  for path,method,body,role,permission in endpoints:
   cli('qa-reset')
   if n==3:config(deny_permission=permission,role_id=1 if role=='admin' else 2)
   before=snap();status,p=request(path+('?code=QA-DONE' if path==REVIEW else ''),method,body,role=None if n==1 else ('a' if role=='admin' else 'shipper') if n==2 else role)
   check(status==(401 if n==1 else 403),'Endpoint role/permission denied '+path,actual=status)
   if n==3:check(p.get('code')=='PERMISSION_DENIED','Permission branch reached')
   check(before==snap(),'No mutation or model call '+path)
  return
 if n in [4,5]:
  for path,body,role in [(REVIEW,rp(),'a'),(ADMIN,av(),'admin'),(CHAT,{'message':'Hi'},'a')]:
   before=snap()
   if n==4:
    # A malformed field reaches validation only after the origin guard accepts the request.
    for origin_flag,site in [(True,None),(False,'same-origin')]:
     status,p=request(path,body=body|{'unexpected':True},role=role,origin=origin_flag,fetch_site=site)
     check(status==422 and p.get('code')=='INVALID_FIELDS','Same-origin reaches validation '+path,site=site)
    for origin in ['https://evil.example.invalid',False]:
     status,p=request(path,body=body,role=role,origin=origin);check(status==403 and p.get('code')=='ORIGIN_REQUIRED','Reject missing/foreign origin '+path)
   else:
    for method,content,raw,extra,status_expected in [('POST','text/plain',None,None,415),('POST','application/json',b'{bad',None,400),('POST','application/json',b'[]',None,400),('DELETE','application/json',None,None,405),('POST','application/json',None,{'unexpected':True},422)]:
     status,p=request(path,method,body|extra if extra else body,role,content=content,raw=raw);check(status==status_expected,'Reject protocol variant '+path,expected=status_expected,actual=status)
     code={415:'JSON_REQUIRED',400:'INVALID_JSON',405:'METHOD_NOT_ALLOWED',422:'INVALID_FIELDS'}[status_expected]
     check(p.get('code')==code,'Protocol error code '+path,expected=code)
     if status==405:
      methods={v.strip() for v in (current['http'][-1]['allow'] or '').split(',')}
      check(methods==({'POST'} if path==CHAT else {'GET','POST'}),'Allow header '+path)
   check(before==snap(),'Protocol rejected without mutation/model call')
  return
 if n==6:
  for path,role,limit in [(CHAT,'a',8192),(REVIEW,'a',65536)]:
   body=b'{"x":"'+b'x'*(limit+1-8)+b'"}';check(len(body)==limit+1,'Raw byte boundary measured')
   before=snap();status,p=request(path,role=role,raw=body);check(status==413 and p.get('code')=='BODY_TOO_LARGE','Body over endpoint limit rejected');check(before==snap(),'Oversized body no mutation/model')
  return
 if n==7:
  before=snap()
  for body in [rp(customer_id=3),rp(shipper_id=6)]:
   status,p=request(REVIEW,body=body);check(status==422 and p.get('code')=='INVALID_FIELDS','Reject forged owner/shipper fields')
  status,p=request(REVIEW,body=rp(),role='b');check(status==404,'Other account cannot mutate owned order')
  status,p=request('/public/api/customer/orders.php',body={'quote_id':'a'*32,'total_charge_minor':1});check(status==422 and p.get('code')=='INVALID_FIELDS','Reject client-supplied order total')
  check(before==snap(),'Forged price/ownership no mutation');return
 if n==8:
  for mode in ['timeout','429','json']:
   config(model_mode=mode);status,p=request(CHAT,body={'message':'Hi'});check(status==200 and str(p.get('answer','')).startswith(('Gemini đang tạm thời chưa kết nối.','Gemini is temporarily unavailable.')),'Provider failure serves approved FAQ fallback')
   text=json.dumps(p)+Path(log.name).read_text(encoding='utf-8',errors='replace')
   check(all(token not in text for token in ['TC_PRIVATE_CANARY','qa-private@example.invalid','0900000842','TC_QA_FAKE_KEY','SQLSTATE','Stack trace','SOMI_DB_PASSWORD']),'Response/log omit canaries, DSN and stack')
  return

def moderation_http():
 global current
 current=dict(case_id='TC-FULL-063',scope='Local HTTP and SQL only',status='FAIL',assertions=[],http=[])
 try:
  cli('qa-reset')
  endpoint='/public/api/admin/actions.php'
  listing='/public/api/admin/console.php?section=reviews&rating=4'
  status,p=request(REVIEW,body=rp(rating=4,comment='Test review'))
  check(status==201,'Customer review created')
  rid=p['review']['review_id']
  data=dict(action='MODERATE_REVIEW',review_id=rid,visibility='HIDDEN',reason='Policy')
  before=snap()
  check(request(listing,'GET',role='admin')[0]==200,'Authorized list')
  check(request(listing,'GET',role='a')[0]==403,'Customer cannot read admin list')
  check(request(listing,body={'rating':1},role='admin')[0]==405,'List remains read-only')
  for role,expected in [(None,401),('a',403),('shipper',403)]:
   check(request(endpoint,body=data,role=role)[0]==expected,'Moderation requires admin',expected=expected)
  for update in [dict(reason='  '),dict(rating=1),dict(visibility='DELETE')]:
   check(request(endpoint,body=data|update,role='admin')[0]==422,'Invalid moderation rejected')
  check(before==snap(),'Rejected operations preserve database and audit')
  for index,(state,expected) in enumerate([('HIDDEN',None),('VISIBLE','Test review')],1):
   payload=data|dict(visibility=state)
   check(request(endpoint,body=payload,role='admin')[0]==200,'Moderation accepted',state=state)
   check(request(endpoint,body=payload,role='admin')[0]==409,'Duplicate transition rejected')
   status,items=request(listing,'GET',role='admin')
   row=items['items'][0]
   check(status==200 and row['comment']==expected and 'hidden_comment' not in row,'Admin display follows visibility')
   status,detail=request(REVIEW+'?code=QA-DONE','GET')
   check(status==200 and detail['review']['comment']==expected and int(detail['review']['rating'])==4,'Customer visibility and rating')
   after=snap()
   audits=[a for a in after['audit_logs'] if a['action']=='REVIEW_VISIBILITY_CHANGED']
   check(len(audits)==index and after['shipper_profiles']==before['shipper_profiles'],'One audit per change, no score mutation')
  config(deny_permission='review.moderate',role_id=1)
  check(request(endpoint,body=data,role='admin')[0]==403,'Admin lacking moderation permission denied')
  check(snap()==after,'Permission denial has no review or audit side effects')
  current['status']='PASS'
 finally:
  (OUT/'TC-FULL-063-local.json').write_text(json.dumps(current,indent=2),encoding='utf-8')
  print('TC-FULL-063 local HTTP',current['status'],flush=True)

def locked_login_regression():
 global current
 current=dict(case_id='BUG-03',assertions=[],http=[],status='FAIL')
 try:
  password=cli('seed-locked-login').strip()
  check(len(password)==32,'Locked fixture created')
  def login(value):
   return request('/public/api/auth/login.php',role=None,body=dict(
    identifier='locked@example.invalid',role='CUSTOMER',password=value))
  correct=login(password)
  wrong=login(password+'x')
  check(correct[0]==wrong[0]==401,'Both locked logins return 401')
  check(correct[1]==wrong[1]=={'error':'The login details are incorrect or the account is not active.'},
        'Both responses contain only the generic login error')
  current['status']='PASS'
 finally:
  (OUT/'BUG-03.json').write_text(json.dumps(current,indent=2),encoding='utf-8')
  print('BUG-03',current['status'],flush=True)

try:
 fixture=json.loads(cli('init'));ENV['SOMI_HTTP_TEST_SCHEMA']=fixture['schema']
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 base=f'http://127.0.0.1:{port}';log=open(OUT/'server-internal.log','w',encoding='utf-8')
 server=subprocess.Popen([PHP,'-d','display_errors=0','-d','session.save_path='+fixture['session_directory'],'-S',f'127.0.0.1:{port}','tests/module_http_fixture.php'],cwd=ROOT,env=ENV,stdout=subprocess.DEVNULL,stderr=log)
 for _ in range(80):
  try:urllib.request.urlopen(base+'/health',timeout=.5).close();break
  except (OSError,urllib.error.URLError):time.sleep(.1)
 else:raise RuntimeError('Fixture server failed to start')
 for n in range(1,24):run(f'TC-V-{n:03}',lambda n=n:admin_case(n))
 for n in [24,25]:run(f'TC-V-{n:03}',lambda n=n:ui_contract_case(n))
 for n in range(26,46):run(f'TC-V-{n:03}',lambda n=n:preview_case(n))
 for n in [*range(1,36),44]:run(f'TC-R-{n:03}',lambda n=n:rating_case(n))
 for n in [12,13,14,15,16,17,18,20,21,22,23,24]:run(f'TC-C-{n:03}',lambda n=n:chat_case(n))
 for n in range(1,9):run(f'TC-Q-{n:03}',lambda n=n:quality_case(n))
 moderation_http()
 locked_login_regression()
finally:
 if server:server.terminate();server.wait(timeout=10)
 if log:log.close()
 cleaned=False
 if fixture:cleaned='CLEANED' in cli('cleanup')
 summary=dict(locked_login=current['status'] if current and current['case_id']=='BUG-03' else 'NOT_RUN',cases=results,total=len(results),passed=sum(c['status']=='PASS' for c in results),failed=sum(c['status']=='FAIL' for c in results),fixture_schema_cleaned=cleaned,live_provider_calls=0,application_table_writes=0)
 (OUT/'summary.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2),encoding='utf-8')
print(json.dumps({k:v for k,v in summary.items() if k!='cases'}),flush=True)
raise SystemExit(1 if summary['failed'] else 0)
