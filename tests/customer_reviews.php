<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../app/Config/database.php';
require_once __DIR__.'/../app/Services/CustomerReviewService.php';
$db=somi_db();$checks=0;$details=[];
function verify(bool $ok,string $label):void {global $checks,$details;if(!$ok)throw new RuntimeException($label);$checks++;$details[]=['name'=>$label,'pass'=>true];}
function reject(callable $fn,string $code):void {try{$fn();}catch(DeliveryApiError $e){verify($e->errorCode===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
try {
$db->beginTransaction();$db->exec('SET LOCAL search_path TO pg_temp, pg_catalog');
$db->exec("CREATE TEMP TABLE users(user_id bigint PRIMARY KEY,full_name text);
CREATE TEMP TABLE shipper_profiles(user_id bigint PRIMARY KEY,customer_rating_average numeric(3,2),customer_rating_count integer);
CREATE TEMP TABLE orders(order_id bigint PRIMARY KEY,customer_id bigint,order_code text,status text);
CREATE TEMP TABLE order_assignments(assignment_id bigint PRIMARY KEY,order_id bigint,shipper_id bigint,assignment_status text);
CREATE TEMP TABLE order_reviews(review_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,order_id bigint UNIQUE,customer_id bigint,shipper_id bigint,rating smallint CHECK(rating BETWEEN 1 AND 5),tags jsonb,comment text,created_at timestamptz DEFAULT now());
INSERT INTO users VALUES(3,'Test Shipper'); INSERT INTO shipper_profiles VALUES(3,0,0);
INSERT INTO orders VALUES(1,1,'DONE','DELIVERED'),(2,2,'OTHER','DELIVERED'),(3,1,'MISSING','DELIVERED');
INSERT INTO order_assignments VALUES(1,1,3,'COMPLETED'),(2,2,3,'COMPLETED');");
$service=new CustomerReviewService($db);
verify($service->detail(1,'DONE')['eligible'],'eligible completed order');
verify($service->detail(1,'DONE')['shipper']['rating_average']===null,'unrated is null');
reject(fn()=>$service->create(2,'DONE',5,[],null),'ORDER_NOT_FOUND');
reject(fn()=>$service->detail(2,'DONE'),'ORDER_NOT_FOUND');
reject(fn()=>$service->create(1,'MISSING',5,[],null),'SHIPPER_NOT_COMPLETED');
foreach(['PENDING_PAYMENT','SEARCHING_SHIPPER','NO_SHIPPER_FOUND','SHIPPER_ASSIGNED','PICKED_UP','IN_DELIVERY','RETURNING','RETURNED','CANCELLED'] as $state){
$db->prepare('UPDATE orders SET status=? WHERE order_id=1')->execute([$state]);
verify(!$service->detail(1,'DONE')['eligible'],'ineligible '.$state);
reject(fn()=>$service->create(1,'DONE',5,[],null),'REVIEW_NOT_ALLOWED');
}
$db->exec("UPDATE orders SET status='DELIVERED' WHERE order_id=1");
foreach([0,6,-1] as $rating)reject(fn()=>$service->create(1,'DONE',$rating,[],null),'INVALID_RATING');
foreach([array_fill(0,9,'tag'),[''],[str_repeat('a',51)],[42]] as $tags)reject(fn()=>$service->create(1,'DONE',5,$tags,null),'INVALID_TAGS');
reject(fn()=>$service->create(1,'DONE',5,[],str_repeat('a',501)),'INVALID_COMMENT');
$first=$service->create(1,'DONE',5,[' tag ','tag'],str_repeat('a',500));
verify($first['review']['tags']===['tag'],'tags trimmed and deduplicated');
verify(!$service->detail(1,'DONE')['eligible'],'saved order ineligible');
reject(fn()=>$service->create(1,'DONE',1,[],null),'REVIEW_ALREADY_EXISTS');
$service->create(2,'OTHER',3,[],null);
$score=$db->query('SELECT customer_rating_average,customer_rating_count FROM shipper_profiles WHERE user_id=3')->fetch();
verify((float)$score['customer_rating_average']===4.0&&(int)$score['customer_rating_count']===2,'aggregate matches two orders');
$db->exec('SAVEPOINT rollback_review');
$db->exec("INSERT INTO orders VALUES(4,1,'ROLLBACK','DELIVERED'); INSERT INTO order_assignments VALUES(4,4,3,'COMPLETED')");
$service->create(1,'ROLLBACK',1,[],null);$db->exec('ROLLBACK TO SAVEPOINT rollback_review');
verify((int)$db->query('SELECT count(*) FROM order_reviews')->fetchColumn()===2,'rollback removes review');
verify((int)$db->query('SELECT customer_rating_count FROM shipper_profiles WHERE user_id=3')->fetchColumn()===2,'rollback restores aggregate');
echo json_encode(['checks'=>$checks,'details'=>$details,'result'=>'PASS','business_writes'=>'TEMP tables only, rollback','provider_requests'=>0],JSON_PRETTY_PRINT).PHP_EOL;
} finally {if($db->inTransaction())$db->rollBack();}
