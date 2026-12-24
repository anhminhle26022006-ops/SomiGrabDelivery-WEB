const fs=require('node:fs'),path=require('node:path'),cp=require('node:child_process');const {chromium}=require('playwright');
(async()=>{const out=process.env.SOMI_QA_UI_OUTPUT||'artifacts/qa-ui';fs.mkdirSync(out,{recursive:true});const browser=await chromium.launch({...(process.env.SOMI_BROWSER_CHANNEL==='bundled'?{}:{channel:'chrome'}),headless:true});const rows=[];
try{for(const module of ['Voucher','Rating','Chatbot'])for(const language of ['vi','en'])for(const width of [390,1440])for(const state of ['empty','loading','error','success']){
 const context=await browser.newContext({viewport:{width,height:width===390?844:1000},locale:language==='en'?'en-US':'vi-VN'});const page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));await page.addInitScript(lang=>localStorage.setItem('somi-language',lang),language);let apiStarted=false;
 const rootSelector=module==='Voucher'?'[data-promotions-root]':module==='Rating'?'[data-review]':'[data-assistant]';
 try{
 await page.route('**/*',async route=>{const url=new URL(route.request().url());if(url.hostname!=='qa-ui.test')return route.abort();
 if(url.pathname==='/'){
  const php=process.env.SOMI_TEST_PHP||'tests/.runtime/php83/php.exe';let body;
  if(module==='Voucher')body=cp.execFileSync(php,['-r',"$_SERVER['REQUEST_URI']='/__admin-test';$_GET['view']='promotions';require 'tests/admin_render_fixture.php';"],{encoding:'utf8',windowsHide:true});
  else body=cp.execFileSync(php,['-r',"$_SERVER['REQUEST_URI']='/__workspace-test';$_GET=['role'=>'customer','view'=>$argv[1],'code'=>'QA-DONE'];require 'tests/workspace_render_fixture.php';",module==='Rating'?'review':'assistant'],{encoding:'utf8',windowsHide:true});
  return route.fulfill({contentType:'text/html',body});
 }
 if(url.pathname.startsWith('/public/assets/')){const file=url.pathname.slice(1);return fs.existsSync(file)?route.fulfill({path:file}):route.fulfill({body:''});}
 const relevant=module==='Voucher'?url.pathname.endsWith('/admin/vouchers.php'):module==='Rating'?url.pathname.endsWith('/reviews.php'):url.pathname.endsWith('/assistant.php');
 if(relevant){apiStarted=true;if(state==='loading'){await new Promise(r=>setTimeout(r,30000));return route.abort().catch(()=>{});}
 if(state==='error')return route.fulfill({status:503,json:{code:'SERVICE_UNAVAILABLE',error:language==='en'?'Fixture test error':'Lỗi kiểm thử'}});
 if(module==='Voucher')return route.fulfill({json:{items:state==='empty'?[]:[{voucher_id:'1',code:'QA_FIXED',title:'Fixture',currency_code:'VND',discount_type:'FIXED',discount_value:'10000',min_order_minor:'0',max_discount_minor:null,usage_limit:null,per_customer_limit:1,starts_at:'2026-12-01T00:00:00Z',ends_at:'2026-12-31T00:00:00Z',active:true,total_used:0}]}});
 if(module==='Rating')return route.fulfill({json:{order:{order_id:'1',order_code:'QA-DONE',status:state==='empty'?'PENDING_PAYMENT':'DELIVERED'},shipper:state==='empty'?null:{user_id:'4',name:'Fixture Shipper',rating_average:null,rating_count:0},eligible:state!=='empty',review:null}});
 return route.fulfill({json:{answer:language==='en'?'Fixture reply':'Câu trả lời kiểm thử'}});
 }
 return route.fulfill({json:{items:[],unread_count:0}});
 });
 await page.goto('http://qa-ui.test/?page=customer&view='+ (module==='Rating'?'review&code=QA-DONE':module==='Chatbot'?'assistant':'promotions'),{waitUntil:'domcontentloaded'});await page.locator(rootSelector).waitFor();
 if(module==='Chatbot'&&state!=='empty'){await page.locator('#ca-message').fill('Fixture question');await page.locator('[data-send]').click();}
 if(module==='Voucher')await page.locator(state==='loading'?'.promo-loading':state==='error'?'.promo-error':'.promo-hero').waitFor();
 if(module==='Rating'&&state==='success')await page.locator('[data-star="5"]').waitFor();
 if(module==='Chatbot'&&state!=='empty'&&state!=='loading')await page.waitForFunction(()=>!document.querySelector('[data-send]').disabled);
 await page.waitForTimeout(300);const root=page.locator(rootSelector);const text=await root.innerText();const geometry=await page.evaluate(()=>({scroll:document.documentElement.scrollWidth,viewport:innerWidth}));
 const controls=root.locator('button:visible:enabled,input:visible:enabled,textarea:visible:enabled,a[href]:visible');
 const count=await controls.count();
 let keyboard=null,hit=null;
 if(count){
  const first=controls.first();
  // A sticky header can cover a control that is inside the viewport after sending a message.
  await first.evaluate(el=>el.scrollIntoView({block:'center',inline:'nearest',behavior:'instant'}));
  await first.click({trial:true,timeout:3000});
  hit=await first.evaluate(el=>{
   const r=el.getBoundingClientRect();
   return el.contains(document.elementFromPoint(r.left+r.width/2,r.top+r.height/2));
  });
  await first.focus();
  await page.keyboard.press('Shift+Tab');
  await page.keyboard.press('Tab');
  keyboard=await first.evaluate(el=>el===document.activeElement);
 }
 const focus=!count||(hit&&keyboard);
 await page.setViewportSize({width:768,height:1024});
 await page.evaluate(()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(()=>done()))));
 const tablet=await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1);
 await page.setViewportSize({width,height:width===390?844:1000});
 const filename=`${module}-${language}-${width}-${state}.png`;await page.screenshot({path:path.join(out,filename),fullPage:true});
 let localeOk=module==='Voucher'?!(language==='en'&&/ưu đãi|Đang tải|Tạo voucher|Mã giảm/.test(text)):(await page.locator('html').getAttribute('lang')).startsWith(language);
 let languageRoundTrip=null;
 if(module==='Chatbot'&&state==='empty'){
  const draft=page.locator('#ca-message');
  await draft.fill('QA draft 072');
  languageRoundTrip=[];
  for(const target of [language==='en'?'vi':'en',language]){
   await page.evaluate(value=>window.dispatchEvent(new StorageEvent('storage',{key:'somi-language',newValue:value})),target);
   await page.waitForFunction(lang=>document.documentElement.lang.startsWith(lang),target,{timeout:3000});
   await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve()))));
   const retained=await draft.inputValue()==='QA draft 072';
   const fits=await page.evaluate(lang=>localStorage.getItem('somi-language')===lang&&document.documentElement.scrollWidth<=innerWidth+1,target);
   languageRoundTrip.push({target,retained,fits});
  }
 }
 const pass=(!languageRoundTrip||languageRoundTrip.every(r=>r.retained&&r.fits))&&geometry.scroll<=geometry.viewport+1&&errors.length===0&&focus&&tablet&&localeOk;
 rows.push({module,language,width,state,pass,geometry,focus,keyboard,hit,count,tablet,languageRoundTrip,locale_ok:localeOk,js_errors:errors,screenshot:filename,api_started:apiStarted});
 }catch(e){rows.push({module,language,width,state,pass:false,error:e.message,js_errors:errors});}
 finally{await context.close();}
 console.log(module,language,width,state,rows.at(-1).pass?'PASS':'FAIL');
}
}finally{await browser.close();}
const result={case_id:'TC-Q-009',status:rows.every(x=>x.pass)?'PASS':'FAIL',combinations:rows,total:rows.length,passed:rows.filter(x=>x.pass).length,scope:'actual templates/JS/CSS and mocked API, 3 modules x2 languages x2 viewports x4 states, visual review still pending',provider_requests:0};fs.writeFileSync(path.join(out,'summary.json'),JSON.stringify(result,null,2));process.exitCode=result.status==='PASS'?0:1;
})().catch(e=>{console.error(e);process.exitCode=1});
