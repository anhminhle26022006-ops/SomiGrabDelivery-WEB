<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/Config/database.php';
require_once __DIR__.'/../app/Services/PaymentService.php';
$checks=0;
function verifyZero(bool $ok,string $label): void {
    global $checks; $checks++;
    if (!$ok) throw new RuntimeException($label);
}
$db=null;
try {
    $db=somi_db(); $db->beginTransaction();
    $db->exec('SET LOCAL search_path TO pg_temp, pg_catalog');
    $sql=file_get_contents(__DIR__.'/../database/SOMI_database.sql');
    $sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^CREATE SCHEMA[^;]+;\s*|^SET search_path[^;]+;\s*/m','',$sql);
    $sql=preg_replace('/CREATE FUNCTION erase_identity_document_on_account_close\(\).*?(?=CREATE TABLE shipper_score_policies)/s','',$sql);
    $db->exec(str_replace('CREATE TABLE ','CREATE TEMP TABLE ',$sql));
    foreach (['20261105_customer_orders','20261106_person1_backend'] as $name) {
        $sql=file_get_contents(__DIR__.'/../database/migrations/'.$name.'.sql');
        $sql=preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m','',$sql);
        $db->exec(str_replace('CREATE TABLE ','CREATE TEMP TABLE ',$sql));
    }
    $db->exec("INSERT INTO users(full_name,email,phone,password_hash,nationality_code,date_of_birth,gender,app_language,account_status)
        VALUES('Audit','zero@example.invalid','0900000001','fixture','VN','2000-01-01','M','vi','ACTIVE');
        INSERT INTO customer_profiles(user_id) VALUES(1);
        INSERT INTO parcel_categories(category_code,name_vi,name_en,restriction_type) VALUES('ZERO_TEST','Test','Test','ALLOWED');");
    $service=new PaymentService($db);
    foreach (['CARD','GATEWAY','BANK_TRANSFER'] as $index=>$method) {
        $currency=$index===1?'USD':'VND';
        $q=$db->prepare("INSERT INTO orders(order_code,customer_id,currency_code,app_language_at_order,
            distance_km,pickup_address,pickup_latitude,pickup_longitude,sender_name,sender_phone,
            delivery_address,delivery_latitude,delivery_longitude,receiver_name,receiver_phone,
            category_id,estimated_weight_kg,distance_fee_minor,time_multiplier,weather_multiplier,total_charge_minor,return_fee_minor)
            VALUES(?,1,?,'vi',4,'Test',10,106,'Sender','0900000001','Test',10,106,'Receiver','0900000002',1,1,100,1,1,0,10) RETURNING order_id");
        $q->execute(['ZERO-'.$method,$currency]); $id=(int)$q->fetchColumn(); $key='zero-audit-'.$method;
        $payment=$service->create(1,$id,$method,$key);
        verifyZero($payment['provider']==='NO_CHARGE'&&$payment['status']==='PAID','Internal confirmation for '.$method);
        verifyZero((string)$payment['amount_minor']==='0','No money captured');
        verifyZero($service->create(1,$id,$method,$key)['payment_id']===$payment['payment_id'],'Payment replay');
        $q=$db->prepare('SELECT status FROM orders WHERE order_id=?'); $q->execute([$id]);
        verifyZero($q->fetchColumn()==='SEARCHING_SHIPPER','Matching starts after confirmation');
        $q=$db->prepare("UPDATE orders SET status='CANCELLED' WHERE order_id=?"); $q->execute([$id]);
        $refund=$service->requestRefund($id,'CUSTOMER_CANCELLATION','zero-refund-'.$method);
        verifyZero($refund['status']==='SUCCEEDED'&&(string)$refund['refund_amount_minor']==='0','Cancellation completes without transfer');
        verifyZero($service->requestRefund($id,'CUSTOMER_CANCELLATION','zero-refund-'.$method)['refund_id']===$refund['refund_id'],'Refund replay');
    }
    verifyZero((int)$db->query('SELECT count(*) FROM payments')->fetchColumn()===3,'One payment per order');
    verifyZero((int)$db->query('SELECT count(*) FROM payment_transactions')->fetchColumn()===6,'One payment and refund receipt per order');
    verifyZero((int)$db->query("SELECT count(*) FROM background_jobs WHERE kind IN ('PAYMENT_CHECKOUT','PAYMENT_RECONCILE','REFUND')")->fetchColumn()===0,'No money provider jobs');
    verifyZero((int)$db->query("SELECT count(*) FROM payment_transactions
        WHERE provider IS DISTINCT FROM 'NO_CHARGE' OR amount_minor IS DISTINCT FROM 0")->fetchColumn()===0,
        'TC-FULL-030 no external callback receipts or nonzero transfers');
    $db->rollBack();
    echo json_encode(['result'=>'PASS','checks'=>$checks,'persistent_database_writes'=>0,'provider_requests'=>0]).PHP_EOL;
} catch (Throwable $error) {
    if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR,$error instanceof PDOException?'Zero payment database error: '.$error->getCode().PHP_EOL:$error->getMessage().PHP_EOL);
    exit(1);
}
