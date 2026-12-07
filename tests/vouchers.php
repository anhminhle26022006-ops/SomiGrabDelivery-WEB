<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Config/database.php';
require_once __DIR__.'/../app/Services/VoucherService.php';
$db=somi_db();$checks=[];$clock=time();
function vcheck(string $label,callable $fn):void{global $checks;try{$fn();$checks[]=['name'=>$label,'pass'=>true];}catch(Throwable $e){$checks[]=['name'=>$label,'pass'=>false,'error'=>$e instanceof DeliveryApiError?$e->errorCode:get_class($e)];}}
function same($actual,$expected):void{if($actual!==$expected)throw new RuntimeException('Value mismatch');}
function rejected(callable $fn,string $code):void{try{$fn();}catch(DeliveryApiError $e){same($e->errorCode,$code);return;}throw new RuntimeException('Expected '.$code);}
function voucher(array $override=[]):void{global $db,$clock;$db->exec('DELETE FROM voucher_redemptions; DELETE FROM vouchers');$base=['voucher_id'=>1,'code'=>'TC_FIXED','title'=>'Fixture','currency_code'=>'VND','discount_type'=>'FIXED','discount_value'=>10000,'min_order_minor'=>0,'max_discount_minor'=>null,'usage_limit'=>null,'per_customer_limit'=>1,'starts_at'=>gmdate(DATE_ATOM,$clock-3600),'ends_at'=>gmdate(DATE_ATOM,$clock+3600),'active'=>'true'];$v=$override+$base;$keys=array_keys($v);$db->prepare('INSERT INTO vouchers('.implode(',',$keys).') OVERRIDING SYSTEM VALUE VALUES('.implode(',',array_fill(0,count($keys),'?')).')')->execute(array_values($v));}
function preview(string $subtotal='50000',string $code='TC_FIXED',string $currency='VND'):array{global $db,$clock;return VoucherService::preview($db,2,$code,$subtotal,$currency,$clock);}
try{
$db->beginTransaction();$db->exec('SET LOCAL search_path TO pg_temp, pg_catalog');
$db->exec("CREATE TEMP TABLE users(user_id bigint PRIMARY KEY); CREATE TEMP TABLE customer_profiles(user_id bigint PRIMARY KEY); CREATE TEMP TABLE orders(order_id bigint PRIMARY KEY); CREATE TEMP TABLE order_reviews(review_id bigint PRIMARY KEY); CREATE TEMP TABLE permissions(permission_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,permission_code text UNIQUE,description text); CREATE TEMP TABLE roles(role_id bigint PRIMARY KEY,role_code text); CREATE TEMP TABLE role_permissions(role_id bigint,permission_id bigint,UNIQUE(role_id,permission_id)); INSERT INTO users VALUES(1);INSERT INTO customer_profiles VALUES(2),(3);INSERT INTO orders VALUES(1),(2);INSERT INTO roles VALUES(1,'ADMIN');");
$sql=file_get_contents(__DIR__.'/../database/migrations/20261130_sqa_qc_features.sql');$sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m','',$sql);$db->exec(str_replace('CREATE TABLE ','CREATE TEMP TABLE ',$sql));
foreach([
 ['fixed exact',[], '50000','10000'],['percent exact',['discount_type'=>'PERCENT','discount_value'=>1500],'50000','7500'],['percent floor',['discount_type'=>'PERCENT','discount_value'=>1500],'10001','1500'],['max cap',['discount_type'=>'PERCENT','discount_value'=>1500,'max_discount_minor'=>6000],'50000','6000'],['subtotal cap',[],'5000','5000'],['zero subtotal',[],'0','0'],['minimum inclusive',['min_order_minor'=>50000],'50000','10000'],['100 percent',['discount_type'=>'PERCENT','discount_value'=>10000],'50000','50000'],['starts inclusive',['starts_at'=>gmdate(DATE_ATOM,$clock)],'50000','10000']
]as [$label,$override,$subtotal,$discount])vcheck($label,function()use($override,$subtotal,$discount){voucher($override);same(preview($subtotal)['discount_minor'],$discount);});
foreach([
 ['disabled',['active'=>'false'],'50000','VOUCHER_UNAVAILABLE'],['not started',['starts_at'=>gmdate(DATE_ATOM,$clock+1)],'50000','VOUCHER_EXPIRED'],['ends exclusive',['ends_at'=>gmdate(DATE_ATOM,$clock)],'50000','VOUCHER_EXPIRED'],['below minimum',['min_order_minor'=>50000],'49999','VOUCHER_MINIMUM_NOT_MET']
]as [$label,$override,$subtotal,$code])vcheck($label,function()use($override,$subtotal,$code){voucher($override);rejected(fn()=>preview($subtotal),$code);});
vcheck('case and whitespace normalization',function(){voucher();same(preview('50000',' tc_fixed ')['discount_minor'],'10000');});
vcheck('unknown voucher',function(){voucher();rejected(fn()=>preview('50000','UNKNOWN'),'VOUCHER_UNAVAILABLE');});
vcheck('currency mismatch',function(){voucher();rejected(fn()=>preview('50000','TC_FIXED','USD'),'VOUCHER_CURRENCY_MISMATCH');});
foreach(['-1','1.5','true','1000000000000000']as $amount)vcheck('invalid subtotal '.$amount,function()use($amount){voucher();rejected(fn()=>preview($amount),'VALIDATION_ERROR');});
vcheck('preview does not consume usage',function(){voucher();preview();preview();same((int)$GLOBALS['db']->query('SELECT count(*) FROM voucher_redemptions')->fetchColumn(),0);});
vcheck('global usage reached',function()use($db){voucher(['usage_limit'=>1]);$db->exec('INSERT INTO voucher_redemptions(voucher_id,customer_id,order_id,discount_minor) VALUES(1,3,1,10000)');rejected(fn()=>preview(),'VOUCHER_LIMIT_REACHED');});
vcheck('per-customer reached',function()use($db){voucher();$db->exec('INSERT INTO voucher_redemptions(voucher_id,customer_id,order_id,discount_minor) VALUES(1,2,1,10000)');rejected(fn()=>preview(),'VOUCHER_ALREADY_USED');});
vcheck('actual redeem revalidates changed terms',function()use($db){voucher();$quoted=preview();$db->exec('UPDATE vouchers SET discount_value=9000');rejected(fn()=>VoucherService::redeem($db,2,1,$quoted),'VOUCHER_CHANGED');same((int)$db->query('SELECT count(*) FROM voucher_redemptions')->fetchColumn(),0);});
}finally{if($db->inTransaction())$db->rollBack();}
echo json_encode(['checks'=>$checks,'count'=>count($checks),'passed'=>count(array_filter($checks,fn($c)=>$c['pass'])),'writes'=>'TEMP only, rollback','provider_requests'=>0],JSON_PRETTY_PRINT).PHP_EOL;exit(count(array_filter($checks,fn($c)=>!$c['pass']))?1:0);
