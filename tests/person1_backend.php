<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../app/Config/database.php';
require_once __DIR__.'/../app/Services/CustomerOrderService.php';
require_once __DIR__.'/../app/Services/AdminService.php';
require_once __DIR__.'/../app/Services/AdminConsoleService.php';
require_once __DIR__.'/../app/Services/AdminPolicyService.php';
require_once __DIR__.'/../app/Services/Person1Worker.php';
require_once __DIR__.'/../app/Services/AuthRateLimiter.php';
$checks=0;
$qaDetails=[];
register_shutdown_function(static function(){global $qaDetails; $file=getenv('SOMI_QA_CHECK_LOG');if($file)file_put_contents($file,json_encode(['assertions'=>$qaDetails],JSON_PRETTY_PRINT));});
function check(bool $ok,string $label):void{global $checks,$qaDetails;$checks++;$qaDetails[]=['name'=>$label,'pass'=>$ok];if(!$ok)throw new RuntimeException('FAILED: '.$label);}
function value(PDO $db,string $sql,array $args=[]){$q=$db->prepare($sql);$q->execute($args);return $q->fetchColumn();}
function tx(PDO $db,callable $fn){$db->beginTransaction();try{$r=$fn();$db->commit();return $r;}catch(Throwable $e){$db->rollBack();throw $e;}}
function rejects(callable $fn,string $code):void{try{$fn();}catch(DeliveryApiError $e){check($e->errorCode===$code,$code.' got '.$e->errorCode);return;}throw new RuntimeException('Expected '.$code);}
final class TestGateway implements PaymentProvider{
    public function name():string{return 'TEST';}public function assertConfigured():void{}
    public array $checkoutCalls=[];
    public function checkout(array $p,string $key):array{$this->checkoutCalls[]=$p;return ['provider_payment_ref'=>'TEST-'.$p['payment_id'],'checkout_url'=>'https://example.invalid/pay'];}
    public function reconcile(array $p):array{return ['status'=>'PENDING'];}
    public function refund(array $r,array $p,string $key):array{return ['kind'=>'REFUND','payment_id'=>$p['payment_id'],'event_id'=>'refund-'.$r['refund_id'],'refund_id'=>$r['refund_id'],'provider_payment_ref'=>$p['provider_payment_ref'],'provider_refund_id'=>'test-refund-'.$r['refund_id'],'amount_minor'=>$r['refund_amount_minor'],'currency_code'=>$r['currency_code'],'status'=>'SUCCEEDED'];}
    public function verifyCallback(string $raw,array $headers):array{throw new LogicException('No external callback in fixtures.');}
}
try{
    $db=somi_db();$db->exec('SET search_path TO pg_temp, pg_catalog');
    $sql=file_get_contents(__DIR__.'/../database/SOMI_database.sql');
    $sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^CREATE SCHEMA[^;]+;\s*|^SET search_path[^;]+;\s*/m','',$sql);
    $sql=preg_replace('/CREATE FUNCTION erase_identity_document_on_account_close\(\).*?(?=CREATE TABLE shipper_score_policies)/s','',$sql);
    $db->exec(str_replace('CREATE TABLE ','CREATE TEMP TABLE ',$sql));
    foreach(['20261105_customer_orders','20261105_approved_pricing','20261105_distance_weight_pricing','20261106_person1_backend','20261112_shipper_policy_workflows'] as $migration){
        $sql=file_get_contents(__DIR__.'/../database/migrations/'.$migration.'.sql');$sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m','',$sql);$db->exec(str_replace('CREATE TABLE ','CREATE TEMP TABLE ',$sql));
    }
    check(value($db,"SELECT current_setting('search_path')")==='pg_temp, pg_catalog','isolated schema');
    check((int)value($db,"SELECT count(*) FROM pg_class WHERE relnamespace=pg_my_temp_schema() AND relname IN ('users','orders','payments','refunds','email_messages','background_jobs','audit_logs')")===7,'all writes use temporary tables');
    putenv('SOMI_MESSAGE_ENCRYPTION_KEY='.base64_encode(random_bytes(32)));
    $db->exec("INSERT INTO users(full_name,email,phone,password_hash,nationality_code,date_of_birth,gender,app_language,account_status,email_verified_at,phone_verified_at) VALUES ('Admin','admin@example.invalid','0900000001','test','VN','2000-01-01','M','vi','ACTIVE',now(),now()),('Customer','customer@example.invalid','0900000002','test','VN','2000-01-01','M','vi','ACTIVE',now(),now()),('Other','other@example.invalid','0900000003','test','US','2000-01-01','F','en','ACTIVE',now(),now()),('Shipper','shipper@example.invalid','0900000004','test','VN','2000-01-01','M','vi','ACTIVE',now(),now()); INSERT INTO customer_profiles(user_id) VALUES (2),(3); INSERT INTO shipper_profiles(user_id,vehicle_type,vehicle_registration) VALUES (4,'TEST','TEST'); INSERT INTO user_roles(user_id,role_id) SELECT v.id,r.role_id FROM (VALUES(1,'ADMIN'),(2,'CUSTOMER'),(3,'CUSTOMER'),(4,'SHIPPER'))v(id,role) JOIN roles r ON r.role_code=v.role; INSERT INTO parcel_categories(category_code,name_vi,name_en,restriction_type) VALUES('TEST','Test','Test','ALLOWED');");
    $db->exec('ALTER TABLE deliveries ADD COLUMN IF NOT EXISTS arrived_at TIMESTAMPTZ');
    $admin=new AdminService($db);$policies=new AdminPolicyService($db);$gateway=new TestGateway();$payments=new PaymentService($db,$gateway);$orders=new CustomerOrderService($db);
    AccessControl::requirePermission($db,1,'ADMIN','payment.refund');check(true,'admin permission seeded');
    rejects(fn()=>AccessControl::requirePermission($db,2,'ADMIN','payment.refund'),'PERMISSION_DENIED');
    // Roll back the account fixtures so later scenarios keep their original data.
    $db->beginTransaction();
    try {
        $console = new AdminConsoleService($db);
        $db->prepare('UPDATE users SET full_name=? WHERE user_id=3')->execute(['Rate%_A\\B']);
        foreach (['%', '_', '\\', '%_A\\B', 'rAtE'] as $needle) {
            $filter = ['q' => $needle];
            $lists = [$admin->users(1, $filter), $console->accounts(1, $filter)['items']];
            foreach ($lists as $i => $list) {
                check(count($list) === 1 && (int)$list[0]['user_id'] === 3, "BUG-01 literal search $i: $needle");
            }
        }
        foreach (['RateX', 'Rate%XA', 'missing', 'ZZ%_'] as $needle) {
            $filter = ['q' => $needle];
            check($admin->users(1, $filter) === [], "BUG-01 no match: $needle");
            check($console->accounts(1, $filter)['items'] === [], "BUG-01 console no match: $needle");
        }
        $db->exec("INSERT INTO user_roles(user_id,role_id) SELECT 3,role_id FROM roles WHERE role_code='ADMIN'");
        $db->exec("UPDATE users SET account_status='PENDING_VERIFICATION',email_verified_at=NULL,phone_verified_at=NULL WHERE user_id=3");
        $admin->accountStatus(1, 3, 'SUSPENDED', 'BUG-02 regression');
        check(value($db, 'SELECT account_status FROM users WHERE user_id=3') === 'SUSPENDED', 'BUG-02 pending admin can be suspended');
        check(value($db, 'SELECT account_status FROM users WHERE user_id=1') === 'ACTIVE', 'BUG-02 active admin remains');
        check((int)value($db, "SELECT count(*) FROM account_status_history WHERE user_id=3 AND old_status='PENDING_VERIFICATION' AND new_status='SUSPENDED'") === 1, 'BUG-02 history recorded once');
        rejects(fn()=>$admin->accountStatus(1, 3, 'ACTIVE', 'Still unverified'), 'VERIFICATION_REQUIRED');
    } finally {
        $db->rollBack();
    }
    rejects(fn()=>tx($db,fn()=>$admin->accountStatus(1,1,'SUSPENDED','Test')),'SELF_STATUS_CHANGE_FORBIDDEN');
    tx($db,fn()=>$admin->accountStatus(1,3,'SUSPENDED','Test'));rejects(fn()=>AccessControl::requirePermission($db,3,'CUSTOMER','order.create'),'PERMISSION_DENIED');
    tx($db,fn()=>$admin->accountStatus(1,3,'ACTIVE','Test'));check(value($db,'SELECT account_status FROM users WHERE user_id=3')==='ACTIVE','unlock verified account');
    $request=tx($db,fn()=>$admin->requestNationality(3,'VN','Test'));tx($db,fn()=>$admin->reviewNationality(1,(int)$request['request_id'],'APPROVED','Test'));check(value($db,'SELECT app_language FROM users WHERE user_id=3')==='vi','nationality approval updates future language');
    rejects(fn()=>tx($db,fn()=>$admin->reviewNationality(1,(int)$request['request_id'],'APPROVED','Test')),'REQUEST_ALREADY_REVIEWED');
    $db->exec("INSERT INTO user_identity_documents(user_id,document_type,document_country_code,identity_number_ciphertext,review_status) VALUES(4,'NATIONAL_ID','VN','TEST-NOT-A-REAL-IDENTITY','PENDING')");
    tx($db,fn()=>$admin->reviewShipper(1,4,'NEEDS_INFO','Test'));check(value($db,'SELECT verification_status FROM shipper_profiles WHERE user_id=4')==='NEEDS_INFO','KYC needs information');
    rejects(fn()=>tx($db,fn()=>$admin->reviewShipper(1,4,'APPROVED','')),'APPLICATION_INCOMPLETE');check(value($db,'SELECT verification_status FROM shipper_profiles WHERE user_id=4')==='NEEDS_INFO','Incomplete legacy KYC remains blocked');
    tx($db,fn()=>AuditService::record($db,1,'ADMIN','TEST','USER',2,[],['password'=>'secret','nested'=>['token'=>'secret']]));check(!str_contains((string)value($db,"SELECT new_value FROM audit_logs WHERE action='TEST'"),'secret'),'recursive audit redaction');
    $earning=['policy_type'=>'SUCCESSFUL_DELIVERY_PERCENT','currency_code'=>'VND','percentage_rate'=>'80.0000'];tx($db,function()use($policies,$earning){$policies->earning(1,$earning);$policies->earning(1,$earning);});check((int)value($db,'SELECT count(*) FROM shipper_earning_policies WHERE effective_until IS NULL')===1,'earning revisions do not overlap');
    tx($db,function()use($policies){$p=['deduction_points'=>'1.00','lock_threshold'=>'2.00','recovery_points'=>'3.00'];$policies->score(1,$p);$policies->score(1,$p);});check((int)value($db,'SELECT count(*) FROM shipper_score_policies WHERE effective_until IS NULL')===1,'score revisions do not overlap');
    $bands=[['start'=>'00:00:00','end'=>'12:00:00','multiplier'=>'1.0000'],['start'=>'12:00:00','end'=>'00:00:00','multiplier'=>'1.0000']];AdminPolicyService::validateTimeBands($bands);check(true,'full week coverage');rejects(fn()=>AdminPolicyService::validateTimeBands([$bands[0]]),'VALIDATION_ERROR');
    $pricing=['policy_name'=>'TEST ONLY','currency_code'=>'VND','base_fee_minor'=>'100','included_distance_km'=>'3.000','per_km_minor'=>'1','included_weight_kg'=>'3.000','per_kg_minor'=>'1','max_weight_kg'=>'30.000','max_distance_km'=>'40.000','return_fee_minor'=>'10','time_bands'=>$bands,'weather_bands'=>array_map(fn($c)=>['condition'=>$c,'label'=>$c,'multiplier'=>'1.0000'],['NORMAL','LIGHT_RAIN','RAIN'])];
    $p=tx($db,fn()=>$policies->createPricing(1,$pricing));check(!$p['active'],'new policy requires activation');tx($db,fn()=>$policies->activate(1,(int)$p['pricing_policy_id']));check((int)value($db,'SELECT count(*) FROM pricing_policies WHERE active')===1,'one active pricing policy');
    function newOrder(PDO $db,string $currency='VND'):int{
        $q=$db->prepare("INSERT INTO orders(order_code,customer_id,currency_code,app_language_at_order,distance_km,pickup_address,pickup_latitude,pickup_longitude,sender_name,sender_phone,delivery_address,delivery_latitude,delivery_longitude,receiver_name,receiver_phone,category_id,estimated_weight_kg,distance_fee_minor,time_multiplier,weather_multiplier,total_charge_minor,return_fee_minor) VALUES (?,2,?,?,4,'TEST',10,106,'S','0900000002','TEST',10,106,'R','0900000003',1,1,100,1,1,100,10) RETURNING order_id");$q->execute(['TEST-'.bin2hex(random_bytes(6)),$currency,$currency==='VND'?'vi':'en']);return (int)$q->fetchColumn();
    }
    $id=newOrder($db);rejects(fn()=>tx($db,fn()=>$payments->create(3,$id,'CARD','fixture-0001')),'ORDER_NOT_FOUND');
    $pay=tx($db,fn()=>$payments->create(2,$id,'CARD','fixture-0001'));check(tx($db,fn()=>$payments->create(2,$id,'CARD','fixture-0001'))['payment_id']===$pay['payment_id'],'payment creation replay');rejects(fn()=>tx($db,fn()=>$payments->create(2,$id,'CARD','fixture-0002')),'PAYMENT_ALREADY_EXISTS');
    $worker=new Person1Worker($db,$gateway,static fn()=> 'test-message-id');$worker->execute(['kind'=>'PAYMENT_CHECKOUT','payload'=>['payment_id'=>$pay['payment_id']]]);
    $sent=$gateway->checkoutCalls[0]??[];
    check(count($gateway->checkoutCalls)===1 && (int)($sent['order_id']??0)===$id
        && (string)$sent['amount_minor']===(string)value($db,'SELECT total_charge_minor FROM orders WHERE order_id=?',[$id])
        && $sent['currency_code']===value($db,'SELECT currency_code FROM orders WHERE order_id=?',[$id]),
        'TC-FULL-027 checkout matches persisted order, amount and currency');
    $snapshotPayment=static fn()=>value($db,"SELECT jsonb_build_array(to_jsonb(p),to_jsonb(o),
        (SELECT count(*) FROM payment_transactions t WHERE t.payment_id=p.payment_id))
        FROM payments p JOIN orders o USING(order_id) WHERE p.payment_id=?",[$pay['payment_id']]);
    $beforeMismatch=$snapshotPayment();
    $event=['kind'=>'PAYMENT','payment_id'=>$pay['payment_id'],'event_id'=>'test-paid-1','provider_payment_ref'=>'TEST-'.$pay['payment_id'],'amount_minor'=>'100','currency_code'=>'VND','status'=>'PAID'];
    rejects(fn()=>tx($db,fn()=>$payments->applyVerified(array_replace($event,['amount_minor'=>'99']),'TEST')),'PAYMENT_MISMATCH');
    check($beforeMismatch!==false && $beforeMismatch===$snapshotPayment(),'TC-FULL-028 rejected amount leaves order, payment and receipt count intact');
    $receipts=static fn()=>value($db,"SELECT coalesce(jsonb_agg(to_jsonb(t) ORDER BY provider_transaction_id),'[]')
        FROM payment_transactions t WHERE payment_id=?",[$pay['payment_id']]);
    $beforeReceipts=$receipts();
    tx($db,fn()=>$payments->applyVerified($event,'TEST'));check(value($db,'SELECT status FROM orders WHERE order_id=?',[$id])==='SEARCHING_SHIPPER','verified payment starts matching');
    $paidReceipts=$receipts();
    check(count(json_decode($paidReceipts,true))===count(json_decode($beforeReceipts,true))+1,'TC-FULL-029 one new receipt');
    check(tx($db,fn()=>$payments->applyVerified($event,'TEST'))['duplicate'],'callback replay');
    check($paidReceipts===$receipts(),'TC-FULL-029 replay leaves ledger intact');
    rejects(fn()=>tx($db,fn()=>$payments->applyVerified(array_replace($event,['status'=>'FAILED']),'TEST')),'CALLBACK_CONFLICT');
    tx($db,fn()=>$orders->cancel(2,$id,'Test'));$refund=tx($db,fn()=>$payments->requestRefund($id,'CUSTOMER_CANCELLATION','event-refund:'.$id.':CUSTOMER_CANCELLATION'));check((string)$refund['refund_amount_minor']==='100','cancel refund amount');rejects(fn()=>tx($db,fn()=>$payments->requestRefund($id,'CUSTOMER_CANCELLATION','other-key')),'REFUND_ALREADY_RESERVED');
    $worker->execute(['kind'=>'REFUND','payload'=>['refund_id'=>$refund['refund_id']]]);$worker->execute(['kind'=>'REFUND','payload'=>['refund_id'=>$refund['refund_id']]]);check(value($db,'SELECT status FROM payments WHERE payment_id=?',[$pay['payment_id']])==='REFUNDED','refund is confirmed once');
    $late=newOrder($db);$lp=tx($db,fn()=>$payments->create(2,$late,'GATEWAY','fixture-late'));tx($db,fn()=>$orders->cancel(2,$late,'Test'));tx($db,fn()=>$payments->applyVerified(array_replace($event,['payment_id'=>$lp['payment_id'],'event_id'=>'late-paid','provider_payment_ref'=>'LATE']),'TEST'));check(value($db,'SELECT status FROM orders WHERE order_id=?',[$late])==='CANCELLED','late payment cannot reopen cancellation');check((int)value($db,"SELECT count(*) FROM order_events WHERE order_id=? AND event_type='RefundRequested'",[$late])===1,'late payment requests refund');
    while(Person1EventConsumer::consumeOne($db)){}check((int)value($db,'SELECT count(*) FROM refunds WHERE order_id=?',[$late])===1,'event consumer reserves late-payment refund');check(!Person1EventConsumer::consumeOne($db),'event receipt deduplication');
    tx($db,fn()=>EmailService::enqueue($db,3,'VERIFY_EMAIL','fixture-email',['code'=>'123456']));$email=value($db,"SELECT email_id FROM email_messages WHERE deduplication_key='fixture-email'");check(!str_contains((string)value($db,'SELECT encrypted_payload FROM email_messages WHERE email_id=?',[$email]),'123456'),'OTP encrypted at rest');
    $worker->execute(['kind'=>'EMAIL','payload'=>['email_id'=>$email]]);check(value($db,'SELECT status FROM email_messages WHERE email_id=?',[$email])==='ACCEPTED','email worker accepted');check(value($db,'SELECT encrypted_payload FROM email_messages WHERE email_id=?',[$email])===null,'sent email payload purged');
    tx($db,fn()=>EmailService::enqueue($db,3,'VERIFY_EMAIL','fixture-expired',['code'=>'654321']));$email=value($db,"SELECT email_id FROM email_messages WHERE deduplication_key='fixture-expired'");$db->prepare("UPDATE email_messages SET expires_at=now()-interval '1 hour' WHERE email_id=?")->execute([$email]);$worker->execute(['kind'=>'EMAIL','payload'=>['email_id'=>$email]]);check(value($db,'SELECT status FROM email_messages WHERE email_id=?',[$email])==='EXPIRED','expired code never sent');
    $db->exec("UPDATE background_jobs SET status='DONE'");tx($db,fn()=>JobQueue::enqueue($db,'EMAIL','fixture-lease',['email_id'=>'1']));$j=JobQueue::claim($db);check($j!==null&&JobQueue::claim($db)===null,'running job cannot be claimed twice');JobQueue::finish($db,$j,'TEST_FAILURE');check(value($db,'SELECT status FROM background_jobs WHERE job_id=?',[$j['job_id']])==='PENDING','failed job retries');$db->prepare("UPDATE background_jobs SET available_at=now()-interval '1 second',attempts=7 WHERE job_id=?")->execute([$j['job_id']]);$j=JobQueue::claim($db);JobQueue::finish($db,$j,'TEST_FAILURE');check(value($db,'SELECT status FROM background_jobs WHERE job_id=?',[$j['job_id']])==='FAILED','bounded retry exhaustion');
    putenv('SEPAY_ENVIRONMENT=sandbox');putenv('SEPAY_MERCHANT_ID=TEST-MERCHANT');putenv('SEPAY_SECRET_KEY=test-signing-key');putenv('SEPAY_IPN_SECRET='.str_repeat('x',32));putenv('SOMI_PUBLIC_URL=https://example.invalid');$sepay=new SePayPaymentProvider();
    $sid=newOrder($db);$sp=tx($db,fn()=>(new PaymentService($db))->create(2,$sid,'GATEWAY','fixture-sepay'));check($sp['provider']==='SEPAY'&&$sp['checkout_url']!==null,'QR gateway uses SePay');$form=$sepay->form($sp,'en');check($form['action']==='https://pay-sandbox.sepay.vn/v1/checkout/init'&&$form['fields']['lang']==='en','sandbox form and English');$signed=$form['fields'];unset($signed['lang'],$signed['signature']);$parts=[];foreach($signed as $k=>$v)$parts[]=$k.'='.$v;check(hash_equals(base64_encode(hash_hmac('sha256',implode(',',$parts),'test-signing-key',true)),$form['fields']['signature']),'SePay signature');
    $raw=json_encode(['notification_type'=>'ORDER_PAID','order'=>['order_invoice_number'=>$sp['provider_payment_ref'],'order_status'=>'CAPTURED','order_currency'=>'VND','order_amount'=>'100.00'],'transaction'=>['id'=>'test-ipn','transaction_type'=>'PAYMENT','transaction_status'=>'APPROVED','transaction_currency'=>'VND','transaction_amount'=>'100']]);rejects(fn()=>$sepay->verifyCallback($raw,[]),'INVALID_CALLBACK_SIGNATURE');$event=$sepay->verifyCallback($raw,['X-Secret-Key'=>str_repeat('x',32)]);tx($db,fn()=>(new PaymentService($db))->applyVerified($event,'SEPAY'));check(value($db,'SELECT status FROM orders WHERE order_id=?',[$sid])==='SEARCHING_SHIPPER','SePay IPN maps to verified payment');
    $usd=newOrder($db,'USD');rejects(fn()=>tx($db,fn()=>(new PaymentService($db))->create(2,$usd,'CARD','fixture-usd')),'PAYMENT_CURRENCY_UNSUPPORTED');check((int)value($db,'SELECT count(*) FROM payments WHERE order_id=?',[$usd])===0,'USD rejection creates no payment');rejects(fn()=>$sepay->refund([],[],''),'SEPAY_REFUND_REVIEW_REQUIRED');
    rejects(fn()=>tx($db,fn()=>$payments->applyVerified(array_replace($event,['event_id'=>'foreign-ref','provider_payment_ref'=>'WRONG']),'SEPAY')),'PAYMENT_MISMATCH');
    rejects(fn()=>tx($db,fn()=>$payments->applyVerified(array_replace($event,['event_id'=>'wrong-currency','currency_code'=>'USD']),'SEPAY')),'PAYMENT_MISMATCH');
    $sepayRefund=tx($db,fn()=> $orders->cancel(2,$sid,'Test'));$sr=tx($db,fn()=>(new PaymentService($db))->requestRefund($sid,'CUSTOMER_CANCELLATION','event-refund:'.$sid.':CUSTOMER_CANCELLATION'));
    (new Person1Worker($db))->execute(['kind'=>'REFUND','payload'=>['refund_id'=>$sr['refund_id']]]);check(value($db,'SELECT status FROM refunds WHERE refund_id=?',[$sr['refund_id']])==='PROCESSING','SePay refund awaits real operator confirmation');
    $proof=['provider_refund_id'=>'TEST-OPERATOR-REFUND','original_payment_reference'=>$sp['provider_payment_ref'],'evidence_reference'=>'TEST-NOT-A-REAL-REFUND','amount_minor'=>'100','currency_code'=>'VND','original_method_confirmed'=>true];
    rejects(fn()=>tx($db,fn()=>(new PaymentService($db))->reconcileProviderRefund(1,(int)$sr['refund_id'],array_replace($proof,['original_method_confirmed'=>false]))),'ORIGINAL_METHOD_REQUIRED');
    tx($db,fn()=>(new PaymentService($db))->reconcileProviderRefund(1,(int)$sr['refund_id'],$proof));check(value($db,'SELECT status FROM payments WHERE payment_id=?',[$sp['payment_id']])==='REFUNDED','operator proof confirms original-method refund');
    check(tx($db,fn()=>(new PaymentService($db))->reconcileProviderRefund(1,(int)$sr['refund_id'],$proof))['duplicate'],'operator refund replay');
    $returned=newOrder($db);$rp=tx($db,fn()=>$payments->create(2,$returned,'CARD','fixture-return'));tx($db,fn()=>$payments->applyVerified(['kind'=>'PAYMENT','payment_id'=>$rp['payment_id'],'event_id'=>'return-paid','provider_payment_ref'=>'RETURN','amount_minor'=>'100','currency_code'=>'VND','status'=>'PAID'],'TEST'));$db->prepare("UPDATE orders SET status='RETURNED' WHERE order_id=?")->execute([$returned]);$rr=tx($db,fn()=>$payments->requestRefund($returned,'RETURN_FEE_DEDUCTION','event-refund:'.$returned.':RETURN_FEE_DEDUCTION'));check((string)$rr['refund_amount_minor']==='90'&&(string)$rr['deducted_fee_minor']==='10','return refund deducts snapshot fee');$worker->execute(['kind'=>'REFUND','payload'=>['refund_id'=>$rr['refund_id']]]);check(value($db,'SELECT status FROM payments WHERE payment_id=?',[$rp['payment_id']])==='PARTIALLY_REFUNDED','return deduction preserves partial refund status');
    $feeOrder=newOrder($db);$db->prepare('UPDATE orders SET pricing_snapshot=CAST(? AS jsonb) WHERE order_id=?')->execute([json_encode(['cancellation_fees'=>['PENDING_PAYMENT'=>'7']]),$feeOrder]);tx($db,fn()=>$orders->cancel(2,$feeOrder,'Test'));check((string)value($db,'SELECT cancellation_fee_minor FROM orders WHERE order_id=?',[$feeOrder])==='7','cancellation uses snapshotted state fee');
    $db->prepare("UPDATE background_jobs SET status='DONE'")->execute();tx($db,fn()=>JobQueue::enqueue($db,'EMAIL','fixture-fenced',['email_id'=>'1']));$stale=JobQueue::claim($db);$db->prepare("UPDATE background_jobs SET locked_until=now()-interval '1 second' WHERE job_id=?")->execute([$stale['job_id']]);$fresh=JobQueue::claim($db);JobQueue::finish($db,$stale);check(value($db,'SELECT status FROM background_jobs WHERE job_id=?',[$fresh['job_id']])==='RUNNING','stale worker cannot acknowledge a new lease');JobQueue::finish($db,$fresh);
    AuthRateLimiter::hit($db,'fixture-rate',1);rejects(fn()=>AuthRateLimiter::hit($db,'fixture-rate',1),'RATE_LIMITED');check(!str_contains((string)value($db,'SELECT bucket_hash FROM auth_rate_limits LIMIT 1'),'fixture'),'rate limit identifiers hashed');
    $plain=EncryptedPayload::seal(['value'=>'test']);$plain[strlen($plain)-3]=$plain[strlen($plain)-3]==='A'?'B':'A';$integrity=false;try{EncryptedPayload::open($plain);}catch(RuntimeException $e){$integrity=true;}check($integrity,'encrypted payload integrity check');
    foreach(['VERIFY_EMAIL','RESET_PASSWORD','OrderCreated','PaymentConfirmed','OrderCancelled','OrderDelivered','OrderReturning','OrderReturned','RefundSucceeded']as $template){$vn=EmailService::render($template,'vi',[]);$en=EmailService::render($template,'en',[]);check($vn[0]!==$en[0],'bilingual template '.$template);}
    require_once __DIR__.'/../app/Services/PhoneVerificationService.php';putenv('SOMI_PHONE_OTP_MODE=demo');$db->exec('UPDATE users SET phone_verified_at=NULL WHERE user_id=2');$code=PhoneVerificationService::sendCode(2);check(is_string($code)&&preg_match('/^[0-9]{6}$/D',$code)===1,'explicit demo phone code');check(password_verify($code,(string)value($db,'SELECT code_hash FROM phone_verifications WHERE user_id=2 ORDER BY verification_id DESC LIMIT 1')),'phone code stored as password hash');PhoneVerificationService::verifyCode(2,$code);check(value($db,'SELECT phone_verified_at FROM users WHERE user_id=2')!==null,'demo phone verification');
    require_once __DIR__.'/../app/Services/PasswordResetService.php';putenv('SOMI_APP_URL=https://example.invalid');PasswordResetService::request('customer@example.invalid','en');$payload=EncryptedPayload::open((string)value($db,"SELECT encrypted_payload FROM email_messages WHERE template_code='RESET_PASSWORD' AND user_id=2 ORDER BY email_id DESC LIMIT 1"));check(str_contains($payload['subject'],'SOMI')&&!str_contains($payload['subject'],'Reset'),'reset language comes from account rather than request');preg_match('/token=([a-f0-9]{64})/',$payload['text'],$token);PasswordResetService::reset($token[1],'test-new-password');check(password_verify('test-new-password',(string)value($db,'SELECT password_hash FROM users WHERE user_id=2')),'queued reset token remains usable');
    echo "PASS: $checks Person 1 checks; TEMP tables only; no real provider calls, email or funds.\n";
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();fwrite(STDERR,get_class($e).': '.$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);}
