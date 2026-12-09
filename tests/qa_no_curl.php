<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/Services/GeminiSupportService.php';
if(function_exists('curl_init')){fwrite(STDERR,'Run this test with php -n. No provider call was made.');exit(2);}
// TC-C-019: without cURL (and, under php -n, without mbstring) the assistant must
// stay available through the approved FAQ fallback and make zero provider calls.
putenv('GEMINI_API_KEY=TC_QA_FAKE');
$service=new GeminiSupportService();
$checks=[];
try{
  $en=$service->reply('Hi','en');
  $checks['en_fallback']=str_starts_with($en,'Gemini is temporarily unavailable.');
  $vi=$service->reply('Tôi muốn dùng MÃ GIẢM GIÁ','vi');
  $checks['vi_fallback']=str_starts_with($vi,'Gemini đang tạm thời chưa kết nối.');
  $checks['vi_topic_case_insensitive']=str_contains($vi,'voucher');
  $error=null;
}catch(Throwable $e){$error=$e instanceof DeliveryApiError?$e->errorCode:get_class($e);}
$pass=$error===null&&!in_array(false,$checks,true);
echo json_encode(['case_id'=>'TC-C-019','status'=>$pass?'PASS':'FAIL','provider_calls'=>0,'mbstring_loaded'=>extension_loaded('mbstring'),'checks'=>$checks,'error'=>$error],JSON_UNESCAPED_UNICODE).PHP_EOL;
exit($pass?0:1);
