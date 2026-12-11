import csv,json,re,hashlib,subprocess,datetime,difflib,zipfile,collections
from pathlib import Path
P=Path('outputs/full-retest-20261210').resolve();ROOT=Path.cwd();commit=subprocess.check_output(['git','rev-parse','HEAD'],text=True).strip();assert commit=='cd5e57313b2a18b369409f4f6fd3cae0cd215b42'
assert subprocess.run(['git','diff','--quiet']).returncode==0
DEFS=json.loads((P/'definitions.json').read_text(encoding='utf-8'));assert len(DEFS)==80
source=(P/'source.xlsx').read_bytes();blob=hashlib.sha1(b'blob '+str(len(source)).encode()+b'\0'+source).hexdigest();assert blob=='b8ef282bf4f110080bc571d1f2d0ef5df0a1157f'
meta={}
for filename in ['suite-results.json','extended-results.json','supplement-results.json','person3-adapted-results.json','browser-results.json','upload-results.json','finance-upload-results.json']:
 d=json.loads((P/filename).read_text(encoding='utf-8'))
 for r in d.get('suites',[]):meta[r['name']]=r

def assertions(group):
 for name in [group+'.assertions.json',group+'.assertions.json.jsonl']:
  f=P/name
  if not f.exists():continue
  if name.endswith('jsonl'):return [json.loads(x) for x in f.read_text(encoding='utf-8').splitlines()]
  d=json.loads(f.read_text(encoding='utf-8'));return d.get('assertions',d.get('details',d.get('checks',[])))
 try:
  d=json.loads((P/(group+'.stdout.log')).read_text(encoding='utf-8'));a=d.get('details',d.get('checks',[]));return a if isinstance(a,list) else []
 except Exception:return []

