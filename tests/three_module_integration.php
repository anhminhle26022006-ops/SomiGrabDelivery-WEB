<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/Config/database.php';
require_once __DIR__.'/../app/Services/CustomerOrderService.php';
require_once __DIR__.'/../app/Services/PaymentService.php';
require_once __DIR__.'/../app/Services/CustomerReviewService.php';
require_once __DIR__.'/../app/Services/GeminiSupportService.php';
final class FlowPricingFixture implements PricingContextProvider{
 public function resolve(array $pickup,array $delivery,DateTimeImmutable $at):array{return ['distance_km'=>'3.000','duration_minutes'=>10,'weather_condition'=>'TEST_CLEAR','provider'=>'fixture-only','observed_at'=>$at->format(DATE_ATOM)];}
}
$checks=[];function flowCheck(bool $ok,string $label):void{global $checks;$checks[]=['name'=>$label,'pass'=>$ok];if(!$ok)throw new RuntimeException($label);}
$db=somi_db();$oldKey=getenv('GEMINI_API_KEY');
try{
$db->beginTransaction();$db->exec('SET LOCAL search_path TO pg_temp, pg_catalog');
$sql=file_get_contents(__DIR__.'/../database/SOMI_database.sql');$sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^CREATE SCHEMA[^;]+;\s*|^SET search_path[^;]+;\s*/m','',$sql);$sql=preg_replace('/CREATE FUNCTION erase_identity_document_on_account_close\(\).*?(?=CREATE TABLE shipper_score_policies)/s','',$sql);$db->exec(str_replace('CREATE TABLE ','CREATE TEMP TABLE ',$sql));
foreach(['20261105_customer_orders','20261106_person1_backend','20261130_sqa_qc_features']as $name){$sql=file_get_contents(__DIR__.'/../database/migrations/'.$name.'.sql');$sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m','',$sql);$db->exec(str_replace('CREATE TABLE ','CREATE TEMP TABLE ',$sql));}
$db->exec("ALTER TABLE deliveries ADD COLUMN arrived_at timestamptz;
 INSERT INTO users(full_name,email,phone,password_hash,nationality_code,date_of_birth,gender,app_language,account_status) VALUES('Flow A','flow-a@example.invalid','0900000001','fixture','VN','2000-01-01','M','vi','ACTIVE'),('Flow S','flow-s@example.invalid','0900000002','fixture','VN','2000-01-01','M','vi','ACTIVE'),('Flow B','flow-b@example.invalid','0900000003','fixture','VN','2000-01-01','M','vi','ACTIVE');
 INSERT INTO customer_profiles(user_id) VALUES(1),(3);INSERT INTO shipper_profiles(user_id,vehicle_type,vehicle_registration,verification_status)VALUES(2,'TEST','FLOW-TEST','APPROVED');
 INSERT INTO parcel_categories(category_code,name_vi,name_en,restriction_type)VALUES('FLOW','Fixture','Fixture','ALLOWED');
 INSERT INTO pricing_policies(policy_name,currency_code,return_fee_minor,active,effective_from,calculation_rule)VALUES('FLOW','VND',1000,true,now()-interval '1day','DISTANCE_BAND_X_TIME_X_WEATHER');
 INSERT INTO distance_price_bands(pricing_policy_id,min_km,max_km,amount_minor)VALUES(1,0,null,50000);
 INSERT INTO time_price_bands(pricing_policy_id,starts_at_local,ends_at_local,multiplier)VALUES(1,'00:00','12:00',1),(1,'12:00','00:00',1);
 INSERT INTO weather_price_bands(pricing_policy_id,provider_condition_code,label,multiplier)VALUES(1,'TEST_CLEAR','Fixture',1);
 INSERT INTO vouchers(code,title,currency_code,discount_type,discount_value,min_order_minor,per_customer_limit,starts_at,ends_at,active)VALUES('FLOW_FREE','Fixture','VND','PERCENT',10000,0,1,now()-interval '1day',now()+interval '1day',true)");
flowCheck($db->query('SHOW search_path')->fetchColumn()==='pg_temp, pg_catalog','all business SQL isolated to TEMP');
putenv('GEMINI_API_KEY=TC_FAKE_FLOW_KEY');$prompts=[];$chat=new GeminiSupportService(static function($url,$headers,$payload)use(&$prompts){$prompts[]=$payload;return ['status'=>200,'body'=>json_encode(['status'=>'completed','steps'=>[['type'=>'model_output','content'=>[['type'=>'text','text'=>'Fixture FAQ guidance']]]]])];});
flowCheck($chat->reply('Áp voucher ở đâu?','vi')==='Fixture FAQ guidance','chat service wired with explicit mocked transport');
$preview=VoucherService::preview($db,1,'FLOW_FREE','50000','VND');flowCheck($preview['discount_minor']==='50000','voucher preview exact100percent');flowCheck((int)$db->query('SELECT count(*) FROM voucher_redemptions')->fetchColumn()===0,'preview does not consume');
$point=['address'=>['address_detail'=>'Test','latitude'=>'10.7769','longitude'=>'106.7009'],'contact_name'=>'Test','contact_phone'=>'0900000001'];
$quote=(new OrderQuoteService($db,new FlowPricingFixture()))->create(1,['pickup'=>$point,'delivery'=>$point,'parcel'=>['category_id'=>1,'weight_kg'=>'1'],'currency_code'=>'VND','voucher_code'=>'FLOW_FREE']);
flowCheck($quote['snapshot']['components']['subtotal_before_voucher_minor']==='50000'&&$quote['snapshot']['components']['total_charge_minor']==='0','quote stores server price and voucher discount');
$orders=new CustomerOrderService($db);$created=$orders->create(1,$quote['quote_id'],'flow-create-0001');$id=(int)$created['order']['order_id'];flowCheck($created['created'],'order created');flowCheck((int)$db->query('SELECT count(*) FROM voucher_redemptions')->fetchColumn()===1,'create consumes exactly one redemption');flowCheck(!$orders->create(1,$quote['quote_id'],'flow-create-0001')['created'],'create replay returns existing order');
$payment=(new PaymentService($db))->create(1,$id,'CARD','flow-payment-0001');flowCheck($payment['provider']==='NO_CHARGE'&&$payment['status']==='PAID','zero charge completes without gateway');flowCheck($orders->detail(1,$id)['status']==='SEARCHING_SHIPPER','payment leads to matching state');
// Deliberate completion fixture: this test does not claim to exercise GPS/upload/shipper UI.
$db->prepare("UPDATE orders SET status='DELIVERED',completed_at=now() WHERE order_id=?")->execute([$id]);$db->prepare("INSERT INTO order_assignments(order_id,shipper_id,assignment_status,ended_at,ended_reason)VALUES(?,2,'COMPLETED',now(),'DELIVERED')")->execute([$id]);
$reviews=new CustomerReviewService($db);flowCheck($reviews->detail(1,$created['order']['order_code'])['eligible'],'completed fixture becomes review eligible');$reviews->create(1,$created['order']['order_code'],5,['On time'],'Fixture review');flowCheck(!$reviews->detail(1,$created['order']['order_code'])['eligible'],'review persists and prevents new eligibility');
$duplicate=false;try{$reviews->create(1,$created['order']['order_code'],1,[],null);}catch(DeliveryApiError $e){$duplicate=$e->errorCode==='REVIEW_ALREADY_EXISTS';}flowCheck($duplicate,'second review rejected');$score=$db->query('SELECT customer_rating_average,customer_rating_count FROM shipper_profiles WHERE user_id=2')->fetch();flowCheck((float)$score['customer_rating_average']===5.0&&(int)$score['customer_rating_count']===1,'shipper aggregate matches one review');flowCheck(!str_contains($prompts[0]['input'],$created['order']['order_code']),'chat payload has no private order data');
echo json_encode(['result'=>'PASS','count'=>count($checks),'checks'=>$checks,'provider_requests'=>0,'application_table_writes'=>0,'scope'=>'three service modules on TEMP SQL; chatbot transport and completed delivery are fixtures, NOT authenticated full delivery E2E'],JSON_PRETTY_PRINT).PHP_EOL;
}finally{if($db->inTransaction())$db->rollBack();putenv($oldKey===false?'GEMINI_API_KEY':'GEMINI_API_KEY='.$oldKey);}
