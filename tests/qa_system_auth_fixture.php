<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' && !(PHP_SAPI==='cli-server'&&($_SERVER['REMOTE_ADDR']??'')==='127.0.0.1'))exit;
if(getenv('SOMI_DB_HOST')!=='127.0.0.1'||getenv('SOMI_DB_NAME')!=='somi_system_test')throw new RuntimeException('Dedicated local test database required.');
require_once __DIR__.'/shipper_fixtures.php';
$mode=PHP_SAPI==='cli'?($argv[1]??''):'';
if($mode==='init'){
 $schema='shipper_race_'.bin2hex(random_bytes(8));$db=shipper_test_db($schema);
 $hash=password_hash('Fixture-Test-123!',PASSWORD_DEFAULT);$db->prepare('UPDATE users SET password_hash=?')->execute([$hash]);
 echo json_encode(['schema'=>$schema]);exit;
}
$schema=getenv('SOMI_SYSTEM_AUTH_SCHEMA')?:'';if(!preg_match('/^shipper_race_[a-f0-9]{16}$/D',$schema))throw new RuntimeException('Invalid fixture schema');
$db=somi_db();$db->exec('SET search_path TO "'.$schema.'",pg_catalog');
if($mode==='cleanup'){$db->exec('SET search_path TO pg_catalog');$db->exec('DROP SCHEMA "'.$schema.'" CASCADE');exit;}
if($mode==='suspend'){$db->exec("UPDATE users SET account_status='SUSPENDED' WHERE user_id=2");exit;}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
$allowed=['login','logout','profile','switch-workspace'];
foreach($allowed as $name)if($path==='/public/api/auth/'.$name.'.php'){require __DIR__.'/../public/api/auth/'.$name.'.php';exit;}
if($path==='/health'){header('Content-Type: application/json');echo '{"fixture":true}';exit;}
http_response_code(404);
