import os,sys,json,subprocess,datetime,time,secrets,base64,re,urllib.request,urllib.error,http.cookiejar,hashlib,traceback
from pathlib import Path
root=Path.cwd();out=root/'outputs/full-retest-20261210';php=root/'tests/.runtime/php83/php.exe';bin=root/'tests/.runtime/acceptance-local/pgsql/bin';data=out/'pgdata';flags=subprocess.CREATE_NO_WINDOW
commit=subprocess.check_output(['git','rev-parse','HEAD'],text=True).strip()
env=dict(os.environ,SOMI_DB_HOST='127.0.0.1',SOMI_DB_PORT='55439',SOMI_DB_NAME='somi_full_test',SOMI_DB_USER='postgres',SOMI_DB_PASSWORD='fixture_local_only',SOMI_DB_SSLMODE='disable',SOMI_DB_PERSISTENT='0',SOMI_DB_SET_SEARCH_PATH='0',SOMI_ALLOW_TEST_SCHEMA='1',SOMI_PHONE_OTP_MODE='demo',SOMI_STORAGE_DRIVER='local',SOMI_STORAGE_PROVIDER='filesystem',GEMINI_API_KEY='',RESEND_API_KEY='',SOMI_PAYOUT_MODE='manual',SOMI_MESSAGE_ENCRYPTION_KEY=base64.b64encode(secrets.token_bytes(32)).decode(),SOMI_IDENTITY_ENCRYPTION_KEY=base64.b64encode(secrets.token_bytes(32)).decode(),SOMI_PUBLIC_URL='http://127.0.0.1:3089',SOMI_APP_URL='http://127.0.0.1:3089')
base='http://127.0.0.1:3089';results=[];cur=None

def cli(name,args):
 with (out/(name+'.stdout.log')).open('w',encoding='utf-8') as a,(out/(name+'.stderr.log')).open('w',encoding='utf-8') as b:
  r=subprocess.run([str(x) for x in args],env=env,stdout=a,stderr=b,creationflags=flags,timeout=120)
 if r.returncode:raise RuntimeError(name+' failed; see log')
def sql(query,params=[],mode=''):
 r=subprocess.run([str(php),str(out/'query.php')],input=json.dumps(dict(sql=query,params=params,mode=mode)),env=env,capture_output=True,text=True,encoding='utf-8',creationflags=flags,timeout=30)
 if r.returncode:raise RuntimeError(r.stderr)
 return json.loads(r.stdout)
def check(ok,label):
 cur['assertions'].append(dict(name=label,pass_=bool(ok)))
 if not ok:raise AssertionError(label)
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
c=client();email='fulltest'+secrets.token_hex(4)+'@qa.somi.test';password='Fixture!Password2026';uid=None;phone_code=None
payload=dict(full_name='Full QA fixture',email=email,phone='+84999910261',password=password,nationality_code='VN',date_of_birth='2000-01-01',gender='F',app_language='vi',role='CUSTOMER',document_type='NATIONAL_ID',document_country_code='VN',document_number='QA'+secrets.token_hex(8),terms_accepted=True)
def req(path,body=None,expected=200,method=None,who=None):
 headers={'Accept':'application/json','Origin':base};data=None
 if body is not None:headers['Content-Type']='application/json';data=json.dumps(body).encode()
 rq=urllib.request.Request(base+'/public/api/'+path,data=data,headers=headers,method=method)
 try:r=(who or c).open(rq,timeout=30)
 except urllib.error.HTTPError as e:r=e
 raw=r.read();p=json.loads(raw)
 cur['http'].append(dict(path=path,method=rq.get_method(),status=r.status,response_keys=list(p),response_sha256=hashlib.sha256(raw).hexdigest()))
 check(r.status==expected,f'{rq.get_method()} {path}: expected {expected}, got {r.status}')
 check(not any(k in p for k in ['password','password_hash','dsn','stack']),'response excludes password/hash/DSN/stack')
 return p

