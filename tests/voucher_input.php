<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/Services/DeliveryInput.php';
$checks=[];
function checkInput(string $label, callable $test): void {global $checks;try{$test();$checks[]=['name'=>$label,'pass'=>true];}catch(Throwable $e){$checks[]=['name'=>$label,'pass'=>false,'error'=>get_class($e)];}}
function invalidInput(callable $test):void{try{$test();}catch(DeliveryApiError $e){if($e->errorCode==='VALIDATION_ERROR')return;throw $e;}throw new RuntimeException('Expected validation error');}
foreach(['2026-12-05T10:00:00+07:00','2026-12-05T03:00:00Z','2026-12-05T03:00:00.123Z']as $value)checkInput('valid ISO timestamp '.$value,fn()=>DeliveryInput::timestamp($value,'time'));
foreach(['0000-01-01T10:00:00Z','not-a-date','tomorrow','2026-02-30T10:00:00Z','2026-13-01T10:00:00Z','2026-12-05T10:00:00','',true,42]as $value)checkInput('invalid timestamp '.json_encode($value),fn()=>invalidInput(fn()=>DeliveryInput::timestamp($value,'time')));
foreach([1,'1',2147483647,'2147483647']as $value)checkInput('valid INTEGER '.json_encode($value),function()use($value){if(DeliveryInput::integerLimit($value,'limit')!==(int)$value)throw new RuntimeException('Mismatch');});
foreach([0,-1,2147483648,'2147483648',1.5,true]as $value)checkInput('invalid INTEGER '.json_encode($value),fn()=>invalidInput(fn()=>DeliveryInput::integerLimit($value,'limit')));
echo json_encode(['checks'=>$checks,'count'=>count($checks),'passed'=>count(array_filter($checks,fn($c)=>$c['pass'])),'external_requests'=>0],JSON_PRETTY_PRINT).PHP_EOL;
exit(count(array_filter($checks,fn($c)=>!$c['pass']))?1:0);
