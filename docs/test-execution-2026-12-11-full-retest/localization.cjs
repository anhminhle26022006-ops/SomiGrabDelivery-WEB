const fs=require('node:fs'),path=require('node:path'),cp=require('node:child_process'),{chromium}=require('playwright');
const out=path.resolve('outputs/full-retest-20261210/localization');fs.mkdirSync(out,{recursive:true});const php=path.resolve('tests/.runtime/php83/php.exe');const root=process.cwd();let rows=[];const languageRows=[],accessibility=[];
function render(role,view){let code;if(role==='admin')code="$_SERVER['REQUEST_URI']='/__admin-test';$_GET['view']=$argv[1];require 'tests/admin_render_fixture.php';";else code="$_SERVER['REQUEST_URI']='/__workspace-test';$_GET=['role'=>$argv[1],'view'=>$argv[2],'code'=>'QA-DONE'];require 'tests/workspace_render_fixture.php';";return cp.execFileSync(php,['-r',code,...(role==='admin'?[view]:[role,view])],{encoding:'utf8',windowsHide:true});}
const views=[['customer','dashboard'],['shipper','offers'],['admin','payments']];const html=new Map(views.map(([r,v])=>[r+'-'+v,render(r,v)]));
(async()=>{const browser=await chromium.launch({channel:'chrome',headless:true});try{
for(const [role,view] of views)for(const width of [1440])for(const state of ['empty']){
 const context=await browser.newContext({viewport:{width,height:1000}});const page=await context.newPage();let errors=[];page.on('pageerror',e=>errors.push(e.message));await page.addInitScript(()=>{if(!localStorage.getItem('somi-language'))localStorage.setItem('somi-language','vi')});
 await page.route('**/*',async route=>{const u=new URL(route.request().url());if(u.hostname!=='full-ui.test')return route.abort();if(u.pathname==='/')return route.fulfill({contentType:'text/html',body:html.get(role+'-'+view)});if(u.pathname.startsWith('/public/assets/')){const f=path.join(root,u.pathname.slice(1));return fs.existsSync(f)?route.fulfill({path:f}):route.fulfill({body:''});}
 if(state==='loading'){await new Promise(r=>setTimeout(r,3000));return route.abort().catch(()=>{});}if(state==='error')return route.fulfill({status:503,json:{code:'TEST_UNAVAILABLE',error:'Lỗi fixture kiểm thử'}});
 let body={items:[],totals:[],next_cursor:null,unread_count:0,profile:{user_id:'77',full_name:'Fixture',nationality_code:'VN',app_language:'vi',email_verified_at:'2026-12-01',phone_verified_at:'2026-12-01'},eligibility:{can_work:true,blockers:[]},delivery:null,availability:false,can_work:true,blockers:[],weather:null,counts:{},summary:{},order:{order_id:'1',order_code:'QA-DONE',status:'PENDING_PAYMENT'},eligible:false,review:null,shipper:null};
 if(u.pathname.includes('/shipper/dashboard'))body={current:{deliveries:0,returns:0,distance_km:'0',offers_decided:0,offers_accepted:0,acceptance_rate_percent:null},previous:{deliveries:0},rating:{average:null,count:0},deliveries_change_percent:null,reliability_score:'100'};
 return route.fulfill({json:body});});
 try{await page.goto('http://full-ui.test/?page='+role+'&view='+view+'&code=QA-DONE',{waitUntil:'domcontentloaded'});await page.waitForTimeout(200);
 const geometry=await page.evaluate(()=>({scroll:document.documentElement.scrollWidth,viewport:innerWidth}));const name=`${role}-${view}-${width}-${state}`;await page.screenshot({path:path.join(out,name+'.png'),fullPage:true});rows.push({role,view,width,state,pass:geometry.scroll<=geometry.viewport+1&&errors.length===0,geometry,js_errors:errors,screenshot:name+'.png'});
 if(width===1440&&state==='empty'){
  const fields=await page.locator('input:visible:not([type=hidden]),select:visible,textarea:visible').evaluateAll(els=>els.map(el=>({name:el.name,id:el.id,label:!!((el.labels&&el.labels.length)||el.getAttribute('aria-label')||el.getAttribute('aria-labelledby')),error_association:el.getAttribute('aria-describedby')})));
  let focused=[];await page.locator('body').click({position:{x:1,y:1}});for(let i=0;i<12;i++){await page.keyboard.press('Tab');focused.push(await page.evaluate(()=>({tag:document.activeElement.tagName,name:document.activeElement.getAttribute('name'),text:document.activeElement.textContent.slice(0,60)})));}accessibility.push({role,view,fields,focus_sequence:focused,pass:fields.every(x=>x.label)&&focused.some(x=>x.tag!=='BODY')});
  if(['dashboard','offers','payments'].includes(view)){
   for(const lang of ['en','vi']){const trigger=page.locator('[data-language-trigger]:visible,[data-locale-btn]:visible').first();if(await trigger.count()){await trigger.click();await page.locator(`[data-language-option="${lang}"]:visible,[data-set-lang="${lang}"]:visible`).first().click();await page.waitForTimeout(300);}let before=await page.locator('html').getAttribute('lang');await page.reload({waitUntil:'domcontentloaded'});await page.waitForTimeout(150);let after=await page.locator('html').getAttribute('lang');languageRows.push({role,view,language:lang,before,after,pass:before===lang&&after===lang});}
  }
 }
 console.log(name,rows.at(-1).pass?'PASS':'FAIL');
 }catch(e){rows.push({role,view,width,state,pass:false,error:e.message});}finally{await context.close();}
 fs.writeFileSync(path.join(out,'progress.json'),JSON.stringify({rows,languageRows,accessibility},null,2));
}
}finally{await browser.close();}
fs.writeFileSync(path.join(out,'summary.json'),JSON.stringify({responsive:{total:rows.length,passed:rows.filter(x=>x.pass).length,rows},localization:languageRows,accessibility,scope:'Actual templates/CSS/JS; synthetic API responses; accessibility automated labels/tab only, no screen-reader verification'},null,2));
})().catch(e=>{console.error(e);process.exitCode=1});
