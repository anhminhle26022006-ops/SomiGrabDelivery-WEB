<?php
if(PHP_SAPI!=='cli'||getenv('SOMI_DB_HOST')!=='127.0.0.1'||getenv('SOMI_DB_NAME')!=='somi_full_test')exit(2);
require getcwd().'/app/Config/database.php';require getcwd().'/app/Services/EncryptedPayload.php';
$in=json_decode(stream_get_contents(STDIN),true);$db=somi_db();$q=$db->prepare($in['sql']);$q->execute($in['params']??[]);$rows=$q->columnCount()?$q->fetchAll():[];
if(($in['mode']??'')==='email')$rows=EncryptedPayload::open($rows[0]['encrypted_payload']);
echo json_encode($rows,JSON_THROW_ON_ERROR);