def case(n,fn):
 global cur
 cur=dict(case_id=f'TC-FULL-{n:03}',commit=commit,started_utc=datetime.datetime.now(datetime.timezone.utc).isoformat(),status='RUNNING',assertions=[],http=[],scope='Real loopback HTTP API + SQL in disposable local database; phone DEMO; email token read from encrypted queue, no external send')
 try:fn();cur['status']='PASS'
 except Exception as e:cur['status']='FAIL';cur['error']=str(e)
 cur['finished_utc']=datetime.datetime.now(datetime.timezone.utc).isoformat();results.append(cur);(out/(cur['case_id']+'.json')).write_text(json.dumps(cur,ensure_ascii=False,indent=2),encoding='utf-8');print(cur['case_id'],cur['status'],cur.get('error',''),flush=True)

def register():
 global uid,phone_code
 before=sql('SELECT count(*) n FROM users')[0]['n'];r=req('auth/register.php',payload,201);phone_code=r['demo_code'];u=sql('SELECT user_id,account_status,password_hash,phone_verified_at,email_verified_at FROM users WHERE email=?',[email])[0];uid=int(u['user_id']);check(sql('SELECT count(*) n FROM users')[0]['n']==before+1,'exactly one account');check(u['password_hash']!=password and u['phone_verified_at'] is None and u['email_verified_at'] is None,'hashed password, unverified channels');req('account/profile.php',expected=401,who=client())
def invalid_register():
 before=sql('SELECT count(*) n FROM users')[0]['n'];jobs=sql('SELECT count(*) n FROM background_jobs')[0]['n']
 for patch in [dict(full_name=''),dict(email='bad'),dict(phone='abc'),dict(password='short'),dict(terms_accepted=False)]:req('auth/register.php',payload|patch,422,who=client())
 check(sql('SELECT count(*) n FROM users')[0]['n']==before and sql('SELECT count(*) n FROM background_jobs')[0]['n']==jobs,'invalid requests create no account/job')
def duplicates():
 before=sql('SELECT count(*) n FROM users')[0]['n']
 for patch in [dict(phone='+84999910262',document_number='DUP11111'),dict(email='different@qa.somi.test',document_number='DUP22222'),{}]:
  req('auth/register.php',payload|patch,409,who=client())
 check(sql('SELECT count(*) n FROM users')[0]['n']==before,'duplicate identity creates no account')
def verify():
 global phone_code
 r=req('auth/login.php',dict(identifier=email,password=password,role='CUSTOMER'));phone_code=r.get('demo_code') or phone_code
 req('auth/verify-phone.php',dict(code=phone_code));req('auth/send-email-code.php',{})
 text=sql("SELECT encrypted_payload FROM email_messages WHERE user_id=? AND template_code='VERIFY_EMAIL' ORDER BY email_id DESC LIMIT 1",[uid],'email')['text'];code=re.search(r'\b\d{6}\b',text).group()
 req('auth/verify-email-code.php',dict(code=code));u=sql('SELECT phone_verified_at,email_verified_at,account_status FROM users WHERE user_id=?',[uid])[0];check(bool(u['phone_verified_at']) and bool(u['email_verified_at']) and u['account_status']=='ACTIVE','both verification timestamps and ACTIVE persisted')
 globals()['email_code']=code
def invalid_codes():
 req('auth/verify-phone.php',dict(code=phone_code),422);req('auth/verify-email-code.php',dict(code=email_code),422)
 # Independent unverified account for wrong and expired phone/email codes.
 other=client();p=payload|dict(email='expired@qa.somi.test',phone='+84999910263',document_number='EXP123456');r=req('auth/register.php',p,201,who=other);oid=int(sql('SELECT user_id FROM users WHERE email=?',[p['email']])[0]['user_id']);code=r['demo_code']
 req('auth/verify-phone.php',dict(code='000000' if code!='000000' else '999999'),422,who=other)
 sql("UPDATE phone_verifications SET expires_at=now()-interval '1 second' WHERE user_id=?",[oid]);req('auth/verify-phone.php',dict(code=code),422,who=other)
 check(sql('SELECT phone_verified_at FROM users WHERE user_id=?',[oid])[0]['phone_verified_at'] is None,'wrong/expired phone cannot verify')
