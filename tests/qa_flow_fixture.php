<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Config/database.php';
require_once __DIR__.'/../app/Services/CustomerOrderService.php';
require_once __DIR__.'/../app/Services/PaymentService.php';
final class QaFlowPricing implements PricingContextProvider{
 public function resolve(array $pickup,array $delivery,DateTimeImmutable $at):array{return ['distance_km'=>'3.000','duration_minutes'=>10,'weather_condition'=>'TEST_CLEAR','provider'=>'fixture-only','observed_at'=>$at->format(DATE_ATOM)];}
}
function qa_flow_db(?string $schema=null):PDO {
 if(getenv('SOMI_ALLOW_TEST_SCHEMA')!=='1'||PHP_SAPI!=='cli')throw new RuntimeException('Explicit isolated test opt-in required.');
 $db=somi_db();
 if($schema!==null){if(!preg_match('/^somi_qa_flow_[a-f0-9]{12}$/D',$schema))throw new RuntimeException('Invalid schema.');$db->exec('CREATE SCHEMA "'.$schema.'"');$db->exec('SET search_path TO "'.$schema.'", pg_catalog');}
 else $db->exec('SET search_path TO pg_temp, pg_catalog');

$sql=file_get_contents(__DIR__.'/../database/SOMI_database.sql');$sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^CREATE SCHEMA[^;]+;\s*|^SET search_path[^;]+;\s*/m','',$sql);$sql=preg_replace('/CREATE FUNCTION erase_identity_document_on_account_close\(\).*?(?=CREATE TABLE shipper_score_policies)/s','',$sql);$db->exec(str_replace('CREATE TABLE ',$schema===null?'CREATE TEMP TABLE ':'CREATE TABLE ',$sql));
foreach(['20261105_customer_orders','20261106_person1_backend','20261130_sqa_qc_features']as $name){$sql=file_get_contents(__DIR__.'/../database/migrations/'.$name.'.sql');$sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m','',$sql);$db->exec(str_replace('CREATE TABLE ',$schema===null?'CREATE TEMP TABLE ':'CREATE TABLE ',$sql));}
$db->exec("ALTER TABLE deliveries ADD COLUMN arrived_at timestamptz;
 INSERT INTO users(full_name,email,phone,password_hash,nationality_code,date_of_birth,gender,app_language,account_status) VALUES('Flow A','flow-a@example.invalid','0900000001','fixture','VN','2000-01-01','M','vi','ACTIVE'),('Flow S','flow-s@example.invalid','0900000002','fixture','VN','2000-01-01','M','vi','ACTIVE'),('Flow B','flow-b@example.invalid','0900000003','fixture','VN','2000-01-01','M','vi','ACTIVE');
 INSERT INTO customer_profiles(user_id) VALUES(1),(3);INSERT INTO shipper_profiles(user_id,vehicle_type,vehicle_registration,verification_status)VALUES(2,'TEST','FLOW-TEST','APPROVED');
 INSERT INTO parcel_categories(category_code,name_vi,name_en,restriction_type)VALUES('FLOW','Fixture','Fixture','ALLOWED');
 INSERT INTO pricing_policies(policy_name,currency_code,return_fee_minor,active,effective_from,calculation_rule)VALUES('FLOW','VND',1000,true,now()-interval '1day','DISTANCE_BAND_X_TIME_X_WEATHER');
 INSERT INTO distance_price_bands(pricing_policy_id,min_km,max_km,amount_minor)VALUES(1,0,null,50000);
 INSERT INTO time_price_bands(pricing_policy_id,starts_at_local,ends_at_local,multiplier)VALUES(1,'00:00','12:00',1),(1,'12:00','00:00',1);
 INSERT INTO weather_price_bands(pricing_policy_id,provider_condition_code,label,multiplier)VALUES(1,'TEST_CLEAR','Fixture',1);
 INSERT INTO vouchers(code,title,currency_code,discount_type,discount_value,min_order_minor,per_customer_limit,starts_at,ends_at,active)VALUES('FLOW_FIXED','Fixture','VND','FIXED',10000,0,1,now()-interval '1day',now()+interval '1day',true),('FLOW_FREE','Fixture','VND','PERCENT',10000,0,1,now()-interval '1day',now()+interval '1day',true)");
return $db;
}
function qa_flow_input(string $voucher='FLOW_FIXED'):array {
 $point=['address'=>['address_detail'=>'Test','latitude'=>'10.7769','longitude'=>'106.7009'],'contact_name'=>'Test','contact_phone'=>'0900000001'];
 return ['pickup'=>$point,'delivery'=>$point,'parcel'=>['category_id'=>1,'weight_kg'=>'1'],'currency_code'=>'VND','voucher_code'=>$voucher];
}
