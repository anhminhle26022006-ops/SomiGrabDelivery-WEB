<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/Services/GeminiSupportService.php';
if(function_exists('curl_init')){fwrite(STDERR,'Run this test with php -n. No provider call was made.');exit(2);}
// TC-C-019: Without cURL or mbstring, approved FAQ answers remain available offline.
putenv('GEMINI_API_KEY=TC_QA_FAKE');
$service=new GeminiSupportService();
$en=$service->reply('Where can I track my delivery order?','en');
$vi=$service->reply('Tôi muốn dùng MÃ GIẢM GIÁ','vi');
$checks=[
 'en_fallback'=>str_starts_with($en,'Gemini is temporarily unavailable.'),
 'en_topic'=>str_contains($en,'Open Orders'),
 'vi_fallback'=>str_starts_with($vi,'Gemini đang tạm thời chưa kết nối.'),
 'vi_topic_case_insensitive'=>str_contains($vi,'voucher'),
];
$pass=!function_exists('curl_init')&&!extension_loaded('mbstring')&&!in_array(false,$checks,true);
echo json_encode(['case_id'=>'TC-C-019','status'=>$pass?'PASS':'FAIL','provider_calls'=>0,'mbstring_loaded'=>extension_loaded('mbstring'),'checks'=>$checks],JSON_UNESCAPED_UNICODE).PHP_EOL;
exit($pass?0:1);