def login_logout():
 req('auth/logout.php',{});req('account/profile.php',expected=401)
 req('auth/login.php',dict(identifier=email,password=password+'wrong',role='CUSTOMER'),401)
 req('auth/login.php',dict(identifier=email,password=password,role='CUSTOMER'));req('account/profile.php')
 sql("UPDATE users SET account_status='SUSPENDED' WHERE user_id=?",[uid]);req('auth/login.php',dict(identifier=email,password=password,role='CUSTOMER'),401,who=client());sql("UPDATE users SET account_status='ACTIVE' WHERE user_id=?",[uid]);req('auth/logout.php',{});req('account/profile.php',expected=401)
def reset():
 req('auth/request-password-reset.php',dict(email=email,language='en'))
 text=sql("SELECT encrypted_payload FROM email_messages WHERE user_id=? AND template_code='RESET_PASSWORD' ORDER BY email_id DESC LIMIT 1",[uid],'email')['text'];token=re.search(r'token=([a-f0-9]{64})',text).group(1)
 req('auth/complete-password-reset.php',dict(token=token,password=password+'new'));req('auth/complete-password-reset.php',dict(token=token,password=password+'evil'),422)
 req('auth/login.php',dict(identifier=email,password=password+'new',role='CUSTOMER'))
 sql("INSERT INTO password_reset_tokens(user_id,token_hash,expires_at) VALUES(?,?,now()-interval '1 second')",[uid,hashlib.sha256(('a'*64).encode()).hexdigest()]);req('auth/complete-password-reset.php',dict(token='a'*64,password=password+'expired'),422)
 globals()['active_password']=password+'new'
def change():
 global active_password
 req('auth/login.php',dict(identifier=email,password=active_password,role='CUSTOMER'));req('account/change-password.php',dict(current_password='wrong',password=password+'changed'),422)
 req('account/change-password.php',dict(current_password=active_password,password=password+'changed'));req('account/profile.php',expected=401);req('auth/login.php',dict(identifier=email,password=active_password,role='CUSTOMER'),401);active_password=password+'changed';req('auth/login.php',dict(identifier=email,password=active_password,role='CUSTOMER'))
def profile():
 b=sql("SELECT user_id,full_name FROM users WHERE email='expired@qa.somi.test'")[0];req('account/profile.php',dict(full_name='Updated Full QA'),method='PUT');req('account/profile.php',dict(full_name='Changed other',user_id=b['user_id']),422,method='PUT');check(sql('SELECT full_name FROM users WHERE user_id=?',[b['user_id']])[0]['full_name']==b['full_name'],'other profile unchanged');r=req('account/profile.php');check(int(r['profile']['user_id'])==uid and r['profile']['full_name']=='Updated Full QA','read back own updated profile')

def multipart(path,field,content,expected):
 boundary='somiFullBoundary';body=(f'--{boundary}\r\nContent-Disposition: form-data; name="{field}"; filename="../../fixture.png"\r\nContent-Type: image/png\r\n\r\n'.encode()+content+f'\r\n--{boundary}--\r\n'.encode())
 rq=urllib.request.Request(base+'/public/api/'+path,data=body,headers={'Origin':base,'Content-Type':'multipart/form-data; boundary='+boundary})
 try:r=c.open(rq,timeout=30)
 except urllib.error.HTTPError as e:r=e
 raw=r.read();check(r.status==expected,f'multipart {path}: expected {expected}, got {r.status}');cur['http'].append(dict(path=path,status=r.status,request_bytes=len(content),response_sha256=hashlib.sha256(raw).hexdigest()));return json.loads(raw)
