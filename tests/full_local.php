<?php
declare(strict_types=1);
// Local evidence only. Keep full acceptance separate from these service checks.
if (PHP_SAPI !== 'cli' || getenv('SOMI_ALLOW_TEST_SCHEMA') !== '1'
    || !in_array(getenv('SOMI_DB_HOST'), ['127.0.0.1','localhost'], true)) exit(2);
$root = dirname(__DIR__);
require __DIR__.'/shipper_fixtures.php';
foreach (['AdminConsoleService','AuditService','CustomerReviewService','ShipperAvailabilityService',
    'MatchingService','OfferAcceptService','OfferService','PrivateStorageService','DeliveryService',
    'DeliveryCompletionService','ShipperLocationService','ApprovedShipperPolicyRelease','Person1Worker',
    'PaymentService','OrderQuoteService','Person1EventConsumer','Person3Worker'] as $service) {
    require_once $root.'/app/Services/'.$service.'.php';
}
putenv('SOMI_STORAGE_DRIVER=local');
putenv('SOMI_STORAGE_PROVIDER=filesystem');
putenv('SOMI_PAYOUT_MODE=manual');
putenv('SOMI_MESSAGE_ENCRYPTION_KEY='.base64_encode(random_bytes(32)));
$db = shipper_test_db();
if (value($db, 'SHOW search_path') !== 'pg_temp, pg_catalog') exit(2);
function applyFixture(PDO $db, string $migration): void
{
    $sql = file_get_contents(__DIR__.'/../database/migrations/'.$migration.'.sql');
    $sql = preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m', '', $sql);
    $db->exec(str_replace('CREATE TABLE ', 'CREATE TEMP TABLE ', $sql));
}
function moderationChecks(PDO $db): void
{
    applyFixture($db, '20261130_sqa_qc_features');
    $id = paid_order($db);
    $db->prepare("UPDATE orders SET status='DELIVERED',completed_at=now() WHERE order_id=?")->execute([$id]);
    $db->prepare("INSERT INTO order_assignments(order_id,shipper_id,assignment_status) VALUES(?,3,'COMPLETED')")->execute([$id]);
    $code = value($db, 'SELECT order_code FROM orders WHERE order_id=?', [$id]);
    $customer = new CustomerReviewService($db);
    $created = tx($db, fn()=>$customer->create(CUSTOMER, $code, 4, [], 'Fixture text'));
    $rid = (int)$created['review']['review_id'];
    $legacy = new AdminConsoleService($db);
    $oldPage = $legacy->reviews(ADMIN, ['rating'=>4]);
    check($oldPage['items'][0]['comment'] === 'Fixture text', 'Review list loads before moderation migration');
    check($oldPage['moderation_available'] === false, 'Legacy schema is read-only');
    check($legacy->reviews(ADMIN, ['rating'=>5])['items'] === [], 'Legacy rating filter');
    rejects(fn()=>$legacy->reviews(CUSTOMER, []), 'PERMISSION_DENIED');
    applyFixture($db, '20261219_review_moderation');
    applyFixture($db, '20261219_review_moderation');
    $console = new AdminConsoleService($db);
    $list = fn()=>$console->reviews(ADMIN, ['rating'=>4])['items'][0];
    check($console->reviews(ADMIN, [])['moderation_available'] === true, 'Moderation schema available after migration');
    $original = $list();
    check($original['comment'] === 'Fixture text', 'Existing review preserved after migration replay');
    $input = ['review_id'=>$rid, 'visibility'=>'HIDDEN', 'reason'=>'Policy test'];
    $set = fn(int $actor, array $in)=>tx($db,fn()=>$console->moderateReview($actor,$in));
    $auditCount = fn()=>(int)value($db, "SELECT count(*) FROM audit_logs WHERE action='REVIEW_VISIBILITY_CHANGED' AND entity_id=?", [$rid]);
    $score = fn()=>value($db, "SELECT row(customer_rating_average,customer_rating_count)::text FROM shipper_profiles WHERE user_id=3");
    $baseline = $score();
    rejects(fn()=>$set(CUSTOMER,$input), 'PERMISSION_DENIED');
    rejects(fn()=>$set(SHIPPER_A,$input), 'PERMISSION_DENIED');
    rejects(fn()=>$set(ADMIN,['reason'=>'  ']+$input), 'VALIDATION_ERROR');
    rejects(fn()=>$set(ADMIN,['visibility'=>'DELETE']+$input), 'VALIDATION_ERROR');
    rejects(fn()=>$set(ADMIN,['rating'=>1]+$input), 'INVALID_FIELDS');
    check($auditCount()===0 && $list()===$original, 'Rejected changes leave review and audit unchanged');
    $db->beginTransaction();
    try {
        $console->moderateReview(ADMIN,$input);
        check($auditCount()===1, 'Audit recorded in same transaction');
    } finally {
        $db->rollBack();
    }
    check($auditCount()===0 && $list()===$original, 'Rollback restores both review and audit');
    $set(ADMIN,$input);
    $hidden = $list();
    check($hidden['comment']===null && $hidden['comment_hidden'] && !isset($hidden['hidden_comment']), 'No hidden text in list');
    $review = $customer->detail(CUSTOMER,$code)['review'];
    check($review['comment']===null && $review['rating']===4 && $score()===$baseline, 'Customer rating and aggregate preserved');
    rejects(fn()=>$set(ADMIN,$input), 'REVIEW_STATE_CONFLICT');
    rejects(fn()=>$set(ADMIN,['visibility'=>'VISIBLE','reason'=>'']+$input), 'VALIDATION_ERROR');
    check($auditCount()===1, 'No audit on duplicate or missing reason');
    $set(ADMIN,['visibility'=>'VISIBLE','reason'=>'Policy cleared']+$input);
    check($list()===$original && $customer->detail(CUSTOMER,$code)['review']['comment']==='Fixture text' && $score()===$baseline, 'Exact restoration');
    $audit = $db->prepare("SELECT actor_id,old_value,new_value FROM audit_logs WHERE action='REVIEW_VISIBILITY_CHANGED' AND entity_type='ORDER_REVIEW' AND entity_id=? ORDER BY audit_id");
    $audit->execute([$rid]);
    $rows = $audit->fetchAll(PDO::FETCH_ASSOC);
    check(count($rows)===2 && !str_contains(json_encode($rows), 'Fixture text'), 'Two audits without review text');
    foreach ([['VISIBLE','HIDDEN','Policy test'],['HIDDEN','VISIBLE','Policy cleared']] as $i=>[$from,$to,$reason]) {
        $before = json_decode($rows[$i]['old_value'],true);
        $after = json_decode($rows[$i]['new_value'],true);
        check((int)$rows[$i]['actor_id']===ADMIN && $before['visibility']===$from && $after['visibility']===$to && $after['reason']===$reason, 'Audit actor, states and reason');
    }
}

