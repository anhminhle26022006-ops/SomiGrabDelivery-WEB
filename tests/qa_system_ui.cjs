// Whole-screen smoke. Network is intercepted; all provider calls are blocked.
const fs=require('node:fs'),path=require('node:path'),cp=require('node:child_process');
const {chromium}=require('playwright');
const out=process.env.SOMI_AUDIT_OUTPUT||'artifacts/system-ui';fs.mkdirSync(out,{recursive:true});
const groups={public:['home','how','customers','shippers','pricing','auth','reset-password'],customer:['dashboard','create','orders','order','payment','matching','tracking','review','report','reports','chat','assistant','notifications','account','addresses'],shipper:['dashboard','account','offers','active','history','earnings','notifications','support'],admin:['index','users','customers','shippers','orders','payments','bank-accounts','complaints','reviews','categories','policies','nationality','notifications','audit-logs','operations','promotions']};
const php=process.env.SOMI_TEST_PHP||'php';
const profile={user_id:'77',full_name:'QA Fixture User',email:'qa@example.invalid',phone:'0900000077',app_language:'vi',nationality_code:'VN',account_status:'ACTIVE',verification_status:'APPROVED',vehicle_type:'Xe máy',vehicle_registration:'TEST-077'};
const snapshot={currency_code:'VND',context:{distance_km:'4.000'},parcel:{weight_kg:'2.000'},components:{base_fee_minor:'20000',total_charge_minor:'24000',time_multiplier:'1.0000',weather_multiplier:'1.0000'},cancellation_fees:{PENDING_PAYMENT:'0'}};
const order={order_id:'1',order_code:'QA-SYSTEM-1',customer_id:'77',status:'PENDING_PAYMENT',currency_code:'VND',total_charge_minor:'24000',created_at:'2026-12-03T03:00:00Z',pickup_address:'Địa chỉ thử A',delivery_address:'Địa chỉ thử B',sender_name:'QA Sender',sender_phone:'0900000001',receiver_name:'QA Receiver',receiver_phone:'0900000002',distance_km:'4.000',estimated_weight_kg:'2.000',pricing_snapshot:snapshot,status_history:[]};
function payload(url){
 const p=url.pathname,s=url.searchParams;
 const empty={items:[],next_before_id:null,unread_count:0,counts:{},bank_account:null,summary:{},totals:[],days:[],balances:[],entries:[]};
 if(p.endsWith('/profile.php'))return {profile};
 if(p.endsWith('/weather.php'))return {weather:{weather_code:0,temperature_c:28}};
 if(p.endsWith('/dashboard.php'))return {range:'today',current:{deliveries:0,acceptance_rate_percent:null},rating:{average:null,count:0},delivery_seconds:0,deliveries_change_percent:null};
 if(p.endsWith('/deliveries.php'))return {...empty,delivery:null};
 if(p.endsWith('/orders.php')&&(s.has('id')||s.has('code')))return {order};
 if(p.endsWith('/reviews.php')&&!p.includes('/admin/'))return {order:{...order,status:'DELIVERED'},shipper:{user_id:'3',name:'QA Shipper',rating_average:null,rating_count:0},eligible:true,review:null};
 if(p.endsWith('/payments.php')&&!p.includes('/admin/'))return {payment:null};
 if(p.endsWith('/parcel-categories.php'))return {items:[{category_id:'1',name_vi:'Tài liệu',name_en:'Documents',restriction_type:'ALLOWED'}]};
 if(p.endsWith('/console.php')){
  if(s.get('section')==='overview')return {stats:{accounts:0,orders:0,active_orders:0,pending_shippers:0,open_tickets:0,failed_jobs:0},days:[],collected:[],recent_orders:[],recent_audit:[]};
  if(s.get('section')==='policies')return {...empty,policies:[],pricing:[],categories:[]};
  return empty;
 }
 if(p.endsWith('/assistant.php'))return {answer:'Phản hồi giả lập cho kiểm thử UI.'};
 return empty;
}
function html(role,view){
 if(role==='public')return cp.execFileSync(php,['-r',"$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_GET['page']=$argv[1];require 'index.php';",view],{encoding:'utf8',windowsHide:true});
 if(role==='admin')return cp.execFileSync(php,['-r',"$_SERVER['REQUEST_URI']='/__admin-test';$_GET['view']=$argv[1];require 'tests/admin_render_fixture.php';",view],{encoding:'utf8',windowsHide:true});
 return cp.execFileSync(php,['-r',"$_SERVER['REQUEST_URI']='/__workspace-test';$_GET=['role'=>$argv[1],'view'=>$argv[2],'id'=>'1','code'=>'QA-SYSTEM-1'];require 'tests/workspace_render_fixture.php';",role,view],{encoding:'utf8',windowsHide:true});
}
(async()=>{const rows=[],browser=await chromium.launch({...(process.env.SOMI_BROWSER_CHANNEL==='bundled'?{}:{channel:'chrome'}),headless:true});
try{for(const [role,views] of Object.entries(groups))for(const view of views){
 const body=html(role,view);
 for(const language of ['vi','en'])for(const width of [390,1440]){
 const id=`${role}-${view}-${language}-${width}`,context=await browser.newContext({viewport:{width,height:1000},locale:language==='vi'?'vi-VN':'en-US'}),page=await context.newPage(),errors=[],calls=[];page.on('pageerror',e=>errors.push(e.message));
 await page.addInitScript(lang=>localStorage.setItem('somi-language',lang),language);
 await page.route('**/*',async route=>{const u=new URL(route.request().url());if(u.hostname!=='system-fixture.test')return route.abort();
  if(u.pathname==='/')return route.fulfill({contentType:'text/html',body});
  if(u.pathname.startsWith('/public/api/')){calls.push({path:u.pathname,method:route.request().method()});return route.fulfill({json:payload(u)});}
  const filename=path.resolve('.','.'+decodeURIComponent(u.pathname));if(filename.startsWith(path.resolve('public')+path.sep)&&fs.existsSync(filename)&&fs.statSync(filename).isFile())return route.fulfill({path:filename});
  return route.fulfill({status:404,body:''});
 });
 let row={id,role,view,language,width,group:(role==='customer'&&['assistant','review'].includes(view))||(role==='admin'&&['promotions','reviews'].includes(view))?'ADDITION_OR_UPGRADE':'BASELINE',scope:'Screen smoke with actual PHP/JS/CSS and explicit mock API. Empty lists and a seeded order; not full business flow/E2E.',calls,errors};
 try{
  await page.goto(`http://system-fixture.test/?page=${role==='public'?view:role}&view=${view}&id=1&code=QA-SYSTEM-1`,{waitUntil:'load'});await page.waitForTimeout(350);
  const text=await page.locator('body').innerText();const geometry=await page.evaluate(()=>({scroll:document.documentElement.scrollWidth,viewport:innerWidth}));
  const loading=await page.locator('[data-admin-content][aria-busy="true"]').count();
  const failedUI=/Cannot read properties|Fatal error:|Undefined variable|Warning: require/.test(text);
  row={...row,geometry,body_text_length:text.length,loading:!!loading,status:errors.length||failedUI||text.length<50||loading?'Fail':geometry.scroll>width+1?'Fail':'Pass',screenshot:id+'.png'};
  await page.screenshot({path:path.join(out,row.screenshot),fullPage:true});
 }catch(e){row.status='Fail';row.error=e.message;}
 rows.push(row);await context.close();console.log(id,row.status);
 }
}}finally{await browser.close();}
fs.writeFileSync(path.join(out,'summary.json'),JSON.stringify({checks:rows,total:rows.length,passed:rows.filter(x=>x.status==='Pass').length,scope:'UI smoke only; screenshots do not prove backend or external-provider acceptance',live_provider_calls:0},null,2));process.exitCode=rows.some(x=>x.status==='Fail')?1:0;
})().catch(e=>{console.error(e);process.exitCode=1});