def avatar():
 png=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
 p=multipart('account/avatar.php','avatar',png,200);check('avatar_url' in p,'avatar URL returned');before=sql('SELECT version FROM account_avatars WHERE user_id=?',[uid])[0]['version']
 multipart('account/avatar.php','avatar',b'<svg onload="alert(1)"></svg>',422);multipart('account/avatar.php','avatar',png+b'x'*1048576,422);check(sql('SELECT version FROM account_avatars WHERE user_id=?',[uid])[0]['version']==before,'invalid images do not overwrite avatar')
 rq=urllib.request.Request(base+'/public/api/account/avatar.php?content=1');r=c.open(rq);check(r.read()==png and r.headers.get('X-Content-Type-Options')=='nosniff','authenticated avatar bytes match; nosniff')
def seed_admin():
 global admin,aid
 aid=int(sql("INSERT INTO users(full_name,email,phone,password_hash,nationality_code,date_of_birth,gender,app_language,account_status,email_verified_at,phone_verified_at) SELECT 'QA Admin','admin@qa.somi.test','+84999910264',password_hash,'VN','2000-01-01','F','vi','ACTIVE',now(),now() FROM users WHERE user_id=? RETURNING user_id",[uid])[0]['user_id'])
 sql("INSERT INTO user_roles(user_id,role_id) SELECT ?,role_id FROM roles WHERE role_code='ADMIN'",[aid]);admin=client();req('auth/login.php',dict(identifier='admin@qa.somi.test',password=active_password,role='ADMIN'),who=admin)
def nationality():
 seed_admin();req('account/nationality-request.php',dict(nationality_code='ZZ',reason='fixture'),422)
 r=req('account/nationality-request.php',dict(nationality_code='US',reason='QA fixture'),201);rid=r['request']['request_id'];req('admin/nationality-requests.php',dict(request_id=rid,decision='APPROVED',note='Fixture'),403)
 req('admin/nationality-requests.php',dict(request_id=rid,decision='APPROVED',note='Fixture'),who=admin)
 row=sql('SELECT status,reviewed_by,reviewed_at FROM nationality_change_requests WHERE request_id=?',[rid])[0];check(row['status']=='APPROVED' and int(row['reviewed_by'])==aid and row['reviewed_at'] is not None,'approval and actor persisted')
 r=req('account/nationality-request.php',dict(nationality_code='VN',reason='QA fixture rejected'),201);req('admin/nationality-requests.php',dict(request_id=r['request']['request_id'],decision='REJECTED',note='Fixture'),who=admin);check(sql('SELECT nationality_code FROM users WHERE user_id=?',[uid])[0]['nationality_code']=='US','rejected request preserves nationality')
addr=dict(label='QA',address_detail='QA street',latitude='10.7760000',longitude='106.6880000',is_default=True)
def addresses():
 a=req('customer/addresses.php',addr,201)['address'];b=req('customer/addresses.php',addr|dict(label='second'),201)['address'];items=req('customer/addresses.php')['items'];check(sum(bool(x['is_default']) for x in items)==1 and items[0]['address_id']==b['address_id'],'only newest default')
 req('customer/addresses.php?id='+str(a['address_id']),addr|dict(label='updated',is_default=False),method='PUT');check(req('customer/addresses.php?id='+str(a['address_id']))['address']['label']=='updated','updated address persisted');req('customer/addresses.php?id='+str(a['address_id']),method='DELETE');req('customer/addresses.php?id='+str(a['address_id']),expected=404)
def foreign_addresses():
 oid=int(sql("SELECT user_id FROM users WHERE email='expired@qa.somi.test'")[0]['user_id']);a=sql("INSERT INTO customer_addresses(customer_id,address_detail,latitude,longitude) VALUES(?,'Other QA street',10,106) RETURNING address_id",[oid])[0]['address_id'];before=sql('SELECT * FROM customer_addresses WHERE address_id=?',[a])
 for method,body in [('GET',None),('PUT',addr),('DELETE',None)]:req('customer/addresses.php?id='+str(a),body,404,method=method)
 check(sql('SELECT * FROM customer_addresses WHERE address_id=?',[a])==before,'other address unchanged across GET/PUT/DELETE')
