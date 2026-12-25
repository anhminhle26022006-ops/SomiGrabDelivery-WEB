const fs=require('node:fs'),cp=require('node:child_process'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch(process.env.SOMI_BROWSER_CHANNEL==='bundled'?{}:{channel:'chrome'});
 try{
 const page=await browser.newPage();
 page.setDefaultTimeout(22000);
 page.on('pageerror',e=>console.log(e.message));
 const fixture=fs.readFileSync('tests/person1_browser.cjs','utf8');
 const mock=fixture.split('Page.addScriptToEvaluateOnNewDocument\',{source:`')[1].split('`});')[0];
 await page.addInitScript({content:mock.replace("const snapshot={currency_code:'VND'", "const snapshot={currency_code:localStorage.getItem('somi-currency')||'VND'").replace("address_detail:'Test address'","address_detail:'Test address',latitude:10.77,longitude:106.7")+`
 const regular=window.fetch;
 window.fetch=(path,opts)=>String(path).includes('/weather.php')?
 new Promise((_,reject)=>opts.signal.addEventListener('abort',()=>{window.weatherAborted=true;reject(new DOMException('Timeout','AbortError'))})):regular(path,opts);`});
 await page.route('**/*',route=>{
 const url=new URL(route.request().url());
 if(url.hostname!=='fixture.test')return route.abort();
 if(url.pathname==='/')return route.fulfill({contentType:'text/html',body:cp.execFileSync(process.env.SOMI_TEST_PHP||'php',['-r',"$_SERVER['REQUEST_URI']='/__workspace-test';$_GET['view']=$argv[1];require 'tests/workspace_render_fixture.php';",url.searchParams.get('view')],{encoding:'utf8'})});
 const f=url.pathname.slice(1);
 return f.startsWith('public/assets/')&&fs.existsSync(f)?route.fulfill({path:f}):route.abort();
 });
 await page.goto('https://fixture.test/?page=customer&view=dashboard');
 console.log(await page.evaluate(()=>[!!document.querySelector('[data-workspace-weather]'),!!document.querySelector('[data-create-form]'),fixtureRequests.map(x=>x.path)]));
 await page.waitForFunction(()=>window.weatherAborted);
 await page.getByText(/Chưa tải được thời tiết|Weather could not be loaded/).first().waitFor();
 console.log('Weather aborted, fallback visible');
 for(const [language,currency] of [['vi','VND'],['vi','USD'],['en','USD'],['en','VND']]){
 await page.evaluate(([lang,code])=>{
   sessionStorage.clear();
   localStorage.setItem('somi-language',lang);
   localStorage.setItem('somi-currency',code);
 },[language,currency]);
 await page.setViewportSize({width:language==='vi'?390:1440,height:900});
 await page.goto('https://fixture.test/?page=customer&view=create');
 await page.waitForFunction(()=>document.querySelector('[data-customer-server]')?.dataset.loaded==='true');
 const fill=fixture.split('await evaluate(`').find(s=>s.startsWith("(()=>{const f=document.querySelector('[data-create-form]')")).split('`')[0];
 await page.evaluate(fill.replace('f.requestSubmit();f.requestSubmit();f.requestSubmit();',''));
 for(let i=0;i<3;i++){await page.evaluate(()=>document.querySelector('[data-create-form]').requestSubmit());await page.waitForTimeout(400)}
 console.log(await page.evaluate(()=>document.body.innerText.slice(-450)));
 await page.waitForFunction(()=>fixtureRequests.some(r=>r.path.includes('quotes.php')));
 await page.locator('[data-confirm]').first().waitFor();
 assert(await page.evaluate(()=>fixtureRequests.some(r=>r.path.includes('quotes.php')&&JSON.parse(r.body).parcel.weight_kg==='2.000')));
 console.log('TC-FULL-068 quote 2.000 kg, confirmation visible (mock API)');
 const warning=page.locator('[data-usd-warning]');
 assert.equal(await warning.count(),1);
 assert.equal(await warning.isVisible(),currency==='USD');
 if(currency==='USD'){
   assert.match(await warning.innerText(),language==='vi'?/SePay chỉ nhận VND/:/SePay only accepts VND/);
   assert(await warning.evaluate(el=>el.scrollWidth<=el.clientWidth));
 }
 assert.equal(await page.evaluate(()=>fixtureRequests.filter(r=>r.path.includes('orders.php')&&r.method==='POST').length),0);
 await page.locator('[data-prev]').click();
 assert.equal(await warning.isVisible(),false);
 console.log('Quote warning passed',language,currency);
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});

