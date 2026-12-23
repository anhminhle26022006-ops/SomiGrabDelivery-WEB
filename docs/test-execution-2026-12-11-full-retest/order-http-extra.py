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
 for active in [True,True,False]:cats.append(int(sql('INSERT INTO parcel_categories(category_code,name_vi,name_en,restriction_type,active) VALUES(?,?,?,\'ALLOWED\',?) RETURNING category_id',['FULL_'+secrets.token_hex(4),'QA parcel','QA parcel',active])[0]['category_id']))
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
 rows=req('customer/orders.php?limit=100')['items'];check(all(int(x['customer_id'])==uid for x in rows) and not any(x['order_id']==b['order_id'] for x in rows),'list only owns own orders; other receiver hidden')
def cancellation():
 a=post_order(dict(quote_id=quote()['quote_id']))['order'];oid=a['order_id'];r=post_order(dict(action='cancel',order_id=oid,reason='Full QA'),200);check(r['order']['status']=='CANCELLED','unassigned order cancellable');post_order(dict(action='cancel',order_id=oid,reason='Full QA'),200)
 for state in ['SHIPPER_ASSIGNED','DELIVERED']:
  a=post_order(dict(quote_id=quote()['quote_id']))['order'];oid=a['order_id'];sql('UPDATE orders SET status=? WHERE order_id=?',[state,oid]);before=sql('SELECT status FROM orders WHERE order_id=?',[oid]);post_order(dict(action='cancel',order_id=oid,reason='Invalid'),409);check(sql('SELECT status FROM orders WHERE order_id=?',[oid])==before,'invalid '+state+' cancellation preserves state')
def smoke():
 for role,view,who in [('customer','dashboard',c),('shipper','offers',shipper),('admin','payments',admin)]:
  r=who.open(base+'/?page='+role+'&view='+view,timeout=30);text=r.read();cur['http'].append(dict(path='/?page='+role+'&view='+view,status=r.status,response_sha256=hashlib.sha256(text).hexdigest()));check(r.status==200 and b'Fatal error' not in text and b'SOMI' in text,'local authenticated '+role+' route smoke')
 cur['coverage_limit']='Local checkout smoke only; no remote staging deployment or provider sandbox deployment proof.'
server=None
try:
 cli('order-http-postgres-start',[bin/'pg_ctl.exe','-D',data,'-l',out/'postgres.log','-o','-h 127.0.0.1 -p 55439','-w','-t','30','start'])
 u=sql("SELECT user_id,email FROM users WHERE email LIKE 'fulltest%@qa.somi.test' ORDER BY user_id LIMIT 1")[0];uid=int(u['user_id']);email=u['email'];active_password='Fixture!Password2026changed';sid=int(sql("SELECT user_id FROM users WHERE email='expired@qa.somi.test'")[0]['user_id']);admin=client();other=client();shipper=client();cur=dict(assertions=[],http=[])
 log=(out/'order-http-server.log').open('w');server=subprocess.Popen([str(php),'-d','session.save_path='+str(out/'sessions'),'-S','127.0.0.1:3089','index.php'],env=env,stdout=log,stderr=log,creationflags=flags);time.sleep(1)
 for who,address,role in [(c,email,'CUSTOMER'),(other,'expired@qa.somi.test','CUSTOMER'),(shipper,'expired@qa.somi.test','SHIPPER'),(admin,'admin@qa.somi.test','ADMIN')]:req('auth/login.php',dict(identifier=address,password=active_password,role=role),who=who)
 for n,fn in [(16,categories_customer),(17,pricing),(20,currencies),(21,create),(22,tamper),(24,order_owner),(25,cancellation),(78,smoke)]:case(n,fn)
finally:
 if server:server.terminate();server.wait(timeout=15);log.close()
 cli('order-http-postgres-stop',[bin/'pg_ctl.exe','-D',data,'-w','-t','30','stop','-m','fast'])
 (out/'order-http-results.json').write_text(json.dumps(dict(commit=commit,cases=results),ensure_ascii=False,indent=2),encoding='utf-8')