def invalid_coordinates():
 before=sql('SELECT count(*) n FROM customer_addresses')[0]['n']
 for patch in [dict(latitude=None),dict(longitude=None),dict(latitude='91'),dict(latitude='-91'),dict(longitude='181'),dict(longitude='-181'),dict(latitude='x')]:req('customer/addresses.php',addr|patch,422)
 check(sql('SELECT count(*) n FROM customer_addresses')[0]['n']==before,'invalid coordinates never persisted')
def admin_security():
 req('admin/accounts.php',expected=403);req('admin/accounts.php',expected=401,who=client());req('admin/accounts.php',who=admin)
 sql("DELETE FROM role_permissions WHERE role_id=(SELECT role_id FROM roles WHERE role_code='ADMIN') AND permission_id=(SELECT permission_id FROM permissions WHERE permission_code='account.read')")
 try:req('admin/accounts.php',expected=403,who=admin)
 finally:sql("INSERT INTO role_permissions(role_id,permission_id) SELECT r.role_id,p.permission_id FROM roles r CROSS JOIN permissions p WHERE r.role_code='ADMIN' AND p.permission_code='account.read' ON CONFLICT DO NOTHING")
def suspend():
 req('admin/accounts.php',dict(user_id=uid,account_status='SUSPENDED',reason='Fixture'),who=admin);req('account/profile.php',expected=401);req('admin/accounts.php',dict(user_id=uid,account_status='ACTIVE',reason='Fixture restore'),who=admin);req('auth/login.php',dict(identifier=email,password=active_password,role='CUSTOMER'));check(len(sql('SELECT * FROM account_status_history WHERE user_id=?',[uid]))>=2,'suspend/restore history persisted')

from decimal import Decimal,ROUND_CEILING
def quote(owner=None,category=None,weight='1',currency='VND'):
 payload=dict(owner=owner or uid,category=category or cats[0],weight=weight,currency=currency)
 r=subprocess.run([str(php),str(out/'quote.fixture.php')],input=json.dumps(payload),env=env,capture_output=True,text=True,encoding='utf-8',creationflags=flags,timeout=30)
 if r.returncode:raise RuntimeError(r.stderr)
 return json.loads(r.stdout)
def post_order(body,expected=201,who=None,key=None):
 rq=urllib.request.Request(base+'/public/api/customer/orders.php',data=json.dumps(body).encode(),headers={'Content-Type':'application/json','Origin':base,'Idempotency-Key':key or 'full-'+secrets.token_hex(8)})
 try:r=(who or c).open(rq,timeout=30)
 except urllib.error.HTTPError as e:r=e
 p=json.loads(r.read());cur['http'].append(dict(path='customer/orders.php',method='POST',status=r.status,code=p.get('code')));check(r.status==expected,f'orders POST expected {expected}, got {r.status}');return p
cats=[]
def categories_customer():
 global cats,inactive
 for active in [True,True,False]:cats.append(int(sql('INSERT INTO parcel_categories(category_code,name_vi,name_en,restriction_type,active) VALUES(?,?,?,\'ALLOWED\',?) RETURNING category_id',['FULL_'+secrets.token_hex(4),'QA parcel','QA parcel','true' if active else 'false'])[0]['category_id']))
 inactive=cats[-1];r=req('customer/parcel-categories.php');ids={int(x['category_id']) for x in r['items']};check(cats[0] in ids and cats[1] in ids and inactive not in ids,'customer categories include active, exclude disabled');check(quote(category=inactive).get('code')=='PARCEL_NOT_ALLOWED','disabled category rejected by actual quote service');check('quote_id' in quote(),'active category accepted')
