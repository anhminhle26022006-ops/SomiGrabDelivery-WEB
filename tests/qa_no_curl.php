<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/Services/GeminiSupportService.php';
if(function_exists('curl_init')){fwrite(STDERR,'Run this test with php -n. No provider call was made.');exit(2);}
putenv('GEMINI_API_KEY=TC_QA_FAKE');
$answer=(new GeminiSupportService())->reply('Where can I track my delivery order?','en');
$pass=!function_exists('curl_init')&&str_contains($answer,'verified SOMI FAQ')&&str_contains($answer,'Open Orders');
echo json_encode(['case_id'=>'TC-C-019','status'=>$pass?'PASS':'FAIL','provider_calls'=>0,'faq_fallback'=>$pass]);
exit($pass?0:1);
