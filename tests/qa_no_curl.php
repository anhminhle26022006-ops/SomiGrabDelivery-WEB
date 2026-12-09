<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/Services/GeminiSupportService.php';
if(function_exists('curl_init')){fwrite(STDERR,'Run this test with php -n. No provider call was made.');exit(2);}
putenv('GEMINI_API_KEY=TC_QA_FAKE');
try{(new GeminiSupportService())->reply('Hi','en');exit(1);}catch(DeliveryApiError $e){$pass=!function_exists('curl_init')&&$e->httpStatus===503&&$e->errorCode==='GEMINI_CLIENT_UNAVAILABLE';echo json_encode(['case_id'=>'TC-C-019','status'=>$pass?'PASS':'FAIL','provider_calls'=>0,'actual_code'=>$e->errorCode]);exit($pass?0:1);}