M={
18:(['customer_orders'],'WEIGHT|OUTSIDE_SERVICE|boundary|30 kg|fractional|meter','Kiểm tra biên khối lượng/khoảng cách, 30 kg và giới hạn 40 km; không tạo giá ngoài vùng.'),
19:(['customer_orders','pricing_provider','open_meteo'],'PRICING_CONTEXT|PRICING_NOT|policy','Provider lỗi/stale bị từ chối bằng mã lỗi; policy/order snapshot giữ nguyên. Weather cache bổ sung ở TC-FULL-068.'),
23:(['customer_orders','scheduled_pickups','pickup_schedule_matching','order_schedule'],'schedule|appointment|SCHEDULE|timezone|matching|pickup','Lịch hợp lệ, quá sớm/quá xa/hết hạn; quote/order giữ lịch và worker không dispatch trước giờ.'),
27:(['person1_backend','sepay'],'payment|PAYMENT|checkout|QR gateway|SePay|ORDER_NOT_FOUND','Payment dùng amount/currency của order; sai owner/currency bị từ chối; sandbox checkout/signature và replay được kiểm tra bằng provider fixture.'),
28:(['person1_backend','sepay'],'SIGNATURE|MISMATCH|CALLBACK|signature','Chữ ký sai và amount/currency/reference sai bị từ chối; callback conflict không áp dụng lại thanh toán.'),
30:(['zero_amount_payment','three_module_integration'],'NO_CHARGE|zero|gateway|charge|payment','Đơn tổng 0 đi nhánh NO_CHARGE; provider checkout/refund không được gọi; replay không ghi kép.'),
31:(['person1_backend','manual_escrow'],'refund|REFUND|cancel|return deduction','Refund đúng số tiền gốc/phí snapshot; hoàn một phần và replay không ghi kép; manual transfer không giả lập tiền đã chuyển.'),
33:(['upload-adapted','shipper-storage-browser'],'','Multipart KYC: file hợp lệ, MIME giả/quá cỡ, owner sai và link hết hạn; storage local tạm, UI upload dùng API mock.'),
35:(['person3_backend.supplement','bank-browser'],'bank|OTP|PASSWORD|REQUEST_NOT_FOUND','Đổi bank cần mật khẩu/OTP; mã sai/hết hạn/dùng lại, owner sai và số 0 đầu được kiểm tra. Owner được xem số đầy đủ theo contract hiện tại; người khác không được đọc.'),
38:(['open_dispatch_race'],'simultaneous|assignment|delivery record|race','Ba vòng hai tiến trình accept đồng thời: đúng một winner/assignment/delivery; race accept/cancel nhất quán.'),
40:(['shipper_delivery'],'status|pickup|delivered|assignment|INVALID_ORDER_STATE|OrderDelivered','Chuyển PICKUP → IN_DELIVERY → ARRIVED → DELIVERED đúng thứ tự; nhảy bước/sai shipper và replay bị kiểm soát.'),
41:(['shipper_delivery'],'GPS|gps|arrival|ARRIVAL|LOCATION|accurate|inaccurate|stale','GPS trong/ngoài vùng, thiếu/sai/stale/accuracy kém; arrival đúng một event và có giới hạn tần suất.'),
42:(['upload-adapted','shipper_delivery'],'FILE|evidence|storage keys|same file','Upload ảnh proof thật, MIME giả/quá cỡ, owner sai/link hết hạn; gắn proof vào delivery bằng file ID đã kiểm tra, không tin metadata client.'),
43:(['shipper_delivery'],'ARRIVAL|EVIDENCE_REQUIRED|delivered with evidence|OrderDelivered|assignment completed','Thiếu arrival/proof bị chặn; đủ điều kiện mới hoàn tất và chỉ tạo một event giao hàng.'),
44:(['shipper_delivery','shipper_policy_workflows.supplement'],'return|Return|RETURN|cancellation|CANCELLATION|fault|permission','Giao thất bại/return/cancellation đúng state, đúng actor; hai phía xác nhận và refund/policy không làm nhầm DELIVERED.'),
45:(['shipper_delivery','customer_reviews'],'returned|RETURNED|eligible|REVIEW_NOT_ALLOWED|completed','RETURNED không đủ điều kiện đánh giá; DELIVERED hợp lệ được tạo review và cập nhật aggregate.'),
46:(['shipper_dashboard','shipper_delivery'],'shipper|today|yesterday|week|month|history|distance|deliveries','Dashboard đếm riêng delivered/returned theo kỳ; history và số liệu chỉ thuộc shipper hiện tại.'),
47:(['person3_backend.supplement','shipper_policy_workflows.supplement'],'earning|payout|PAYOUT|reserve|compensation|percent|replay|refund','Earnings theo policy, tiền lẻ làm tròn một lần, hold khi refund chưa xong; payout không ghi kép và cần bằng chứng đối soát.'),
48:(['person3_backend.supplement'],'notification|mark read|mark unread|NOTIFICATION|mark-all','Notification/read/unread/high-water ID theo owner và workspace; sai notification ID bị từ chối. HTTP ba role bổ sung ở TC-FULL-075.'),
54:(['person1_backend','customer_orders'],'policy|pricing|revision|PRICING|new rule|old paid|new currency|unit rates','Policy validation/activation/revision có lịch sử; quote/order dùng policy tương ứng và không sửa giá snapshot của đơn cũ.'),
56:(['shipper_policy_workflows.supplement','admin_console.supplement'],'violation|fault|deduction|PERMISSION_DENIED|Admin|score|review','Duyệt cancellation/violation đúng actor, policy và lý do; thiếu quyền bị chặn; điểm/finance review được audit.'),
59:(['person1_backend','finance-upload'],'refund|REFUND|operator|receipt','Refund amount/original method/evidence và replay được kiểm tra; multipart receipt thật xác nhận payment/refund thống nhất, bank chưa duyệt bị chặn.'),
60:(['person3_backend.supplement','admin_finance','finance-upload','bank-browser'],'bank|payout|PAYOUT|proof|reconcile|leading|ciphertext|PERMISSION','Bank approval, OTP/masking/owner guards; payout cần đúng amount/currency/evidence và actor được phép.'),
61:(['person3_backend.supplement'],'failed manual|failed record|retry|second payout|TRANSFER_REVIEW','Manual payout thất bại/retry giữ cùng reservation và idempotency key; không retry khi chưa xác nhận giao dịch chưa chuyển tiền.'),
69:(['person3_backend.supplement','upload-adapted'],'signed|download|FILE_NOT_FOUND|LINK_EXPIRED|foreign|integrity|private|FILE_INTEGRITY','File riêng tư owner/role đúng mới đọc/ký link; sai owner/signature/hết hạn/integrity/traversal bị chặn. Multipart dùng volume tạm.'),
70:(['upload-adapted'],'','Multipart thật: basename chuẩn hóa ../../fixture.pdf; sniff MIME server-side; file script/rỗng/quá 5 MiB bị chặn; hash tải về khớp, object bị xóa sau retention.'),
73:([],'','72/72 tổ hợp: 8 trang × 3 viewport 1440/768/390 × loading/empty/error; không tràn ngang hoặc JS error. Đã xem mẫu screenshot create mobile, finance tablet và offers mobile.'),
76:(['migration_compat','sqa_qc_migration'],'','Schema mới chạy toàn bộ migration và chạy lại ledger; schema cũ/constraint/tags/voucher/redemption được kiểm tra không mất dữ liệu hoặc cấp permission kép.')}
PARTIAL={63:'Đã kiểm tra list/filter/RBAC và từ chối sửa điểm qua API read-only. Chưa có thao tác moderation được hỗ trợ/được xác định để xác nhận toàn bộ bước moderation/audit trong Excel.',75:'Đã kiểm tra read/unread và owner isolation bằng HTTP ở ba workspace. Chưa kiểm tra thao tác mở target/deep link từ notification theo định nghĩa Excel.',78:'Chỉ smoke ứng dụng local đúng checkout; chưa có remote staging deployment/commit endpoint và provider sandbox được triển khai.',79:'Luồng local cùng một order đã đạt qua service thật; pricing/payment/mail được inject, proof là metadata fixture. Chưa chạy staging + browser handoff ba vai trò như điều kiện Excel.',80:'Local service ownership matrix với hai người dùng mỗi vai trò đã đạt, cùng HTTP owner/RBAC ở các ca khác. Chưa chạy toàn bộ UI/API matrix trên staging riêng.'}
PARTIAL.pop(75,None)
CASE_DIR=P/'cases';CASE_DIR.mkdir(exist_ok=True);rows=[]
for definition in DEFS:
 v=definition['values'];cid=v[0];n=int(cid[-3:]);raw=P/(cid+'.json');evidence=[];observed=[];suite_runs=[]
 if raw.exists():
  d=json.loads(raw.read_text(encoding='utf-8'));local=d['status'];mode='DIRECT_CASE_TRACE';scope=d.get('scope','');actual=d.get('error') if local=='FAIL' else f"{len(d.get('assertions',[]))} assertions; {len(d.get('http',[]))} HTTP records."
  observed=d.get('assertions',[]);evidence=[raw.name];started=d.get('started_utc');finished=d.get('finished_utc');trace=d
  if (P/(cid+'.stdout.log')).exists():evidence += [cid+'.stdout.log',cid+'.stderr.log']
  if n==74:evidence+=['TC-FULL-074-error.png']
  if n==75:evidence+=['TC-FULL-075-backend.json','TC-FULL-075-target.png']
  if n==77:evidence+=['TC-FULL-077-server.log']
 else:
  assert n in M,cid;groups,pattern,actual=M[n];mode='REGRESSION_ASSERTIONS';scope='Actual existing regression suites on disposable local PostgreSQL/TEMP; fake providers/storage as described in raw logs. Assertions can support multiple case IDs; this is not a claim of an independent 80-test runner.';started=None;finished=None;trace={}
  for group in groups:
   r=meta[group];assert r['exit_code']==0,(cid,group,r);suite_runs.append(r);evidence += [r['stdout'],r['stderr']];a=assertions(group)
   for assertion in a:
    if not pattern or re.search(pattern,assertion.get('name',''),re.I):observed.append(dict(assertion,source=group))
   for suffix in ['.assertions.json','.assertions.json.jsonl']:
    if (P/(group+suffix)).exists():evidence.append(group+suffix)
  if suite_runs:started=min(r['started_utc'] for r in suite_runs);finished=max(r['finished_utc'] for r in suite_runs)
  local='PASS';assert all(x.get('pass',x.get('pass_',False)) for x in observed),(cid,'failed mapped assertion')
  if n==73:
   u=json.loads((P/'full-ui/summary.json').read_text(encoding='utf-8'));assert u['responsive']['total']==72;local='PASS' if u['responsive']['passed']==72 else 'FAIL';evidence=['full-ui/summary.json'];observed=[dict(name=f"{r['role']}/{r['view']}/{r['width']}/{r['state']}",pass_=r['pass']) for r in u['responsive']['rows']];scope=u['scope'];mode='UI_MATRIX';trace=u['responsive']
  if n==76:evidence+=['schema-init.stdout.log','migrations.stdout.log','migrations-repeat.stdout.log']
  if n in [19,20]:evidence.append('TC-FULL-068.json' if n==19 else 'TC-FULL-072.json')
  if n==48:evidence.append('TC-FULL-075.json')
 status='PARTIAL' if n in PARTIAL and local=='PASS' else local
 row=dict(case_id=cid,workbook_sheet='Test case Register',workbook_row=definition['row'],requirement=v[1],module=v[2],title=v[3],preconditions=v[4],steps=v[5],expected=v[6],priority=v[9],status=status,local_execution_result=local,execution_mode=mode,commit=commit,workbook_blob_sha=blob,started_utc=started,finished_utc=finished,scope=scope,actual_result=actual,remaining=PARTIAL.get(n,''),assertions=observed,evidence=list(dict.fromkeys(evidence)),suite_runs=suite_runs)
 if n in [79,80]:row['actual_result']=f"Local service scenario PASS: {len(observed)} assertions. "+trace.get('coverage_limit','')
 if n==63:row['actual_result']+=' API contract hiện tại chỉ đọc review.'
 # Every ID gets a self-contained log with original expectation, observed assertions, HTTP trace and raw evidence references.
 log=CASE_DIR/(cid+'.log');log.write_text(json.dumps(dict(result=row,trace=trace),ensure_ascii=False,indent=2),encoding='utf-8');row['case_log']='cases/'+log.name;rows.append(row)
