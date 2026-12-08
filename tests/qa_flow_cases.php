<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/qa_flow_fixture.php';
if(($argv[1]??'')==='worker'){
 $schema=$argv[2]??'';if(!preg_match('/^somi_qa_flow_[a-f0-9]{12}$/D',$schema))exit(2);
 $db=somi_db();$db->exec('SET search_path TO "'.$schema.'", pg_catalog');echo "READY\n";flush();fgets(STDIN);
 try{$db->beginTransaction();$r=(new CustomerOrderService($db))->create((int)$argv[3],$argv[4],$argv[5]);$db->commit();echo 'CREATED';}
 catch(DeliveryApiError $e){$db->rollBack();echo $e->errorCode;}exit;
}
$results=[];$current=null;
function qa_assert(bool $ok,string $label):void{global $current;$current['assertions'][]=['name'=>$label,'pass'=>$ok];if(!$ok)throw new RuntimeException($label);}
function qa_count(PDO $db,string $table):int {return (int)$db->query('SELECT count(*) FROM '.$table)->fetchColumn();}
function qa_reject_create(PDO $db,CustomerOrderService $orders,string $quote,string $code):void {
 $db->exec('SAVEPOINT rejected_create');try{$orders->create(1,$quote,'qa-rejected-create');throw new RuntimeException('Expected rejection.');}
 catch(DeliveryApiError $e){qa_assert($e->errorCode===$code,'Specific changed-voucher rejection');$db->exec('ROLLBACK TO SAVEPOINT rejected_create');}
}
try{
 $db=qa_flow_db();$db->beginTransaction();$quotes=new OrderQuoteService($db,new QaFlowPricing());$orders=new CustomerOrderService($db);
 foreach([1,2,3,4,6,7,8,9,12,13,20]as $n){
  $current=['case_id'=>sprintf('TC-I-%03d',$n),'status'=>'RUNNING','assertions'=>[],'scope'=>'actual quote/order/payment services and SQL in TEMP, no live providers'];$db->exec('SAVEPOINT qa_case');
  try{
   if($n===12)$db->exec("UPDATE vouchers SET per_customer_limit=2 WHERE code='FLOW_FIXED'");
   $voucher=$n===7?'FLOW_FREE':'FLOW_FIXED';$q=$quotes->create(1,qa_flow_input($voucher));$id=$q['quote_id'];
   if($n===20){
    $before=(int)$db->query('SELECT count(*) FROM vouchers')->fetchColumn();
    $sql=file_get_contents(__DIR__.'/../database/migrations/20261130_sqa_qc_features.sql');$sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m','',$sql);$sql=str_replace('CREATE TABLE ','CREATE TEMP TABLE ',$sql);
    $db->exec($sql);$db->exec($sql);qa_assert((int)$db->query('SELECT count(*) FROM vouchers')->fetchColumn()===$before,'Feature migration twice preserves fixture data');
    qa_assert((int)$db->query("SELECT count(*) FROM pg_attribute WHERE attrelid='order_reviews'::regclass AND attname='tags'")->fetchColumn()===1,'Single review tags column after repeat migration');
   }
   else   if($n===2){VoucherService::preview($db,1,$voucher,'50000','VND');$quotes->create(1,qa_flow_input($voucher));qa_assert(qa_count($db,'orders')===0&&qa_count($db,'voucher_redemptions')===0,'Repeated previews/quotes consume no redemption or order');}
   elseif($n===3||$n===4){$db->exec($n===3?"UPDATE vouchers SET discount_value=9000 WHERE code='FLOW_FIXED'":"UPDATE vouchers SET active=false WHERE code='FLOW_FIXED'");qa_reject_create($db,$orders,$id,$n===3?'VOUCHER_CHANGED':'VOUCHER_UNAVAILABLE');qa_assert(qa_count($db,'orders')===0&&qa_count($db,'voucher_redemptions')===0,'Failed create rolls back order and redemption');}
   else{
    $r=$orders->create(1,$id,'qa-flow-create-0001');$order=$r['order'];$expected=$n===7?'0':'40000';
    qa_assert($q['snapshot']['components']['subtotal_before_voucher_minor']==='50000'&&$q['snapshot']['components']['total_charge_minor']===$expected,'Server quote uses exact 50000 minus voucher');
    qa_assert((string)$order['total_charge_minor']===$expected&&qa_count($db,'orders')===1&&qa_count($db,'voucher_redemptions')===1,'One order and redemption with exact accepted total');
    if($n===6){$retry=$orders->create(1,$id,'qa-flow-create-0001');qa_assert(!$retry['created']&&$retry['order']['order_id']===$order['order_id']&&qa_count($db,'voucher_redemptions')===1,'Same quote/key retry preserves order and consumes once');}
    if(in_array($n,[8,9,12,13],true)){
     foreach(['SEPAY_ENVIRONMENT'=>'sandbox','SEPAY_MERCHANT_ID'=>'FIXTURE_MERCHANT','SEPAY_SECRET_KEY'=>'spsk_test_fixture_not_a_real_key','SEPAY_IPN_SECRET'=>str_repeat('i',32),'SOMI_PUBLIC_URL'=>'https://app.example/']as $key=>$val)putenv($key.'='.$val);
     $provider=new SePayPaymentProvider();$payments=new PaymentService($db,$provider);$payment=$payments->create(1,(int)$order['order_id'],'CARD','qa-sandbox-payment-0001');
     $event=['notification_type'=>'ORDER_PAID','order'=>['order_invoice_number'=>'SOMI-TEST-P'.$payment['payment_id'],'order_status'=>'CAPTURED','order_currency'=>'VND','order_amount'=>'40000.00'],'transaction'=>['id'=>'qa-transaction-'.$payment['payment_id'],'transaction_type'=>'PAYMENT','transaction_status'=>'APPROVED','transaction_currency'=>'VND','transaction_amount'=>'40000']];$headers=['X-Secret-Key'=>str_repeat('i',32)];
     if($n===9){
      $beforeEvents=qa_count($db,'order_events');$beforeStatus=$payments->read(1,(int)$order['order_id'])['status'];
      foreach(['signature','amount','currency']as $variant){$db->exec('SAVEPOINT bad_callback');$bad=$event;$h=$headers;if($variant==='signature')$h=['X-Secret-Key'=>'wrong'];if($variant==='amount'){$bad['order']['order_amount']='39999.00';$bad['transaction']['transaction_amount']='39999';}if($variant==='currency'){$bad['order']['order_currency']='USD';$bad['transaction']['transaction_currency']='USD';}
       try{$proof=$provider->verifyCallback(json_encode($bad),$h);$payments->applyVerified($proof,$provider->name());throw new RuntimeException('Expected bad callback rejection.');}
       catch(DeliveryApiError $e){qa_assert($e->errorCode===($variant==='signature'?'INVALID_CALLBACK_SIGNATURE':'PAYMENT_MISMATCH'),'Reject callback variant '.$variant);$db->exec('ROLLBACK TO SAVEPOINT bad_callback');}
      }
      qa_assert($payments->read(1,(int)$order['order_id'])['status']===$beforeStatus&&$orders->detail(1,(int)$order['order_id'])['status']==='PENDING_PAYMENT'&&qa_count($db,'order_events')===$beforeEvents,'Invalid callbacks never mark paid or emit matching');
     }else{
      if($n===13)$orders->cancel(1,(int)$order['order_id'],'Before callback');
      $proof=$provider->verifyCallback(json_encode($event),$headers);$payments->applyVerified($proof,$provider->name());$count=qa_count($db,'order_events');
      qa_assert($payments->applyVerified($proof,$provider->name())['duplicate'],'Verified callback replay idempotent');qa_assert(qa_count($db,'order_events')===$count,'Replay emits no extra event');
      $state=$orders->detail(1,(int)$order['order_id'])['status'];qa_assert($state===($n===13?'CANCELLED':'SEARCHING_SHIPPER'),'Paid callback respects cancellation state');
      if($n===13)qa_assert((int)$db->query("SELECT count(*) FROM order_events WHERE event_type='OrderReadyForMatching'")->fetchColumn()===0,'Late payment never reopens matching');
      if($n===12){
       $orders->cancel(1,(int)$order['order_id'],'Before assignment');qa_assert($orders->detail(1,(int)$order['order_id'])['status']==='CANCELLED','Cancellation allowed before assignment');
       $other=$quotes->create(1,qa_flow_input());$otherOrder=$orders->create(1,$other['quote_id'],'qa-second-assigned')['order'];$otherId=(int)$otherOrder['order_id'];$db->prepare("UPDATE orders SET status='SHIPPER_ASSIGNED' WHERE order_id=?")->execute([$otherId]);$db->prepare("INSERT INTO order_assignments(order_id,shipper_id,assignment_status) VALUES(?,2,'ACTIVE')")->execute([$otherId]);
       try{$orders->cancel(1,$otherId,'After assignment');throw new RuntimeException('Expected cancellation denial.');}catch(DeliveryApiError $e){qa_assert($e->errorCode==='ORDER_NOT_CANCELLABLE','Cancellation denied after assignment');}
       qa_assert($orders->detail(1,$otherId)['status']==='SHIPPER_ASSIGNED','Rejected cancellation preserves assignment state');
      }
     }
    }
    if($n===7){$payment=(new PaymentService($db))->create(1,(int)$order['order_id'],'CARD','qa-flow-payment-0001');qa_assert($payment['provider']==='NO_CHARGE'&&$payment['status']==='PAID','Zero amount needs no gateway checkout');qa_assert($orders->detail(1,(int)$order['order_id'])['status']==='SEARCHING_SHIPPER','Matching starts after verified NO_CHARGE payment');}
   }
   $current['status']='PASS';
  }catch(Throwable $e){$current['status']='FAIL';$current['error']=$e->getMessage();}
  finally{$db->exec('ROLLBACK TO SAVEPOINT qa_case');$results[]=$current;}
 }
 // Exact deterministic boundary, without changing the server clock or accepting HTTP clock inputs.
 $current=['case_id'=>'TC-V-046','status'=>'RUNNING','assertions'=>[],'scope'=>'actual VoucherService with injected internal clock and TEMP SQL'];
 try{
  $clock=time();$db->prepare("UPDATE vouchers SET starts_at=to_timestamp(?),ends_at=to_timestamp(?)+interval '1 hour' WHERE code='FLOW_FIXED'")->execute([$clock,$clock]);
  qa_assert(VoucherService::preview($db,1,'FLOW_FIXED','50000','VND',$clock)['discount_minor']==='10000','starts_at inclusive at exact T0');
  $db->prepare("UPDATE vouchers SET starts_at=to_timestamp(?)-interval '1 hour',ends_at=to_timestamp(?) WHERE code='FLOW_FIXED'")->execute([$clock,$clock]);
  try{VoucherService::preview($db,1,'FLOW_FIXED','50000','VND',$clock);throw new RuntimeException('Expected expiration.');}catch(DeliveryApiError $e){qa_assert($e->errorCode==='VOUCHER_EXPIRED','ends_at exclusive at exact T0');}
  qa_assert(qa_count($db,'orders')===0&&qa_count($db,'voucher_redemptions')===0,'Boundary preview never consumes usage');$current['status']='PASS';
 }catch(Throwable $e){$current['status']='FAIL';$current['error']=$e->getMessage();}$results[]=$current;
}finally{if(isset($db)&&$db->inTransaction())$db->rollBack();}
$db->exec('DISCARD TEMP');
// Two full create-order transactions race for the last voucher redemption.
$schema='somi_qa_flow_'.bin2hex(random_bytes(6));$current=['case_id'=>'TC-I-005','status'=>'RUNNING','assertions'=>[],'scope'=>'two parallel PHP workers, full order creation and shared isolated PostgreSQL schema'];$workers=[];
try{
 $db=qa_flow_db($schema);$db->exec("UPDATE vouchers SET usage_limit=1 WHERE code='FLOW_FIXED'");$quotes=new OrderQuoteService($db,new QaFlowPricing());$db->beginTransaction();$a=$quotes->create(1,qa_flow_input());$b=$quotes->create(3,qa_flow_input());$db->commit();
 foreach([[1,$a['quote_id']],[3,$b['quote_id']]]as [$owner,$quote]){
  $proc=proc_open([PHP_BINARY,__FILE__,'worker',$schema,(string)$owner,$quote,'qa-race-create-'.$owner],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
  if(!is_resource($proc)||trim((string)fgets($pipes[1]))!=='READY')throw new RuntimeException('Race worker did not start.');$workers[]=[$proc,$pipes];
 }
 foreach($workers as [,$pipes]){fwrite($pipes[0],"GO\n");fflush($pipes[0]);}
 $out=[];foreach($workers as [$proc,$pipes]){$out[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);if(proc_close($proc)!==0)throw new RuntimeException('Worker failed.');}
 sort($out);qa_assert($out===['CREATED','VOUCHER_LIMIT_REACHED'],'Exactly one complete create transaction wins');qa_assert(qa_count($db,'orders')===1&&qa_count($db,'voucher_redemptions')===1,'Losing transaction leaves no order/redemption');$current['status']='PASS';
}catch(Throwable $e){$current['status']='FAIL';$current['error']=$e->getMessage();}
finally{if(isset($db)){if($db->inTransaction())$db->rollBack();$db->exec('SET search_path TO pg_catalog');$db->exec('DROP SCHEMA IF EXISTS "'.$schema.'" CASCADE');}$results[]=$current;}
echo json_encode(['cases'=>$results,'application_table_writes'=>0,'live_provider_calls'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;exit(count(array_filter($results,fn($x)=>$x['status']!=='PASS'))?1:0);