def pricing():
 for cid in cats[:2]:
  for weight in ['1','3','5','3.5']:
   q=quote(category=cid,weight=weight);s=q['snapshot'];p=sql("SELECT * FROM pricing_policies WHERE pricing_policy_id=?",[s['pricing_policy_id']])[0];co=s['components'];distance=Decimal(s['context']['distance_km']);w=Decimal(weight);subtotal=Decimal(p['base_fee_minor'])+max(Decimal(0),distance-Decimal(p['included_distance_km']))*Decimal(p['per_km_minor'])+max(Decimal(0),w-Decimal(p['included_weight_kg']))*Decimal(p['per_kg_minor']);expected=int((subtotal*Decimal(co['time_multiplier'])*Decimal(co['weather_multiplier'])).to_integral_value(rounding=ROUND_CEILING));check(int(co['total_charge_minor'])==expected,f'category {cid}, weight {weight}: independent Decimal policy calculation');cur.setdefault('quotes',[]).append(dict(category=cid,weight=weight,currency=s['currency_code'],total_minor=co['total_charge_minor'],expected=expected))
def currencies():
 before=sql('SELECT app_language FROM users WHERE user_id=?',[uid])[0]['app_language']
 for currency in ['VND','USD']:
  q=quote(currency=currency);check(q['snapshot']['currency_code']==currency,'independent currency '+currency);check(int(q['snapshot']['components']['total_charge_minor'])>0,'positive server price '+currency)
 check(sql('SELECT app_language FROM users WHERE user_id=?',[uid])[0]['app_language']==before,'currency selection preserves account language')
def create():
 global created_order
 q=quote();r=post_order(dict(quote_id=q['quote_id']),key='full-http-create');created_order=r['order'];read=req('customer/orders.php?id='+str(created_order['order_id']))['order'];check(read['status']=='PENDING_PAYMENT' and read['total_charge_minor']==q['snapshot']['components']['total_charge_minor'],'one order uses exact server quote total and unpaid state');check(len(read['status_history'])==1,'initial order history exists');r2=post_order(dict(quote_id=q['quote_id']),200,key='full-http-create');check(r2['order']['order_id']==created_order['order_id'],'retry returns same order')
def tamper():
 qa=quote();qb=quote(owner=sid);before=sql('SELECT count(*) n FROM orders')[0]['n']
 for patch in [dict(total_charge_minor='1'),dict(user_id=sid),dict(voucher_state='REDEEMED')]:post_order(dict(quote_id=qa['quote_id'])|patch,422)
 post_order(dict(quote_id=qb['quote_id']),404);post_order(dict(quote_id='0'*32),404);check(sql('SELECT count(*) n FROM orders')[0]['n']==before,'tampered fields/foreign quote create no order')
def order_owner():
 qb=quote(owner=sid);b=post_order(dict(quote_id=qb['quote_id']),who=other)['order'];a=created_order
 req('customer/orders.php?id='+str(a['order_id']));req('customer/orders.php?id='+str(b['order_id']),expected=404);req('customer/orders.php?id='+str(a['order_id']),expected=404,who=other)
 rows=req('customer/orders.php?limit=100')['items'];check(all(int(sql('SELECT customer_id FROM orders WHERE order_id=?',[x['order_id']])[0]['customer_id'])==uid for x in rows) and not any(x['order_id']==b['order_id'] for x in rows),'list only owns own orders; other receiver hidden')
def cancellation():
 a=post_order(dict(quote_id=quote()['quote_id']))['order'];oid=a['order_id'];r=post_order(dict(action='cancel',order_id=oid,reason='Full QA'),200);check(r['order']['status']=='CANCELLED','unassigned order cancellable');post_order(dict(action='cancel',order_id=oid,reason='Full QA'),200)
 for state in ['SHIPPER_ASSIGNED','DELIVERED']:
  a=post_order(dict(quote_id=quote()['quote_id']))['order'];oid=a['order_id'];sql('UPDATE orders SET status=? WHERE order_id=?',[state,oid]);before=sql('SELECT status FROM orders WHERE order_id=?',[oid]);post_order(dict(action='cancel',order_id=oid,reason='Invalid'),409);check(sql('SELECT status FROM orders WHERE order_id=?',[oid])==before,'invalid '+state+' cancellation preserves state')