// Adapt the two service scenarios from the December 11 evidence. Never modify archived evidence.
function privacyChecks(PDO $db): void
{
    $db->exec("INSERT INTO users(full_name,email,phone,password_hash,nationality_code,date_of_birth,gender,app_language,account_status,email_verified_at,phone_verified_at) VALUES('Other Customer','otherc@example.invalid','0900000006','test','VN','2000-01-01','F','vi','ACTIVE',now(),now()),('Other Admin','othera@example.invalid','0900000007','test','VN','2000-01-01','F','vi','ACTIVE',now(),now()); INSERT INTO customer_profiles(user_id) VALUES(6); INSERT INTO user_roles(user_id,role_id) SELECT 6,role_id FROM roles WHERE role_code='CUSTOMER'; INSERT INTO user_roles(user_id,role_id) SELECT 7,role_id FROM roles WHERE role_code='ADMIN'");
    $a=paid_order($db);
    $b=paid_order($db);
    $db->prepare('UPDATE orders SET customer_id=6 WHERE order_id=?')->execute([$b]);
    $orders=new CustomerOrderService($db);
    check(count($orders->list(CUSTOMER,null,100,null)['items'])===1&&count($orders->list(6,null,100,null)['items'])===1,'two customers list only their own orders');
    $before=value($db,'SELECT row_to_json(o)::text FROM orders o WHERE order_id=?',[$b]);
    rejects(fn()=>$orders->detail(CUSTOMER,$b),'ORDER_NOT_FOUND');
    rejects(fn()=>tx($db,fn()=>$orders->cancel(CUSTOMER,$b,'Foreign')),'ORDER_NOT_FOUND');
    check(value($db,'SELECT row_to_json(o)::text FROM orders o WHERE order_id=?',[$b])===$before,'rejected cross-customer actions leave target unchanged');
    tx($db,fn()=>(new ShipperAvailabilityService($db))->turnOn(SHIPPER_A,NEAR[0],NEAR[1]));
    tx($db,fn()=>(new ShipperAvailabilityService($db))->turnOn(SHIPPER_B,FARTHER[0],FARTHER[1]));
    tx($db,fn()=>(new MatchingService($db))->dispatch($a));
    $offer=(int)value($db,'SELECT offer_id FROM order_match_offers WHERE order_id=? AND shipper_id=3',[$a]);
    rejects(fn()=>tx($db,fn()=>(new OfferAcceptService($db))->accept(SHIPPER_B,$offer)),'OFFER_NOT_FOUND');
    check((int)value($db,'SELECT count(*) FROM order_assignments')===0,'foreign shipper accept creates no assignment');
    putenv('SOMI_STORAGE_SIGNING_KEY='.bin2hex(random_bytes(32)));
    $private=storage_file($db,SHIPPER_A,'KYC');
    $storage=new PrivateStorageService($db);
    check(isset($storage->signed($private,SHIPPER_A,'SHIPPER')['download_query']),'own shipper may sign KYC');
    rejects(fn()=>$storage->signed($private,SHIPPER_B,'SHIPPER'),'FILE_NOT_FOUND');
    rejects(fn()=>$storage->signed($private,6,'CUSTOMER'),'FILE_NOT_FOUND');
    $db->exec("INSERT INTO notifications(user_id,recipient_role,notification_type,title_vi,message_vi,title_en,message_en) VALUES(1,'ADMIN','QA','QA','QA','QA','QA'),(7,'ADMIN','QA','QA','QA','QA','QA')");
    $console=new AdminConsoleService($db);
    check(count($console->notifications(ADMIN,[])['items'])===1&&count($console->notifications(7,[])['items'])===1,'two admins see only own notifications');
    $foreign=(int)value($db,'SELECT notification_id FROM notifications WHERE user_id=7');
    rejects(fn()=>$console->markRead(ADMIN,$foreign),'NOTIFICATION_NOT_FOUND');
    check(value($db,'SELECT read_at FROM notifications WHERE notification_id=?',[$foreign])===null,'foreign admin notification unchanged');
    rejects(fn()=>AccessControl::requirePermission($db,CUSTOMER,'ADMIN','order.read_all'),'PERMISSION_DENIED');
    rejects(fn()=>AccessControl::requirePermission($db,SHIPPER_B,'ADMIN','payout.manage'),'PERMISSION_DENIED');
}