counts=dict(collections.Counter(r['status'] for r in rows));modes=dict(collections.Counter(r['execution_mode'] for r in rows));assert len(rows)==80 and len({r['case_id'] for r in rows})==80
for r in rows:
 for name in r['evidence']:assert (P/name).exists(),(r['case_id'],name)
summary=dict(commit=commit,branch='dev',workbook_blob_sha=blob,source_url='https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/blob/dev/QAQC%20%281%29-expanded.xlsx',generated_utc=datetime.datetime.now(datetime.timezone.utc).isoformat(),counts=counts,execution_modes=modes,total=80,cases=rows,environment='Disposable PostgreSQL 17.11 at 127.0.0.1:55439, somi_full_test; PHP 8.3.37; Chrome/Playwright; isolated local storage, injected providers; no live transfers or emails',original_requested_suites=json.loads((P/'suite-results.json').read_text(encoding='utf-8'))['suites'],tracked_source_changes=False)
(P/'execution-results.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2),encoding='utf-8')
fields=['case_id','module','title','priority','status','local_execution_result','execution_mode','commit','workbook_blob_sha','workbook_row','started_utc','finished_utc','preconditions','steps','expected','actual_result','scope','remaining','case_log','evidence']
with (P/'execution-results.csv').open('w',newline='',encoding='utf-8-sig') as f:
 w=csv.DictWriter(f,fieldnames=fields,extrasaction='ignore');w.writeheader()
 for r in rows:w.writerow(r|{'evidence':'; '.join(r['evidence'])})
# Rebuild the final reviewable fixture diff including all admin-role corrections, excluding logging/path plumbing.
for name in ['person3_backend','shipper_policy_workflows']:
 original=(ROOT/'tests'/f'{name}.php').read_text(encoding='utf-8');adapted=(P/(name+'.fixture.php')).read_text(encoding='utf-8').replace("'"+(ROOT/'tests').as_posix()+"'",'__DIR__');adapted=adapted.replace("file_put_contents(getenv('SOMI_QA_CHECK_LOG').'.jsonl',json_encode(['name'=>$label,'pass'=>$ok]).PHP_EOL,FILE_APPEND);",'')
 (P/(name+'.fixture.patch')).write_text(''.join(difflib.unified_diff(original.splitlines(True),adapted.splitlines(True),fromfile='tests/'+name+'.php',tofile='adapted-fixture/'+name+'.php')),encoding='utf-8')
(P/'BUGS.md').write_text('''# Findings

## TC-FULL-039 — requirement mismatch (open dispatch)

The Excel case requires an expired individual offer to be rejected. Actual `OfferAcceptService` accepts an own offer with past `expires_at` while the order search window is still valid. The current `MatchingService` creates offers with `expires_at=NULL` and enforces an order-level five-minute search window. Wrong-owner and cancelled-order requests were rejected. Treat this as a requirement/test-policy mismatch pending confirmation, not an automatic decision to restore a 60-second offer timeout. Evidence: `TC-FULL-039.json`, `TC-FULL-039.stdout.log`.

## TC-FULL-074 — login validation error has no input association

Keyboard Tab and accessible login labels pass. Submitting blank login by keyboard displays an alert, but the alert has no ID and the invalid identifier input has no `aria-describedby`, `aria-errormessage` or `aria-invalid`. The required error association fails. Evidence: `TC-FULL-074.json`, `TC-FULL-074-error.png`.

## TC-FULL-075 — order-linked notification has no target action

The Shipper notification popup renders an order-linked item, but offers only a mark-read button. Clicking the title does not open the linked order or navigate away from offers. Backend read/unread and ownership checks for three roles passed separately; the target-opening step fails. Evidence: `TC-FULL-075.json`, `TC-FULL-075-backend.json`, `TC-FULL-075-target.png`.

## Additional accessibility observation

`#offerSort` in the Shipper offers page has no accessible label. This was found during the broader UI scan. Evidence: `full-ui/summary.json` and `full-ui/shipper-offers-390-empty.png`.

## Original-suite drift retained

- `person3_backend`: Admin file listing omitted the `ADMIN` argument and hit the default Customer role. The supplementary fixture corrects the role and expected privacy error code; the original FAIL remains recorded.
- `shipper_matching`: expects a 60-second individual-offer deadline, whereas current open dispatch uses no per-offer deadline. New matching and real process race checks passed; TC-FULL-039 records the Excel mismatch separately.
- `shipper_policy_workflows`: old fixture adds delivery proof before arrival. Supplementary fixture records actual GPS/arrival first and then passes.
- `person3_upload_http`: old fixture forbids Customer KYC upload, while current onboarding allows it. Adapted multipart checks validate the current contract, proof ownership, MIME/size and filename handling.
- `person3-browser`: old fixture supplies only a masked bank number but current owner editor reads `account_number`. The current dedicated bank browser passed. This legacy browser run remains failed in the raw logs.

Supplementary fixtures are test artifacts under this run folder; application source and Git HEAD were not changed.
''',encoding='utf-8')
def link(name):return '['+name+']('+ (P/name).as_posix()+')'
lines=['# Kết quả kiểm thử SOMI', '',f'Commit kiểm thử: `{commit}` · nhánh `dev` · không sửa source được Git theo dõi.', '',f"80 dòng kết quả: **{counts.get('PASS',0)} Pass · {counts.get('FAIL',0)} Fail · {counts.get('PARTIAL',0)} Partial**.", '',f"Cách ghi nhận: {modes.get('DIRECT_CASE_TRACE',0)} ca có trace riêng; {modes.get('REGRESSION_ASSERTIONS',0)} ca đối chiếu assertion/bộ regression thực sự đã chạy; {modes.get('UI_MATRIX',0)} ca dùng ma trận UI. Không coi Excel hoặc chạy lại CI là bằng chứng thực thi 80 ca độc lập.", '', 'Môi trường: PostgreSQL mới chỉ lắng nghe loopback `127.0.0.1:55439`, database `somi_full_test`; PHP 8.3.37; Chrome/Playwright; storage tạm. Provider thanh toán/bản đồ/mail được inject hoặc mock trong fixture. Không có chuyển tiền/gửi email thật. Các server/cluster của đợt chạy được dừng sau mỗi lượt.', '',f'Nguồn: workbook blob `{blob}`, sheet `Test case Register`, dòng 158–237. Bản nguồn giữ nguyên tại '+link('source.xlsx')+'.', '', '## person3_backend', '', 'Bộ gốc: **FAIL**, `Ticket not found` khi gọi listing Admin mà thiếu role. Bản fixture bổ sung: **PASS**. Xem '+link('person3_backend.stderr.log')+', '+link('person3_backend.supplement.stdout.log')+' và '+link('person3_backend.fixture.patch')+'.', '', '## shipper_matching', '', 'Bộ gốc: **FAIL**, expectation deadline 60 giây không còn khớp open dispatch. Matching mới và race accept đồng thời đạt; TC-FULL-039 vẫn Fail so với Excel. Xem '+link('shipper_matching.stderr.log')+' và '+link('open_dispatch_race.stdout.log')+'.', '', '## shipper_policy_workflows', '', 'Bộ gốc: **FAIL**, `ARRIVAL_REQUIRED`. Fixture bổ sung ghi GPS/arrival rồi chạy tiếp: **PASS**. Xem '+link('shipper_policy_workflows.stderr.log')+', '+link('shipper_policy_workflows.supplement.stdout.log')+' và '+link('shipper_policy_workflows.fixture.patch')+'.', '', '## TC-FULL-001 đến TC-FULL-080', '', 'Pass chỉ áp dụng cho phạm vi đã nêu trong log. Partial giữ rõ bước/điều kiện chưa được xác nhận; local service pass không thay thế staging/browser E2E.', '', '| Ca | Kết quả | Tên ca | Log |', '|---|---|---|---|']
for r in rows:lines.append('| '+r['case_id']+' | '+r['status']+' | '+r['title'].replace('|','/')+' | '+link(r['case_log'])+' |')
lines+=['','## Ca chưa đủ điều kiện kết luận Pass','']
for r in rows:
 if r['status']=='PARTIAL':lines.append('- **'+r['case_id']+'**: '+r['remaining'])
lines+=['','## Phát hiện và dữ liệu chi tiết','',link('BUGS.md')+' · '+link('execution-results.csv')+' · '+link('execution-results.json'), '', 'UI: 72/72 tổ hợp responsive và 48/48 tổ hợp Voucher/Rating/Chatbot đạt với API mock. Đã xác nhận vi/en qua reload/chuyển workspace và định dạng tiền/ngày. Lỗi accessibility đăng nhập được ghi riêng, không bị che bởi tổng UI Pass.', '', 'Các lần lỗi do harness được lưu trong thư mục attempt tương ứng; kết quả gốc và kết quả bổ sung không được gộp thành một lần chạy Pass.']
(P/'REPORT.md').write_text('\n'.join(lines)+'\n',encoding='utf-8')
print(json.dumps(dict(counts=counts,modes=modes,total=len(rows)),ensure_ascii=False))