def smoke():
 for role,view,who in [('customer','dashboard',c),('shipper','offers',shipper),('admin','payments',admin)]:
  r=who.open(base+'/?page='+role+'&view='+view,timeout=30);text=r.read();cur['http'].append(dict(path='/?page='+role+'&view='+view,status=r.status,response_sha256=hashlib.sha256(text).hexdigest()));check(r.status==200 and b'Fatal error' not in text and b'SOMI' in text,'local authenticated '+role+' route smoke')
 cur['coverage_limit']='Local checkout smoke only; no remote staging deployment or provider sandbox deployment proof.'

def tracking_http():
 a=post_order(dict(quote_id=quote()['quote_id']))['order'];oid=a['order_id'];sql("UPDATE orders SET status='IN_DELIVERY',paid_at=now() WHERE order_id=?",[oid]);assignment=sql('INSERT INTO order_assignments(order_id,shipper_id) VALUES(?,?) RETURNING assignment_id',[oid,sid])[0]['assignment_id'];sql('INSERT INTO deliveries(order_id,assignment_id,picked_up_at) VALUES(?,?,now())',[oid,assignment]);r=req('customer/shipper-location.php?order_id='+str(oid));check(r['location'] is None,'no fake location before GPS update');req('shipper/location.php',dict(latitude='10.7760000',longitude='106.6880000',accuracy_meters=8),201,who=shipper);r=req('customer/shipper-location.php?order_id='+str(oid));check(r['location']['latitude']=='10.7760000','owner sees actual new shipper GPS point');req('customer/shipper-location.php?order_id='+str(oid),expected=404,who=other);sql("UPDATE orders SET status='DELIVERED' WHERE order_id=?",[oid]);check(req('customer/shipper-location.php?order_id='+str(oid))['location'] is None,'GPS not shared after order closes')

server=None
try:
 cli('order-http-postgres-start',[bin/'pg_ctl.exe','-D',data,'-l',out/'postgres.log','-o','-h 127.0.0.1 -p 55439','-w','-t','30','start'])
 u=sql("SELECT user_id,email FROM users WHERE email LIKE 'fulltest%@qa.somi.test' ORDER BY user_id LIMIT 1")[0];uid=int(u['user_id']);email=u['email'];active_password='Fixture!Password2026changed';sid=int(sql("SELECT user_id FROM users WHERE email='expired@qa.somi.test'")[0]['user_id']);admin=client();other=client();shipper=client();cur=dict(assertions=[],http=[])
 log=(out/'order-http-server.log').open('w');server=subprocess.Popen([str(php),'-d','session.save_path='+str(out/'sessions'),'-S','127.0.0.1:3089','index.php'],env=env,stdout=log,stderr=log,creationflags=flags);time.sleep(1)
 for who,address,role in [(c,email,'CUSTOMER'),(other,'expired@qa.somi.test','CUSTOMER'),(shipper,'expired@qa.somi.test','SHIPPER'),(admin,'admin@qa.somi.test','ADMIN')]:req('auth/login.php',dict(identifier=address,password=active_password,role=role),who=who)
 created_order=sql('SELECT order_id FROM orders WHERE customer_id=? ORDER BY order_id LIMIT 1',[uid])[0]
 for n,fn in [(16,categories_customer),(24,order_owner),(26,tracking_http)]:case(n,fn)
finally:
 if server:server.terminate();server.wait(timeout=15);log.close()
 cli('order-http-postgres-stop',[bin/'pg_ctl.exe','-D',data,'-w','-t','30','stop','-m','fast'])
 (out/'order-http-recheck-results.json').write_text(json.dumps(dict(commit=commit,cases=results),ensure_ascii=False,indent=2),encoding='utf-8')
