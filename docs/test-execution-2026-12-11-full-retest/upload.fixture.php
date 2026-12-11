<?php
declare(strict_types=1);
// Test-only router: explicitly enabled loopback CLI-server, never an application endpoint.
if(PHP_SAPI!=='cli-server'||getenv('SOMI_PERSON3_UPLOAD_TEST')!=='1'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'){http_response_code(404);exit;}
require_once 'D:/Documents/SOMI-Grab-Delivery-Web/tests'.'/../app/Config/database.php';
require_once 'D:/Documents/SOMI-Grab-Delivery-Web/tests'.'/../app/Services/PrivateStorageService.php';
$db=null;
try {
    $db=somi_db();$db->exec('SET search_path TO pg_temp,pg_catalog');
    $db->exec("CREATE TEMP TABLE orders(order_id bigint,customer_id bigint,status text); INSERT INTO orders VALUES(1,2,'SHIPPER_ASSIGNED'); CREATE TEMP TABLE order_assignments(order_id bigint,shipper_id bigint,assignment_status text); INSERT INTO order_assignments VALUES(1,4,'ACTIVE'); CREATE TEMP TABLE support_tickets(ticket_id bigint,opened_by bigint,status text,opened_role text); INSERT INTO support_tickets VALUES(1,2,'NEW','CUSTOMER')");
    $db->exec("CREATE TEMP TABLE private_files(file_id bigint GENERATED ALWAYS AS IDENTITY,owner_id bigint,order_id bigint,ticket_id bigint,message_id bigint,purpose text,object_key text,original_name text,mime_type text,byte_size bigint,checksum_sha256 text,created_at timestamptz DEFAULT now(),delete_after timestamptz DEFAULT 'infinity',deleted_at timestamptz)");
    $db->exec("ALTER TABLE order_assignments ADD COLUMN assignment_id bigint DEFAULT 1; CREATE TEMP TABLE deliveries(order_id bigint,assignment_id bigint,delivery_id bigint); CREATE TEMP TABLE delivery_evidence(delivery_id bigint,uploaded_by bigint,object_key text,deleted_at timestamptz,delete_after timestamptz)");$db->beginTransaction();$service=new PrivateStorageService($db);$testUser=($_POST['purpose']??'')==='EVIDENCE'?4:2;$testRole=$testUser===4?'SHIPPER':'CUSTOMER';$result=$service->upload($testUser,$testRole,$_POST,$_FILES['file']??[]);
    $result['original_name']=$db->query('SELECT original_name FROM private_files LIMIT 1')->fetchColumn();$signed=$service->signed((int)$result['file_id'],$testUser,$testRole);parse_str($signed['download_query'],$query);$download=$service->download((int)$result['file_id'],$testUser,$testRole,$query);
    $denied=false;try{$service->signed((int)$result['file_id'],3,'CUSTOMER');}catch(DeliveryApiError $e){$denied=$e->errorCode==='FILE_NOT_FOUND';}$result['foreign_denied']=$denied;$expired=false;try{$service->download((int)$result['file_id'],$testUser,$testRole,array_replace($query,['expires'=>(string)(time()-1)]));}catch(DeliveryApiError $e){$expired=$e->errorCode==='LINK_EXPIRED';}$result['expired_denied']=$expired;
    $result['download_hash']=hash_file('sha256',$download['path']);$result['download_size']=filesize($download['path']);
    $db->exec("UPDATE private_files SET delete_after=now()-interval '1 second'");$result['deleted_count']=$service->retain();$result['object_removed']=!is_file($download['path']);$result['orphans_removed']=$service->pruneOrphans();$db->commit();
    header('Content-Type: application/json');echo json_encode($result,JSON_THROW_ON_ERROR);
}catch(Throwable $e){if($db instanceof PDO&&$db->inTransaction())$db->rollBack();http_response_code($e instanceof DeliveryApiError?$e->httpStatus:503);header('Content-Type: application/json');echo json_encode(['code'=>$e instanceof DeliveryApiError?$e->errorCode:'FIXTURE_FAILED']);}
