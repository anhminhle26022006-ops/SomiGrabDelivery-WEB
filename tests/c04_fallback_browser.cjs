// TC-C-018..023: HTTP trace and real chat page while Gemini is unavailable (CR-C04-01, option A).
// Isolated schema and fake keys only. No Gemini request, no Render, no application table writes.
const fs=require('node:fs'),path=require('node:path'),cp=require('node:child_process'),net=require('node:net');
const {chromium}=require('playwright');
const ROOT=path.resolve(__dirname,'..'),PHP=process.env.SOMI_TEST_PHP||'php';
const OUT=path.resolve(process.env.SOMI_C04_OUTPUT||path.join(ROOT,'artifacts/c04-fallback'));
const ENV={...process.env,SOMI_HTTP_TEST:'1',GEMINI_API_KEY:'',RESEND_API_KEY:''};
const FAKE='TC_QA_FAKE_KEY',CANARY='TC_PRIVATE_CANARY',QA='/__qa/assistant',REAL='/public/api/customer/assistant.php';
const QUESTION='Làm sao để dùng voucher?',NOTICE='Gemini đang tạm thời chưa kết nối.',FAQ='chọn một voucher đang hiển thị trong danh sách ưu đãi đủ điều kiện';
const CASES=[
 {id:'TC-C-018',title:'Thiếu API key',endpoint:REAL,calls:0},
 {id:'TC-C-019',title:'Thiếu cURL',endpoint:REAL,calls:0,noCurl:true},
 {id:'TC-C-020',title:'Timeout',endpoint:QA,mode:'timeout',calls:1},
 {id:'TC-C-021',title:'Provider 429',endpoint:QA,mode:'429',calls:1},
 {id:'TC-C-022',title:'JSON hỏng',endpoint:QA,mode:'json',calls:1},
 {id:'TC-C-023',title:'Không có nội dung',endpoint:QA,mode:'empty',calls:1},
];
const freePort=()=>new Promise((ok,no)=>{const s=net.createServer();s.on('error',no);s.listen(0,'127.0.0.1',()=>{const p=s.address().port;s.close(()=>ok(p));});});
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
(async()=>{
 fs.mkdirSync(path.join(OUT,'screenshots'),{recursive:true});
 const php=(...a)=>cp.execFileSync(PHP,a,{cwd:ROOT,env:ENV,encoding:'utf8'});
 const fixture=JSON.parse(php('tests/module_http_fixture.php','init'));ENV.SOMI_HTTP_TEST_SCHEMA=fixture.schema;
 const cli=(...a)=>php('tests/module_http_fixture.php',...a),snap=()=>JSON.parse(cli('qa-snapshot'));
 const servers=[],results=[];let browser,cleaned=false;
 const start=async(flags,env)=>{
  const port=await freePort(),log=fs.openSync(path.join(OUT,flags.length?'server-no-curl.log':'server.log'),'w');
  const child=cp.spawn(PHP,[...flags,'-d','session.save_path='+fixture.session_directory,'-S','127.0.0.1:'+port,'tests/module_http_fixture.php'],{cwd:ROOT,env:{...ENV,...env,SOMI_APP_URL:'http://127.0.0.1:'+port,APP_URL:'http://127.0.0.1:'+port},stdio:['ignore',log,log]});
  servers.push(child);const base='http://127.0.0.1:'+port;
  for(let i=0;i<80;i++){try{if((await fetch(base+'/health')).ok)return base;}catch{}await sleep(100);}
  throw new Error('Fixture server failed to start');
 };
 try{
  const NO_CURL=['-d','disable_functions=curl_init'];
  const normal=await start([],{}),noCurl=await start(NO_CURL,{GEMINI_API_KEY:FAKE});
  const curlMissing=php(...NO_CURL,'-r','echo function_exists("curl_init")?"present":"missing";');
  browser=await chromium.launch({headless:true,...(process.env.SOMI_BROWSER_CHANNEL==='bundled'?{}:{channel:process.env.SOMI_BROWSER_CHANNEL||'chrome'})});
  for(const c of CASES){
   const r={case_id:c.id,title:c.title,started_utc:new Date().toISOString(),endpoint:c.endpoint,checks:[],http:[],page_errors:[]};results.push(r);
   const check=(name,pass,extra={})=>r.checks.push({name,pass:Boolean(pass),...extra});
   const context=await browser.newContext({viewport:{width:1440,height:1000},locale:'vi-VN'});
   try{
    cli('qa-reset');if(c.mode)cli('qa-config',JSON.stringify({model_mode:c.mode}));
    if(c.noCurl)check('PHP process has no curl_init',curlMissing==='missing',{actual:curlMissing});
    const before=snap(),base=c.noCurl?noCurl:normal,page=await context.newPage();
    await page.addInitScript(()=>localStorage.setItem('somi-language','vi'));page.on('pageerror',e=>r.page_errors.push(e.message));
    await page.route('**/*',async route=>{
     const u=new URL(route.request().url());if(u.hostname!=='c04.test')return route.abort();
     if(u.pathname==='/')return route.fulfill({contentType:'text/html',body:php('-r',"$_SERVER['REQUEST_URI']='/__workspace-test';parse_str($argv[1],$_GET);$_GET['role']='customer';require 'tests/workspace_render_fixture.php';",u.search.slice(1))});
     if(u.pathname.startsWith('/public/assets/')){const f=path.join(ROOT,u.pathname);return fs.existsSync(f)?route.fulfill({path:f}):route.fulfill({body:''});}
     if(u.pathname===REAL){ // Forward the page's own request to the isolated PHP backend and return its reply unchanged.
      const started=Date.now(),reply=await fetch(base+c.endpoint,{method:'POST',headers:{'Content-Type':'application/json',Origin:base,Cookie:'PHPSESSID='+fixture.sessions.a},body:route.request().postData()});
      const body=await reply.text();r.http.push({method:'POST',endpoint:c.endpoint,request:route.request().postDataJSON(),status:reply.status,body:JSON.parse(body),ms:Date.now()-started});
      await sleep(250);return route.fulfill({status:reply.status,contentType:'application/json',body});
     }
     return route.fulfill({json:{items:[]}});
    });
    await page.goto('http://c04.test/?page=customer&view=assistant');const send=page.locator('[data-send]'),bubbles=page.locator('.ca-bot .ca-bubble');
    const ask=async()=>{await page.locator('#ca-message').fill(QUESTION);await send.click();const locked=await send.isDisabled();await page.waitForFunction(()=>!document.querySelector('[data-send]').disabled);return locked;};
    const locked=await ask(),text=await bubbles.last().innerText();
    check('HTTP 200 from backend',r.http[0]?.status===200,{actual:r.http[0]?.status});
    check('UI shows Gemini unavailable notice',text.startsWith(NOTICE));
    check('UI shows approved FAQ answer',text.includes('FAQ của SOMI')&&text.includes(FAQ));
    check('UI shows exactly what backend returned',text===r.http[0]?.body.answer);
    check('Send button locked while waiting',locked);check('Send button enabled again',await send.isEnabled());
    check('No error status left on page',(await page.locator('[data-status]').innerText())==='');
    for(const [name,width,height] of [['desktop',1440,1000],['mobile',390,844]]){await page.setViewportSize({width,height});await page.screenshot({path:path.join(OUT,'screenshots',`${c.id}-${name}.png`)});}
    await ask();check('Second question can be sent',r.http.length===2&&r.http[1].status===200);
    const after=snap(),calls=after.qa_provider_calls.length-before.qa_provider_calls.length;
    check('Injected transport calls',calls===c.calls*2,{expected:c.calls*2,actual:calls});
    check('No business data mutation in fixture snapshot',Object.keys(before).every(k=>k==='qa_provider_calls'||JSON.stringify(before[k])===JSON.stringify(after[k])));
    const exposed=JSON.stringify(r.http)+await page.content();check('No key or provider body exposed',!exposed.includes(FAKE)&&!exposed.includes(CANARY));
    check('No browser JavaScript errors',r.page_errors.length===0);
   }catch(e){r.error=String(e.message||e);}
   finally{await context.close();}
   r.status=!r.error&&r.checks.length>0&&r.checks.every(x=>x.pass)?'PASS':'FAIL';r.finished_utc=new Date().toISOString();
   console.log(r.case_id,r.status,r.error||r.checks.filter(x=>!x.pass).map(x=>x.name).join('; '));
  }
 }finally{
  if(browser)await browser.close();
  for(const s of servers){if(s.exitCode===null){const closed=new Promise(d=>s.once('exit',d));s.kill();await closed;}}
  cleaned=cli('cleanup').includes('CLEANED');
  const passed=results.filter(r=>r.status==='PASS').length;
  const summary={commit:cp.execFileSync('git',['rev-parse','HEAD'],{cwd:ROOT,encoding:'utf8'}).trim(),php:php('-r','echo PHP_VERSION;'),total:CASES.length,passed,fixture_schema_cleaned:cleaned,live_provider_calls:0,
   scope:'Real chat page, JavaScript, CustomerAssistantService and GeminiSupportService. TC-C-018/019 use the production endpoint; TC-C-020..023 inject a transport in the isolated QA endpoint. The browser request is forwarded to the isolated PHP server by the test. No live Gemini.',cases:results};
  fs.writeFileSync(path.join(OUT,'c04-fallback.json'),JSON.stringify(summary,null,2));
  console.log(JSON.stringify({total:summary.total,passed,fixture_schema_cleaned:cleaned}));process.exitCode=passed===CASES.length&&cleaned?0:1;
 }
})().catch(e=>{console.error(e);process.exitCode=1;});
