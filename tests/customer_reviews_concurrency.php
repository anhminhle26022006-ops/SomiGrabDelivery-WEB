<?php
declare(strict_types=1);
// Real multi-process test in a uniquely named fixture schema. No application tables.
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../app/Config/database.php';
require_once __DIR__.'/../app/Services/CustomerReviewService.php';
$db=somi_db();
if(($argv[1]??'')==='worker'){
 $schema=$argv[2];if(!preg_match('/^w07_review_test_[a-f0-9]{12}$/D',$schema))exit(2);
 $db->exec('SET search_path TO "'.$schema.'", pg_catalog');$db->beginTransaction();
 $db->exec("SET LOCAL statement_timeout='15s'; SET TRANSACTION ISOLATION LEVEL READ COMMITTED");
 echo $db->query('SELECT pg_backend_pid()')->fetchColumn()."\n";flush();fgets(STDIN);
 try{
  (new CustomerReviewService($db))->create((int)$argv[3],$argv[4],(int)$argv[5],[],null);
  echo "SAVED\n";flush();if(($argv[6]??'')==='hold')fgets(STDIN);
  $db->commit();echo "COMMITTED\n";
 }catch(DeliveryApiError $e){$db->rollBack();echo $e->errorCode."\n";}
 exit;
}
if(getenv('SOMI_REVIEW_RACE_FIXTURE')!=='1')exit("Set SOMI_REVIEW_RACE_FIXTURE=1 to allow creation and cleanup of an isolated fixture schema.\n");
$schema='w07_review_test_'.bin2hex(random_bytes(6));$workers=[];$checks=0;$details=[];
function ok(bool $v,string $s):void{global $checks,$details;if(!$v)throw new RuntimeException($s);$checks++;$details[]=['name'=>$s,'pass'=>true];}
function spawnReview(int $owner,string $code,int $rating,bool $hold):array{
 global $schema,$workers;
 $p=proc_open([PHP_BINARY,__FILE__,'worker',$schema,(string)$owner,$code,(string)$rating,$hold?'hold':'auto'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 if(!is_resource($p))throw new RuntimeException('Cannot start worker');
 stream_set_timeout($pipes[1],20);$pid=(int)trim(fgets($pipes[1]));
 if(!$pid)throw new RuntimeException('Worker not ready');
 $w=[$p,$pipes,$pid];$workers[]=$w;return $w;
}
function go(array $w):void{fwrite($w[1][0],"GO\n");fflush($w[1][0]);}
function blocked(PDO $db,int $pid):bool{
 $q=$db->prepare('SELECT cardinality(pg_blocking_pids(?))>0');
 $end=microtime(true)+8;
 do{$q->execute([$pid]);if(in_array($q->fetchColumn(),[true,'t',1,'1'],true))return true;usleep(50000);}while(microtime(true)<$end);
 return false;
}
try{
 $db->exec('CREATE SCHEMA "'.$schema.'"');
 $db->exec('SET search_path TO "'.$schema.'", pg_catalog');
 $db->exec("CREATE TABLE shipper_profiles(user_id bigint PRIMARY KEY,customer_rating_average numeric(3,2),customer_rating_count int);
 CREATE TABLE orders(order_id bigint PRIMARY KEY,customer_id bigint,order_code text,status text);
 CREATE TABLE order_assignments(assignment_id bigint PRIMARY KEY,order_id bigint,shipper_id bigint,assignment_status text);
 CREATE TABLE order_reviews(review_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,order_id bigint UNIQUE,customer_id bigint,shipper_id bigint,rating smallint,tags jsonb,comment text,created_at timestamptz DEFAULT now());
 INSERT INTO shipper_profiles VALUES(3,0,0);
 INSERT INTO orders VALUES(1,1,'FIRST','DELIVERED'),(2,2,'SECOND','DELIVERED');
 INSERT INTO order_assignments VALUES(1,1,3,'COMPLETED'),(2,2,3,'COMPLETED');");
 $a=spawnReview(1,'FIRST',5,true);go($a);ok(trim(fgets($a[1][1]))==='SAVED','first saved before commit');
 $b=spawnReview(2,'SECOND',3,false);go($b);
 ok(blocked($db,$b[2]),'different order waits on shipper aggregate lock');
 go($a);ok(trim(fgets($a[1][1]))==='COMMITTED','first committed');
 ok(trim(fgets($b[1][1]))==='SAVED'&&trim(fgets($b[1][1]))==='COMMITTED','second committed after lock');
 $score=$db->query('SELECT customer_rating_average,customer_rating_count FROM shipper_profiles')->fetch();
 ok((float)$score['customer_rating_average']===4.0&&(int)$score['customer_rating_count']===2,'concurrent aggregate exact');
 $db->exec('TRUNCATE order_reviews; UPDATE shipper_profiles SET customer_rating_average=0,customer_rating_count=0');
 $c=spawnReview(1,'FIRST',5,true);go($c);ok(trim(fgets($c[1][1]))==='SAVED','duplicate setup saved');
 $e=spawnReview(1,'FIRST',1,false);go($e);ok(blocked($db,$e[2]),'same order waits');
 go($c);ok(trim(fgets($c[1][1]))==='COMMITTED','duplicate setup committed');
 ok(trim(fgets($e[1][1]))==='REVIEW_ALREADY_EXISTS','concurrent duplicate rejected');
 ok((int)$db->query('SELECT count(*) FROM order_reviews')->fetchColumn()===1,'only one review');
 ok((int)$db->query('SELECT customer_rating_count FROM shipper_profiles')->fetchColumn()===1,'only one score contribution');
 echo json_encode(['result'=>'PASS','checks'=>$checks,'details'=>$details,'real_concurrency'=>true,'application_table_writes'=>0,'fixture'=>'isolated schema removed in finally'],JSON_PRETTY_PRINT).PHP_EOL;
}finally{
 foreach($workers as [$p,$pipes]){foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);if(is_resource($p)){if(proc_get_status($p)['running'])proc_terminate($p);proc_close($p);}}
 $db->exec('SET search_path TO pg_catalog');
 if(preg_match('/^w07_review_test_[a-f0-9]{12}$/D',$schema))$db->exec('DROP SCHEMA IF EXISTS "'.$schema.'" CASCADE');
}
