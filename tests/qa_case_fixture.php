<?php
declare(strict_types=1);
// Included only after the isolated schema and CLI/test-server guards in module_http_fixture.
if(getenv('SOMI_HTTP_TEST')!=='1'||!isset($db,$schema)||!preg_match('/^somi_http_test_[a-f0-9]{12}$/D',$schema)){http_response_code(404);exit;}
if(PHP_SAPI==='cli'){
 if($mode==='qa-reset'){
  $db->beginTransaction();
  try{
   $db->exec("DELETE FROM voucher_redemptions; DELETE FROM vouchers; DELETE FROM order_reviews; DELETE FROM audit_logs; DELETE FROM order_assignments; DELETE FROM orders; DELETE FROM qa_provider_calls; UPDATE qa_settings SET mode='normal'; UPDATE users SET app_language='vi'; UPDATE shipper_profiles SET customer_rating_average=0,customer_rating_count=0;
   INSERT INTO users(user_id,full_name,email,phone) VALUES(6,'Other Shipper','other-shipper@example.invalid','0900000006') ON CONFLICT DO NOTHING;
   INSERT INTO shipper_profiles(user_id) VALUES(6) ON CONFLICT DO NOTHING;
   INSERT INTO orders(order_id,customer_id,order_code,status) VALUES(1,2,'QA-DONE','DELIVERED'),(2,3,'QA-OTHER','DELIVERED'),(3,2,'QA-PENDING','IN_DELIVERY'),(4,2,'QA-MISSING','DELIVERED');
   INSERT INTO order_assignments VALUES(1,1,4,'COMPLETED'),(2,2,4,'COMPLETED');
   INSERT INTO role_permissions SELECT r.role_id,p.permission_id FROM roles r CROSS JOIN permissions p WHERE (r.role_id=2 AND p.permission_code IN ('order.create','order.read_own','review.create_own','support.read_own')) OR (r.role_id=1 AND p.permission_code='promotion.manage') ON CONFLICT DO NOTHING;");
   $db->commit();echo '{"reset":true}';
  }catch(Throwable $e){$db->rollBack();throw $e;}exit;
 }
 if($mode==='qa-config'){
  $v=json_decode($argv[2]??'{}',true,32,JSON_THROW_ON_ERROR);
  $db->beginTransaction();try{
   if(!empty($v['old_order']))$db->exec("UPDATE orders SET created_at=now()-interval '30 days' WHERE order_id=1");
   if(isset($v['state'])){$db->prepare('UPDATE orders SET status=? WHERE order_id=1')->execute([$v['state']]);}
   if(!empty($v['missing_assignment']))$db->exec('DELETE FROM order_assignments WHERE order_id=1');
   if(!empty($v['latest_assignment']))$db->exec("UPDATE order_assignments SET assignment_status='CANCELLED',shipper_id=6 WHERE order_id=1; INSERT INTO order_assignments VALUES(10,1,4,'COMPLETED')");
   if(isset($v['model_mode']))$db->prepare('UPDATE qa_settings SET mode=?')->execute([$v['model_mode']]);
   if(isset($v['language']))$db->prepare('UPDATE users SET app_language=? WHERE user_id=2')->execute([$v['language']]);
   if(isset($v['deny_permission']))$db->prepare('DELETE FROM role_permissions WHERE role_id=? AND permission_id=(SELECT permission_id FROM permissions WHERE permission_code=?)')->execute([$v['role_id']??2,$v['deny_permission']]);
   if(isset($v['redeem_for'])){$customer=$v['redeem_for']==='other'?3:2;$order=$customer===3?2:3;$db->prepare('INSERT INTO voucher_redemptions(voucher_id,customer_id,order_id,discount_minor) SELECT voucher_id,?,?,10000 FROM vouchers ORDER BY voucher_id LIMIT 1')->execute([$customer,$order]);}
   if(!empty($v['list_201']))$db->exec("INSERT INTO vouchers(code,title,currency_code,discount_type,discount_value,starts_at,ends_at,active,created_at) SELECT CASE WHEN n=201 THEN 'V_FIXED' ELSE 'BULK_'||n END,'List fixture','VND','FIXED',10000,now()-interval '1 day',now()+interval '1 day',true,now()+n*interval '1 second' FROM generate_series(1,201)n; INSERT INTO voucher_redemptions(voucher_id,customer_id,order_id,discount_minor) SELECT voucher_id,2,1,10000 FROM vouchers WHERE code='V_FIXED'; INSERT INTO voucher_redemptions(voucher_id,customer_id,order_id,discount_minor) SELECT voucher_id,2,3,10000 FROM vouchers WHERE code='V_FIXED'");
   $db->commit();echo '{"configured":true}';
  }catch(Throwable $e){$db->rollBack();throw $e;}exit;
 }
 if($mode==='qa-snapshot'){
  $result=[];foreach(['vouchers'=>'voucher_id','voucher_redemptions'=>'redemption_id','order_reviews'=>'review_id','audit_logs'=>'entity_id,action','shipper_profiles'=>'user_id','orders'=>'order_id','payments'=>'payment_id','qa_provider_calls'=>'call_id']as $table=>$order)$result[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY '.$order)->fetchAll(PDO::FETCH_ASSOC);
  echo json_encode($result,JSON_THROW_ON_ERROR);exit;
 }
 throw new RuntimeException('Unknown QA fixture mode.');
}
require_once __DIR__.'/../public/api/_kernel.php';
require_once __DIR__.'/../app/Services/CustomerAssistantService.php';
$origin=$_SERVER['HTTP_ORIGIN']??null;
if(($origin!==null&&!somi_origin_allowed($origin))||($origin===null&&($_SERVER['HTTP_SEC_FETCH_SITE']??'')!=='same-origin'))somi_api_json(403,['code'=>'ORIGIN_REQUIRED','error'=>'Same origin required.']);
somi_run_api(['POST'],['CUSTOMER'],'support.read_own',false,static function(PDO $db,int $owner):array{
 $input=somi_json_body(false,8192);$mode=$db->query('SELECT mode FROM qa_settings')->fetchColumn();$key=getenv('GEMINI_API_KEY');
 try{
  putenv('GEMINI_API_KEY='.($mode==='missing-key'?'':'TC_QA_FAKE_KEY'));
  $model=new GeminiSupportService(static function($url,$headers,$payload)use($db,$mode):array{
   $db->prepare('INSERT INTO qa_provider_calls(input_bytes) VALUES(?)')->execute([strlen($payload['input'])]);
   if($mode==='timeout')throw new RuntimeException('TC_PRIVATE_CANARY qa-private@example.invalid 0900000842');
   if($mode==='429')return ['status'=>429,'body'=>'TC_PRIVATE_CANARY qa-private@example.invalid 0900000842'];
   if($mode==='json')return ['status'=>200,'body'=>'{bad TC_PRIVATE_CANARY qa-private@example.invalid 0900000842'];
   if($mode==='empty')return ['status'=>200,'body'=>'{"steps":[]}'];
   $parts=$mode==='long'?[['type'=>'text','text'=>str_repeat('đ',2500)],['type'=>'text','text'=>str_repeat('á',2500)]]:[['type'=>'text','text'=>'Fixture response']];
   return ['status'=>200,'body'=>json_encode(['steps'=>[['type'=>'model_output','content'=>$parts]]])];
  });
  return [200,['answer'=>(new CustomerAssistantService($db,$model))->reply($owner,$input)]];
 }finally{putenv($key===false?'GEMINI_API_KEY':'GEMINI_API_KEY='.$key);}
});
