<?php
declare(strict_types=1);
require_once __DIR__.'/shipper_fixtures.php';
require_once __DIR__.'/../app/Services/CustomerReviewService.php';
require_once __DIR__.'/../app/Services/ShipperAvailabilityService.php';
require_once __DIR__.'/../app/Services/MatchingService.php';
$result=['case_id'=>'TC-R-044','status'=>'RUNNING','scope'=>'real rating service and actual candidate SQL; matching source unchanged, TEMP tables'];
try{
 $db=shipper_test_db();$sql=file_get_contents(__DIR__.'/../database/migrations/20261130_sqa_qc_features.sql');$sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m','',$sql);$db->exec(str_replace('CREATE TABLE ','CREATE TEMP TABLE ',$sql));
 tx($db,fn()=>(new ShipperAvailabilityService($db))->turnOn(SHIPPER_A,NEAR[0],NEAR[1]));tx($db,fn()=>(new ShipperAvailabilityService($db))->turnOn(SHIPPER_B,FARTHER[0],FARTHER[1]));
 $old=paid_order($db);$db->prepare("UPDATE orders SET status='DELIVERED',completed_at=now()-interval '30 days',created_at=now()-interval '31 days' WHERE order_id=?")->execute([$old]);$db->prepare("INSERT INTO order_assignments(order_id,shipper_id,assignment_status) VALUES(?,3,'COMPLETED')")->execute([$old]);
 $matchingOrder=paid_order($db);$order=$db->query('SELECT * FROM orders WHERE order_id='.$matchingOrder)->fetch();$matching=new MatchingService($db);$method=new ReflectionMethod(MatchingService::class,'candidates');$before=$method->invoke($matching,$order);check(count($before)===2,'Two eligible candidates before review');$reliability=$db->query('SELECT user_id,reliability_score FROM shipper_profiles ORDER BY user_id')->fetchAll();
 $code=value($db,'SELECT order_code FROM orders WHERE order_id=?',[$old]);$review=tx($db,fn()=>(new CustomerReviewService($db))->create(CUSTOMER,$code,5,[],null));check($review['review']['rating']===5,'Old completed order has no added rating deadline');
 check($method->invoke($matching,$order)===$before,'Actual matching candidates and scores unchanged by customer rating');check($db->query('SELECT user_id,reliability_score FROM shipper_profiles ORDER BY user_id')->fetchAll()===$reliability,'Reliability scores unchanged');$result['status']='PASS';
}catch(Throwable $e){$result['status']='FAIL';$result['error']=$e->getMessage();}
echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;exit($result['status']==='PASS'?0:1);
