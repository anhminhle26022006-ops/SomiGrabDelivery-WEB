<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../app/Config/database.php';
require_once __DIR__.'/../app/Services/VoucherService.php';
$db=somi_db();$mode=$argv[1]??'';
if($mode==='worker'){
 $schema=$argv[2];if(!preg_match('/^somi_voucher_test_[a-f0-9]{12}$/D',$schema))exit(2);
 $db->exec('SET search_path TO "'.$schema.'", pg_catalog');$db->beginTransaction();$db->exec("SET LOCAL statement_timeout='15s'");
 echo $db->query('SELECT pg_backend_pid()')->fetchColumn()."\n";flush();fgets(STDIN);
 try{VoucherService::redeem($db,(int)$argv[3],(int)$argv[4],['voucher_id'=>'1','subtotal_minor'=>'50000','discount_minor'=>'10000','currency_code'=>'VND']);echo "SAVED\n";flush();if(($argv[5]??'')==='hold')fgets(STDIN);$db->commit();echo "COMMITTED\n";}catch(DeliveryApiError $e){$db->rollBack();echo $e->errorCode."\n";}
 exit;
}
if(getenv('SOMI_VOUCHER_RACE_FIXTURE')!=='1')exit("Isolated voucher fixture opt-in required.\n");
$schema='somi_voucher_test_'.bin2hex(random_bytes(6));$workers=[];$checks=[];
function ok(bool $value,string $label):void{global $checks;$checks[]=['name'=>$label,'pass'=>$value];if(!$value)throw new RuntimeException($label);}
function worker(int $customer,int $order,bool $hold):array{global $schema,$workers;$p=proc_open([PHP_BINARY,__FILE__,'worker',$schema,(string)$customer,(string)$order,$hold?'hold':'auto'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))throw new RuntimeException('Worker unavailable');stream_set_timeout($pipes[1],20);$pid=(int)trim(fgets($pipes[1]));if(!$pid)throw new RuntimeException('Worker not ready');$w=[$p,$pipes,$pid];$workers[]=$w;return $w;}
function go(array $w):void{fwrite($w[1][0],"GO\n");fflush($w[1][0]);}
function waitBlocked(int $pid):bool{global $db;$q=$db->prepare('SELECT cardinality(pg_blocking_pids(?))>0');$end=microtime(true)+8;do{$q->execute([$pid]);if(in_array($q->fetchColumn(),[true,'t',1,'1'],true))return true;usleep(50000);}while(microtime(true)<$end);return false;}
try{
$db->exec('CREATE SCHEMA "'.$schema.'"');$db->exec('SET search_path TO "'.$schema.'", pg_catalog');
$db->exec("CREATE TABLE vouchers(voucher_id bigint PRIMARY KEY,code text,title text,currency_code text,discount_type text,discount_value bigint,min_order_minor bigint,max_discount_minor bigint,usage_limit integer,per_customer_limit integer,starts_at timestamptz,ends_at timestamptz,active boolean);
 CREATE TABLE voucher_redemptions(voucher_id bigint,customer_id bigint,order_id bigint UNIQUE,discount_minor bigint);
 INSERT INTO vouchers VALUES(1,'RACE','Fixture','VND','FIXED',10000,0,null,1,1,now()-interval '1hour',now()+interval '1hour',true)");
foreach([['last global use',3,1,'VOUCHER_LIMIT_REACHED',1],['last customer use',2,null,'VOUCHER_ALREADY_USED',1],['two allowed customers',3,null,'SAVED',2]]as [$label,$customer,$limit,$expected,$total]){
 $db->exec('TRUNCATE voucher_redemptions');$db->prepare('UPDATE vouchers SET usage_limit=?')->execute([$limit]);
 $a=worker(2,1,true);go($a);ok(trim(fgets($a[1][1]))==='SAVED',$label.': first saved');
 $b=worker($customer,2,false);go($b);ok(waitBlocked($b[2]),$label.': second actually waits on voucher lock');
 go($a);ok(trim(fgets($a[1][1]))==='COMMITTED',$label.': first committed');
 ok(trim(fgets($b[1][1]))===$expected,$label.': second result');if($expected==='SAVED')ok(trim(fgets($b[1][1]))==='COMMITTED',$label.': second committed');
 ok((int)$db->query('SELECT count(*) FROM voucher_redemptions')->fetchColumn()===$total,$label.': exact final usage count');
}
echo json_encode(['result'=>'PASS','count'=>count($checks),'checks'=>$checks,'real_concurrency'=>true,'application_table_writes'=>0,'fixture'=>'isolated schema removed in finally'],JSON_PRETTY_PRINT).PHP_EOL;
}finally{
 foreach($workers as [$p,$pipes]){foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);if(is_resource($p)){if(proc_get_status($p)['running'])proc_terminate($p);proc_close($p);}}
 $db->exec('SET search_path TO pg_catalog');if(preg_match('/^somi_voucher_test_[a-f0-9]{12}$/D',$schema))$db->exec('DROP SCHEMA IF EXISTS "'.$schema.'" CASCADE');
}