function deliveryChecks(PDO $db): void
{
    foreach (['20261113_manual_escrow','20261113_admin_finance','20261130_sqa_qc_features','20261219_review_moderation'] as $migration) {
        applyFixture($db, $migration);
    }
    tx($db,fn()=>ApprovedShipperPolicyRelease::apply($db));
    $db->exec("INSERT INTO pricing_policies(policy_name,currency_code,return_fee_minor,active,effective_from,calculation_rule)VALUES('FULL E2E','VND',10000,true,now()-interval '1 day','DISTANCE_BAND_X_TIME_X_WEATHER'); INSERT INTO distance_price_bands(pricing_policy_id,min_km,max_km,amount_minor)VALUES(1,0,null,30000); INSERT INTO time_price_bands(pricing_policy_id,starts_at_local,ends_at_local,multiplier)VALUES(1,'00:00','12:00',1),(1,'12:00','00:00',1); INSERT INTO weather_price_bands(pricing_policy_id,provider_condition_code,label,multiplier)VALUES(1,'TEST_CLEAR','Fixture',1)");
    $pricing=new class implements PricingContextProvider {public function resolve(array $pickup,array $delivery,DateTimeImmutable $at):array{return ['distance_km'=>'3.200','duration_minutes'=>10,'weather_condition'=>'TEST_CLEAR','provider'=>'LOCAL_INJECTED_FIXTURE','observed_at'=>$at->format(DATE_ATOM)];}};
    $input=['pickup'=>['address'=>['address_detail'=>'QA pickup','latitude'=>PICKUP[0],'longitude'=>PICKUP[1]],'contact_name'=>'QA Sender','contact_phone'=>'0900000002'],'delivery'=>['address'=>['address_detail'=>'QA destination','latitude'=>'10.7760000','longitude'=>'106.6880000'],'contact_name'=>'QA Receiver','contact_phone'=>'0900000099'],'parcel'=>['category_id'=>1,'weight_kg'=>'1'],'currency_code'=>'VND'];
    $quote=tx($db,fn()=>(new OrderQuoteService($db,$pricing))->create(CUSTOMER,$input));
    $orders=new CustomerOrderService($db);
    $created=tx($db,fn()=>$orders->create(CUSTOMER,$quote['quote_id'],'full-e2e-order'));
    $id=(int)$created['order']['order_id'];
    check($created['order']['status']==='PENDING_PAYMENT'&&(string)$created['order']['total_charge_minor']==='30000','server quote creates one unpaid order');
    $gateway=new class implements PaymentProvider {public function name():string{return 'TEST';}public function assertConfigured():void{}public function checkout(array $p,string $key):array{return ['provider_payment_ref'=>'FULL-'.$p['payment_id'],'checkout_url'=>'https://example.invalid/pay'];}public function reconcile(array $p):array{return ['status'=>'PENDING'];}public function refund(array $r,array $p,string $key):array{throw new LogicException('No external refund');}public function verifyCallback(string $raw,array $headers):array{throw new LogicException('No external callback');}};
    $pay=tx($db,fn()=>(new PaymentService($db,$gateway))->create(CUSTOMER,$id,'CARD','full-e2e-payment'));
    $worker=new Person1Worker($db,$gateway,static fn()=>'QA-MAIL-ID');
    $worker->execute(['kind'=>'PAYMENT_CHECKOUT','payload'=>['payment_id'=>$pay['payment_id']]]);
    tx($db,fn()=>(new PaymentService($db,$gateway))->applyVerified(['kind'=>'PAYMENT','payment_id'=>$pay['payment_id'],'event_id'=>'full-e2e-paid','provider_payment_ref'=>'FULL-'.$pay['payment_id'],'amount_minor'=>'30000','currency_code'=>'VND','status'=>'PAID'],'TEST'));
    check($orders->detail(CUSTOMER,$id)['status']==='SEARCHING_SHIPPER','verified fixture payment starts matching');
    tx($db,fn()=>(new ShipperAvailabilityService($db))->turnOn(SHIPPER_A,NEAR[0],NEAR[1]));
    tx($db,fn()=>(new MatchingService($db))->dispatch($id));
    $offer=(int)value($db,'SELECT offer_id FROM order_match_offers WHERE order_id=? AND shipper_id=?',[$id,SHIPPER_A]);
    tx($db,fn()=>(new OfferAcceptService($db))->accept(SHIPPER_A,$offer));
    $delivery=new DeliveryService($db);
    tx($db,fn()=>$delivery->pickup(SHIPPER_A,$id));
    tx($db,fn()=>$delivery->startDelivery(SHIPPER_A,$id));
    tx($db,fn()=>(new ShipperLocationService($db))->record(SHIPPER_A,'10.7760000','106.6880000',8));
    check($orders->detail(CUSTOMER,$id)['status']==='IN_DELIVERY','same order tracked through pickup/in-delivery/arrival');
    $file=storage_file($db,SHIPPER_A,'EVIDENCE',$id);
    $done=new DeliveryCompletionService($db);
    tx($db,fn()=>$done->addEvidence(SHIPPER_A,$id,'DELIVERY_PHOTO',$file,null,null,null));
    tx($db,fn()=>$done->delivered(SHIPPER_A,$id));
    check($orders->detail(CUSTOMER,$id)['status']==='DELIVERED','same assignment completes via actual delivery service');
    tx($db,fn()=>(new CustomerReviewService($db))->create(CUSTOMER,$created['order']['order_code'],5,['QA'],'Full E2E'));
    check((int)value($db,'SELECT customer_rating_count FROM shipper_profiles WHERE user_id=3')===1,'review updates actual delivering shipper');
    $p3=new Person3Worker($db);
    for ($i=0; $i<40 && $p3->consumeOne(); $i++) { /* drain the fixture queue */ }
    for ($i=0; $i<40 && Person1EventConsumer::consumeOne($db); $i++) { /* drain the fixture queue */ }
    check((int)value($db,"SELECT count(*) FROM notifications WHERE order_id=? AND notification_type='OrderDelivered'",[$id])>=1,'delivery event produces notification on same order');
    check((int)value($db,"SELECT count(*) FROM email_messages WHERE order_id=? AND template_code='OrderDelivered'",[$id])===1,'delivery email queued on same order');
    AccessControl::requirePermission($db,ADMIN,'ADMIN','audit.read');
    check((int)value($db,"SELECT count(*) FROM audit_logs WHERE actor_id=3 AND action='SHIPPER_AVAILABILITY_ON'")===1,'admin may read audit of actual actor');
    $review = (new AdminConsoleService($db))->reviews(ADMIN, ['rating'=>5])['items'][0];
    check((int)$review['order_id']===$id && $review['comment']==='Full E2E', 'Admin sees review of the same order');
    check((int)value($db,"SELECT count(*) FROM payments WHERE order_id=? AND status='PAID'",[$id])===1,'Exactly one settled payment for the same order');
}

