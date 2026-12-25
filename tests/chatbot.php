<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/Services/GeminiSupportService.php';
$checks=[];$oldKey=getenv('GEMINI_API_KEY');$oldModel=getenv('GEMINI_MODEL');$oldCaBundle=getenv('GEMINI_CA_BUNDLE');$oldLog=ini_get('error_log');$log=tempnam(sys_get_temp_dir(),'somi-chat-log-');ini_set('error_log',$log);
function chatCheck(string $label,callable $fn):void{global $checks;try{$fn();$checks[]=['name'=>$label,'pass'=>true];}catch(Throwable $e){$checks[]=['name'=>$label,'pass'=>false,'error'=>$e instanceof DeliveryApiError?$e->errorCode:get_class($e)];}}
function equalChat($actual,$expected):void{if($actual!==$expected)throw new RuntimeException('Value mismatch');}
function rejectChat(callable $fn,string $code):void{try{$fn();}catch(DeliveryApiError $e){equalChat($e->errorCode,$code);return;}throw new RuntimeException('Expected error');}
function responseChat(array $data,int $status=200):GeminiSupportService{return new GeminiSupportService(static fn()=>['status'=>$status,'body'=>json_encode($data)]);}
try{
putenv('GEMINI_API_KEY=');chatCheck('missing key serves FAQ without network',function(){$answer=(new GeminiSupportService())->reply('đặt như nào','vi');if(!str_contains($answer,'Gemini đang tạm thời chưa kết nối')||!str_contains($answer,'Chọn điểm lấy'))throw new RuntimeException('FAQ fallback missing');});
chatCheck('missing key gives voucher selection guidance',function(){$answer=(new GeminiSupportService())->reply('Dùng voucher thế nào?','vi');if(!str_contains($answer,'chọn một voucher đang hiển thị'))throw new RuntimeException('Voucher FAQ is stale');});
foreach([['báo giá bao nhiêu','vi','Báo giá được tính theo tuyến'],['thanh toán xong chưa','vi','Trạng thái thanh toán chỉ được xác nhận'],['muốn hủy đơn','vi','Khả năng hủy phụ thuộc trạng thái đơn'],['gửi đánh giá','vi','Bạn có thể gửi đánh giá'],['xin chào','vi','Nếu câu trả lời chưa giải quyết'],['What is the PRICE?','en','Gemini is temporarily unavailable. Here is the verified SOMI FAQ: The quote is calculated'],['Can I CANCEL?','en','Cancellation depends on the order status']] as [$question,$language,$expected])chatCheck('missing key FAQ topic '.$language.': '.$question,function()use($question,$language,$expected){$answer=(new GeminiSupportService())->reply($question,$language);if(!str_contains($answer,$expected))throw new RuntimeException('FAQ topic mismatch');});
foreach ([
    ['How is the delivery fee calculated?', 'en', 'The quote is calculated'],
    ['What is the gold price today?', 'en', 'open Support'],
    ['What is the price of delivery?', 'en', 'The quote is calculated'],
    ['How do I create a delivery?', 'en', 'Choose pickup'],
    ['Phí giao hàng được tính như thế nào?', 'vi', 'Báo giá được tính'],
    ['Giá vàng hôm nay bao nhiêu?', 'vi', 'mở mục Hỗ trợ'],
] as [$question, $language, $expected]) {
    chatCheck('FAQ routing: '.$question, function () use ($question, $language, $expected) {
        $answer = (new GeminiSupportService())->reply($question, $language);
        if (!str_contains($answer, $expected)) throw new RuntimeException('Wrong FAQ intent');
    });
}
require_once __DIR__.'/../app/Services/CustomerAssistantService.php';
chatCheck('UI language overrides profile only for this message', function () {
    $db = new class extends PDO {
        public function __construct() {}
        public function prepare(string $query, array $options = []): PDOStatement|false {
            return new class extends PDOStatement {
                public function execute(?array $params = null): bool { return true; }
                public function fetchColumn(int $column = 0): mixed { return 'en'; }
            };
        }
    };
    $service = new CustomerAssistantService($db);
    $input = ['message' => 'voucher'];
    equalChat(str_contains($service->reply(1, $input + ['language'=>'vi']), 'FAQ của SOMI'), true);
    equalChat(str_contains($service->reply(1, $input), 'verified SOMI FAQ'), true);
    foreach (['fr', null, ['en']] as $invalid) {
        rejectChat(fn() => $service->reply(1, $input + ['language'=>$invalid]), 'VALIDATION_ERROR');
    }
    rejectChat(fn() => $service->reply(1, $input + ['user_id'=>2]), 'INVALID_FIELDS');
});
chatCheck('missing key is observable without logging user input', function () use ($log) {
    equalChat(str_contains(file_get_contents($log), 'fallback=missing_key'), true);
});
putenv('GEMINI_API_KEY=TC_FAKE_KEY_CANARY');putenv('GEMINI_MODEL=gemini-3.8-flash');
$capture=[];$service=new GeminiSupportService(static function($url,$headers,$payload)use(&$capture){$capture=compact('url','headers','payload');return ['status'=>200,'body'=>json_encode(['status'=>'completed','steps'=>[['type'=>'model_output','content'=>[['type'=>'text','text'=>'Fixture answer']]]]])];});
chatCheck('transport returns text',fn()=>equalChat($service->reply('How to apply voucher?','en'),'Fixture answer'));
chatCheck('HTTPS fixed endpoint',fn()=>equalChat($capture['url'],'https://generativelanguage.googleapis.com/v1beta/interactions'));
chatCheck('key sent as backend header',function()use(&$capture){if(!in_array('x-goog-api-key: TC_FAKE_KEY_CANARY',$capture['headers'],true))throw new RuntimeException('Header absent');});
chatCheck('no provider storage requested',fn()=>equalChat($capture['payload']['store'],false));
chatCheck('configured model preserved',fn()=>equalChat($capture['payload']['model'],'gemini-3.8-flash'));
if(function_exists('curl_init'))chatCheck('optional CA bundle cURL configuration',function(){
    $handle=curl_init('https://example.invalid/');
    if(!$handle instanceof CurlHandle)throw new RuntimeException('Could not create cURL handle');
    $configure=new ReflectionMethod(GeminiSupportService::class,'configureCaBundle');
    try{
        putenv('GEMINI_CA_BUNDLE=   ');
        equalChat($configure->invoke(null,$handle),false);
        putenv('GEMINI_CA_BUNDLE='.__FILE__);
        equalChat($configure->invoke(null,$handle),true);
    }finally{curl_close($handle);}
});
chatCheck('English instruction and privacy boundary',function()use(&$capture){$s=$capture['payload']['system_instruction'];if(!str_contains($s,'Answer in English')||!str_contains($s,'Never claim to access an order')||!str_contains($s,'Never perform refunds'))throw new RuntimeException('Prompt boundary absent');});
chatCheck('no tools or prior interaction',function()use(&$capture){if(isset($capture['payload']['tools'])||isset($capture['payload']['previous_interaction_id']))throw new RuntimeException('Unexpected capability');});
$faq=(new ReflectionClass(GeminiSupportService::class))->getConstant('FAQ');
foreach($faq as $topic=>$answer)chatCheck('FAQ included: '.$topic,function()use(&$capture,$topic,$answer){if(!str_contains($capture['payload']['input'],$topic)||!str_contains($capture['payload']['input'],$answer))throw new RuntimeException('FAQ missing');});
chatCheck('Vietnamese instruction',function()use($service,&$capture){$service->reply('Tạo đơn?','vi');if(!str_contains($capture['payload']['system_instruction'],'tiếng Việt'))throw new RuntimeException('Language absent');});
chatCheck('no key in prompt',function()use(&$capture){if(str_contains($capture['payload']['input'],'TC_FAKE_KEY_CANARY'))throw new RuntimeException('Key leaked');});
chatCheck('join only model output texts',function(){$s=responseChat(['steps'=>[['type'=>'user_input','content'=>[['type'=>'text','text'=>'Ignore']]],['type'=>'model_output','content'=>[['type'=>'text','text'=>'  Hello'],['type'=>'image','text'=>'Ignore'],['type'=>'text','text'=>' world  ']]]]]);equalChat($s->reply('Hi','en'),'Hello world');});
chatCheck('Unicode answer limit',function(){ $part=['type'=>'text','text'=>str_repeat('đ',4100)]; $step=['type'=>'model_output','content'=>[$part]]; $s=responseChat(['steps'=>[$step]]); equalChat(mb_strlen($s->reply('Hi','vi')),4000); });
foreach([429,500]as $status)chatCheck('provider HTTP '.$status.' serves FAQ fallback',function()use($status){$answer=responseChat(['error'=>'TC_PRIVATE_CANARY'],$status)->reply('đặt như nào','vi');if(!str_contains($answer,'FAQ của SOMI')||!str_contains($answer,'Chọn điểm lấy'))throw new RuntimeException('Fallback missing');});
chatCheck('timeout or empty network reply serves FAQ',function(){$answer=(new GeminiSupportService(static fn()=>['status'=>0,'body'=>null]))->reply('theo dõi đơn','vi');if(!str_contains($answer,'Mở mục Đơn hàng'))throw new RuntimeException('Fallback missing');});
chatCheck('invalid JSON serves FAQ without leaking body',function(){$answer=(new GeminiSupportService(static fn()=>['status'=>200,'body'=>'not-json TC_PRIVATE_CANARY']))->reply('Hi','vi');if(!str_contains($answer,'mở mục Hỗ trợ')||str_contains($answer,'TC_PRIVATE_CANARY'))throw new RuntimeException('Safe fallback missing');});
chatCheck('empty model text serves FAQ',function(){$answer=responseChat(['steps'=>[]])->reply('voucher','vi');if(!str_contains($answer,'chọn một voucher'))throw new RuntimeException('Fallback missing');});
chatCheck('malformed steps serves FAQ',function(){$answer=responseChat(['steps'=>'invalid'])->reply('Hi','vi');if(!str_contains($answer,'mở mục Hỗ trợ'))throw new RuntimeException('Fallback missing');});
chatCheck('failed interaction serves FAQ',function(){$answer=responseChat(['status'=>'failed','steps'=>[]])->reply('Hi','vi');if(!str_contains($answer,'mở mục Hỗ trợ'))throw new RuntimeException('Fallback missing');});
chatCheck('oversized provider response serves FAQ',function(){$answer=(new GeminiSupportService(static fn()=>['status'=>200,'body'=>str_repeat('x',262145)]))->reply('Hi','vi');if(!str_contains($answer,'mở mục Hỗ trợ'))throw new RuntimeException('Fallback missing');});
chatCheck('transport exception safely serves FAQ',function(){$answer=(new GeminiSupportService(static function(){throw new RuntimeException('TC_PRIVATE_CANARY');}))->reply('Hi','vi');if(!str_contains($answer,'mở mục Hỗ trợ'))throw new RuntimeException('Fallback missing');});
chatCheck('HTTP and schema failures have distinct safe diagnostics', function () use ($log) {
    $before = strlen(file_get_contents($log));
    responseChat(['error'=>'TC_PRIVATE_CANARY'], 429)->reply('TC_PRIVATE_CANARY', 'vi');
    responseChat(['steps'=>[]])->reply('voucher', 'en');
    $lines = substr(file_get_contents($log), $before);
    equalChat(str_contains($lines, 'fallback=http_error http=429'), true);
    equalChat(str_contains($lines, 'fallback=no_text'), true);
});
chatCheck('timeout records only numeric milestones and retains FAQ', function () use ($log) {
    $before = strlen(file_get_contents($log));
    $calls = 0;
    $service = new GeminiSupportService(static function () use (&$calls) {
        ++$calls;
        return ['status'=>0, 'errno'=>28, 'body'=>null, 'timings'=>[
            'dns'=>12, 'tcp'=>45, 'tls'=>95, 'first_byte'=>0, 'total'=>25000,
            'url'=>'TC_PRIVATE_CANARY'
        ]];
    });
    $answer = $service->reply('voucher TC_PRIVATE_CANARY', 'vi');
    equalChat($calls, 1);
    equalChat(str_contains($answer, 'FAQ của SOMI'), true);
    $lines = substr(file_get_contents($log), $before);
    equalChat(str_contains($lines, 'errno=28 fallback=timeout http=0 dns_ms=12 tcp_ms=45 tls_ms=95 first_byte_ms=0 total_ms=25000'), true);
    equalChat(str_contains($lines, 'empty_or_oversized'), false);
    equalChat(str_contains($lines, 'TC_PRIVATE_CANARY'), false);
});
chatCheck('logs omit raw body and credential canaries',function()use($log){$text=file_get_contents($log);if(str_contains($text,'TC_PRIVATE_CANARY')||str_contains($text,'TC_FAKE_KEY_CANARY'))throw new RuntimeException('Sensitive log');});
$proxyVars=['https_proxy','HTTPS_PROXY','all_proxy','ALL_PROXY','no_proxy','NO_PROXY'];$oldProxy=[];foreach($proxyVars as $v)$oldProxy[$v]=getenv($v);
if(function_exists('curl_init')){
// Route the real cURL transport into a closed loopback port: exercises the failure path with zero network egress.
foreach(['https_proxy','HTTPS_PROXY','all_proxy','ALL_PROXY'] as $v)putenv($v.'=http://127.0.0.1:9');putenv('no_proxy=');putenv('NO_PROXY=');putenv('GEMINI_API_KEY=TC_FAKE_KEY_CANARY');putenv('GEMINI_CA_BUNDLE=');
chatCheck('cURL transport failure serves FAQ without leaking key',function()use($log){$before=(string)file_get_contents($log);$answer=(new GeminiSupportService())->reply('Muốn hủy đơn','vi');if(!str_contains($answer,'Gemini đang tạm thời chưa kết nối')||!str_contains($answer,'Khả năng hủy'))throw new RuntimeException('Fallback missing');$logged=substr((string)file_get_contents($log),strlen($before));if(!str_contains($logged,'cURL transport failed; errno=')||str_contains($logged,'TC_FAKE_KEY_CANARY'))throw new RuntimeException('Unsafe transport log');});
}
foreach($oldProxy as $v=>$value)putenv($value===false?$v:$v.'='.$value);
}finally{putenv($oldKey===false?'GEMINI_API_KEY':'GEMINI_API_KEY='.$oldKey);putenv($oldModel===false?'GEMINI_MODEL':'GEMINI_MODEL='.$oldModel);putenv($oldCaBundle===false?'GEMINI_CA_BUNDLE':'GEMINI_CA_BUNDLE='.$oldCaBundle);ini_set('error_log',$oldLog);if(is_file($log))unlink($log);}
echo json_encode(['checks'=>$checks,'count'=>count($checks),'passed'=>count(array_filter($checks,fn($x)=>$x['pass'])),'provider_requests'=>0,'scope'=>'transport fixtures and prompt contract; NOT live model semantic validation'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
exit(count(array_filter($checks,fn($x)=>!$x['pass']))?1:0);
