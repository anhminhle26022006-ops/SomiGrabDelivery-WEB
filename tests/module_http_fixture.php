<?php
declare(strict_types=1);
// Test-only router/fixture. Never installed as the application's front controller.
if(getenv('SOMI_HTTP_TEST')!=='1'||!in_array(PHP_SAPI,['cli','cli-server'],true)){http_response_code(404);exit;}
if(PHP_SAPI==='cli-server'&&parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/health'){header('Content-Type: application/json');echo '{"fixture":true}';return;}
require_once __DIR__.'/../app/Config/database.php';
$schema=getenv('SOMI_HTTP_TEST_SCHEMA')?:'';
$valid=static fn(string $name):bool=>(bool)preg_match('/^somi_http_test_[a-f0-9]{12}$/D',$name);
$db=somi_db();
$mode=PHP_SAPI==='cli'?($argv[1]??''):'';
if($mode==='init'){
 $schema='somi_http_test_'.bin2hex(random_bytes(6));
 $db->beginTransaction();
 try{
 $db->exec('CREATE SCHEMA "'.$schema.'"');$db->exec('SET LOCAL search_path TO "'.$schema.'", pg_catalog');
 $db->exec("CREATE TABLE users(user_id bigint PRIMARY KEY,full_name text,email text,phone text,nationality_code text DEFAULT 'VN',app_language text DEFAULT 'vi',email_verified_at timestamptz DEFAULT now(),phone_verified_at timestamptz DEFAULT now(),account_status text DEFAULT 'ACTIVE',password_changed_at timestamptz);
 CREATE TABLE customer_profiles(user_id bigint PRIMARY KEY);
 CREATE TABLE shipper_profiles(user_id bigint PRIMARY KEY,verification_status text DEFAULT 'APPROVED',customer_rating_average numeric(3,2) DEFAULT 0,customer_rating_count int DEFAULT 0);
 CREATE TABLE user_identity_documents(user_id bigint PRIMARY KEY,review_status text,rejection_reason text);
 CREATE TABLE account_status_history(user_id bigint,new_status text,created_at timestamptz);
 CREATE TABLE roles(role_id bigint PRIMARY KEY,role_code text UNIQUE);
 CREATE TABLE permissions(permission_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,permission_code text UNIQUE,description text);
 CREATE TABLE role_permissions(role_id bigint,permission_id bigint,UNIQUE(role_id,permission_id));
 CREATE TABLE user_roles(user_id bigint,role_id bigint);
 CREATE TABLE orders(order_id bigint PRIMARY KEY,customer_id bigint,order_code text,status text,currency_code text DEFAULT 'VND',total_charge_minor bigint DEFAULT 50000,created_at timestamptz DEFAULT now());
 CREATE TABLE payments(payment_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,order_id bigint NOT NULL UNIQUE REFERENCES orders(order_id),amount_minor bigint NOT NULL,currency_code text,method text,provider text,status text DEFAULT 'PENDING',created_at timestamptz DEFAULT now());
 CREATE TABLE order_assignments(assignment_id bigint PRIMARY KEY,order_id bigint,shipper_id bigint,assignment_status text);
 CREATE TABLE order_reviews(review_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,order_id bigint UNIQUE,customer_id bigint,shipper_id bigint,rating smallint CHECK(rating BETWEEN 1 AND 5),comment text,created_at timestamptz DEFAULT now());
 CREATE TABLE qa_provider_calls(call_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,input_bytes int);
 CREATE TABLE qa_settings(mode text); INSERT INTO qa_settings VALUES('normal');
 CREATE TABLE audit_logs(actor_id bigint,actor_kind text,action text,entity_type text,entity_id bigint,old_value jsonb,new_value jsonb);
 INSERT INTO users(user_id,full_name,email,phone) VALUES(1,'Admin Fixture','admin@example.invalid','0900000001'),(2,'A Fixture','a@example.invalid','0900000002'),(3,'B Fixture','b@example.invalid','0900000003'),(4,'S Fixture','s@example.invalid','0900000004'),(5,'No Permission','noperm@example.invalid','0900000005');
 INSERT INTO customer_profiles VALUES(2),(3),(5); INSERT INTO shipper_profiles(user_id) VALUES(4);
 INSERT INTO roles VALUES(1,'ADMIN'),(2,'CUSTOMER'),(3,'SHIPPER'),(4,'CUSTOMER_NO_PERM');
 INSERT INTO permissions(permission_code) VALUES('order.create'),('order.read_own'),('review.create_own'),('support.read_own');
 INSERT INTO role_permissions SELECT 2,permission_id FROM permissions;
 INSERT INTO user_roles VALUES(1,1),(2,2),(3,2),(4,3),(5,2);
 INSERT INTO orders(order_id,customer_id,order_code,status) VALUES(1,2,'HTTP-DONE','DELIVERED'),(2,2,'HTTP-PENDING','PENDING_PAYMENT'),(3,3,'HTTP-OTHER','DELIVERED'),(4,2,'HTTP-MISSING','DELIVERED'),(5,2,'HTTP-BLANK','DELIVERED');
 INSERT INTO orders(order_id,customer_id,order_code,status) SELECT 100+row_number() OVER(),2,'HTTP-STATE-'||state,state FROM unnest(ARRAY['PENDING_PAYMENT','SEARCHING_SHIPPER','NO_SHIPPER_FOUND','SHIPPER_ASSIGNED','PICKED_UP','IN_DELIVERY','RETURNING','RETURNED','CANCELLED']) AS state;
 INSERT INTO order_assignments VALUES(1,1,4,'COMPLETED'),(3,3,4,'COMPLETED'),(5,5,4,'COMPLETED');");
 $sql=file_get_contents(__DIR__.'/../database/migrations/20261130_sqa_qc_features.sql');
 $sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m','',$sql);$db->exec($sql);
 $db->exec("ALTER TABLE order_reviews ADD COLUMN updated_at timestamptz DEFAULT now();
   INSERT INTO permissions(permission_code) VALUES('account.read'),('order.read_all') ON CONFLICT DO NOTHING;
   INSERT INTO role_permissions SELECT 1,permission_id FROM permissions WHERE permission_code IN ('account.read','order.read_all') ON CONFLICT DO NOTHING;");
 $sql=file_get_contents(__DIR__.'/../database/migrations/20261219_review_moderation.sql');
 $sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m','',$sql);$db->exec($sql);
 $db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 $directory=__DIR__.'/.runtime/'.$schema;mkdir($directory,0777,true);ini_set('session.save_path',$directory);$sessions=[];
 foreach(['admin'=>[1,'admin'],'a'=>[2,'customer'],'b'=>[3,'customer'],'shipper'=>[4,'shipper']]as $alias=>[$id,$role]){session_id(bin2hex(random_bytes(24)));session_start();$_SESSION=['somi_user_id'=>$id,'somi_role'=>$role,'somi_authenticated_at'=>microtime(true),'somi_last_activity'=>time()];$sessions[$alias]=session_id();session_write_close();}
 echo json_encode(['schema'=>$schema,'session_directory'=>$directory,'sessions'=>$sessions]);exit;
}
if(!$valid($schema))throw new RuntimeException('Isolated test schema required.');
$db->exec('SET search_path TO "'.$schema.'", pg_catalog');
if(PHP_SAPI==='cli'){
 if($mode==='seed-locked-login'){
  $db->exec("ALTER TABLE users ADD COLUMN password_hash text;
   CREATE TABLE auth_rate_limits(bucket_hash text PRIMARY KEY, attempts integer, window_started_at timestamptz DEFAULT now());
   INSERT INTO user_roles VALUES(91,2)");
  $password=bin2hex(random_bytes(16));
  $db->prepare("INSERT INTO users(user_id,email,password_hash,account_status) VALUES(91,'locked@example.invalid',?,'SUSPENDED')")
     ->execute([password_hash($password,PASSWORD_DEFAULT)]);
  $hash=$db->query("SELECT password_hash FROM users JOIN user_roles USING(user_id) JOIN roles USING(role_id)
    WHERE email='locked@example.invalid' AND role_code='CUSTOMER' AND account_status='SUSPENDED'")->fetchColumn();
  if(!$hash || !password_verify($password,$hash))throw new RuntimeException('Invalid locked login fixture');
  echo $password;
  exit;
 }
 if(str_starts_with($mode,'qa-'))require __DIR__.'/qa_case_fixture.php';
 if($mode==='cleanup'){$db->exec('SET search_path TO pg_catalog');$db->exec('DROP SCHEMA "'.$schema.'" CASCADE');echo "CLEANED\n";exit;}
 if($mode==='seed-voucher-list'){$db->exec("INSERT INTO vouchers(code,title,currency_code,discount_type,discount_value,starts_at,ends_at,active,created_at) SELECT 'BULK_'||n,'Fixture bulk','VND','FIXED',1000,now()-interval '1 day',now()+interval '1 day',true,now()+n*interval '1 second' FROM generate_series(1,205) n; INSERT INTO voucher_redemptions(voucher_id,customer_id,order_id,discount_minor) SELECT voucher_id,2,2,1000 FROM vouchers WHERE code='BULK_205'");echo "SEEDED";exit;}
 if($mode==='deny-order-read'){$db->exec("DELETE FROM role_permissions WHERE role_id=2 AND permission_id=(SELECT permission_id FROM permissions WHERE permission_code='order.read_own')");echo "DENIED";exit;}
 if($mode==='restore-order-read'){$db->exec("INSERT INTO role_permissions SELECT 2,permission_id FROM permissions WHERE permission_code='order.read_own' ON CONFLICT DO NOTHING");echo "RESTORED";exit;}
 if($mode==='stats'){echo json_encode(['vouchers'=>$db->query('SELECT code,active FROM vouchers ORDER BY voucher_id')->fetchAll(),'audits'=>$db->query('SELECT action FROM audit_logs')->fetchAll(),'reviews'=>$db->query('SELECT order_id,rating FROM order_reviews')->fetchAll(),'score'=>$db->query('SELECT customer_rating_average,customer_rating_count FROM shipper_profiles WHERE user_id=4')->fetch()]);exit;}
 throw new RuntimeException('Unsupported test command.');
}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if($path==='/__qa/assistant')require __DIR__.'/qa_case_fixture.php';
$allowed=['/public/api/admin/console.php','/public/api/admin/actions.php','/public/api/auth/login.php','/public/api/customer/orders.php','/public/api/admin/vouchers.php','/public/api/customer/vouchers.php','/public/api/customer/reviews.php','/public/api/customer/assistant.php'];
if($path==='/health'){header('Content-Type: application/json');echo '{"fixture":true}';return;}
if(!in_array($path,$allowed,true)){http_response_code(404);return;}
if (PHP_SAPI === 'cli-server' && getenv('SOMI_COVERAGE_DIR')) {
    require_once __DIR__ . '/coverage/bootstrap.php';
}
require __DIR__.'/..'.$path;