function migrationChecks(PDO $db): void
{
    $order = paid_order($db);
    $db->prepare("INSERT INTO order_reviews(order_id,customer_id,shipper_id,rating,comment) VALUES(?,2,3,4,'Before')")->execute([$order]);
    foreach ([1,2] as $attempt) {
        applyFixture($db, '20261219_review_moderation');
        check((int)value($db,"SELECT count(*) FROM order_reviews WHERE order_id=? AND rating=4 AND comment='Before' AND hidden_comment IS NULL",[$order])===1,'Existing data preserved');
        check((int)value($db,"SELECT count(*) FROM role_permissions JOIN permissions USING(permission_id) JOIN roles USING(role_id) WHERE permission_code='review.moderate' AND role_code='ADMIN'")===1,'One admin moderation grant');
    }
}

$case = $argv[1] ?? '';
match ($case) {
    '063' => moderationChecks($db),
    '080' => privacyChecks($db),
    '079' => deliveryChecks($db),
    '078' => migrationChecks($db),
    default => throw new InvalidArgumentException('Unknown local scenario'),
};
echo json_encode(['case'=>'TC-FULL-'.$case,'local_checks'=>$checks,'assertions'=>$qaDetails,'scope'=>'Isolated service checks only. No staging acceptance.'], JSON_THROW_ON_ERROR), PHP_EOL;
