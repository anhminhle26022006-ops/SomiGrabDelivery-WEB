// Real customer template and JS, intercepted HTTP only. UTC catches accidental use of browser time.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs'), path=require('node:path'), cp=require('node:child_process');

(async()=>{
 const out=process.env.SOMI_QA_UI_OUTPUT||'artifacts/qa-ui';
 fs.mkdirSync(out,{recursive:true});
 const html=cp.execFileSync(process.env.SOMI_TEST_PHP||'tests/.runtime/php83/php.exe',
  ['-r',"$_SERVER['REQUEST_URI']='/__workspace-test';$_GET=['role'=>'customer','view'=>'order','id'=>'1'];require 'tests/workspace_render_fixture.php';"],
  {encoding:'utf8',windowsHide:true});
 const browser=await chromium.launch(process.env.SOMI_BROWSER_CHANNEL==='bundled'?{}:{channel:'chrome'});
 const results=[];
 try{
  for(const language of ['vi','en'])for(const currency of ['VND','USD']){
   const context=await browser.newContext({timezoneId:'UTC',viewport:{width:390,height:844}});
   const page=await context.newPage();
   const errors=[];
   page.on('pageerror',e=>errors.push(e.message));
   await page.addInitScript(lang=>localStorage.setItem('somi-language',lang),language);
   const minor=currency==='USD'?'2456':'24560';
   const snapshot={currency_code:currency,context:{distance_km:'4.000'},parcel:{weight_kg:'2.000'},
    schedule:{mode:'later',at:'2030-01-02T18:05:00Z'},
    components:{base_fee_minor:minor,total_charge_minor:minor,time_multiplier:'1.0000',weather_multiplier:'1.0000'},
    cancellation_fees:{PENDING_PAYMENT:'0'}};
   const order={order_id:'1',order_code:'QA-SCHEDULE',status:'PENDING_PAYMENT',currency_code:currency,
    total_charge_minor:minor,pickup_address:'Fixture A',delivery_address:'Fixture B',sender_name:'A',receiver_name:'B',
    distance_km:'4.000',estimated_weight_kg:'2.000',pricing_snapshot:snapshot,status_history:[]};
   await page.route('**/*',route=>{
    const url=new URL(route.request().url());
    if(url.origin!=='http://qa-ui.test')return route.abort();
    if(url.pathname==='/')return route.fulfill({contentType:'text/html',body:html});
    if(url.pathname.startsWith('/public/assets/')){
     const file=url.pathname.slice(1);
     return fs.existsSync(file)?route.fulfill({path:file}):route.fulfill({body:''});
    }
    if(url.pathname.endsWith('/orders.php'))return route.fulfill({json:{order}});
    return route.fulfill({json:{items:[],unread_count:0}});
   });
   await page.goto('http://qa-ui.test/?page=customer&view=order&id=1');
   const note=page.locator('.c-schedule-note').first();
   await note.waitFor({timeout:5000});
   const stamp=await note.innerText();
   assert.match(stamp,/\b0?1:05\b/);
   assert.match(stamp,/\b0?3\/0?1\/2030\b/);
   assert.ok(stamp.includes('UTC+7'));
   const price=await page.evaluate(({language,currency})=>new Intl.NumberFormat(
    language==='vi'?'vi-VN':'en-US',{style:'currency',currency}).format(currency==='USD'?24.56:24560),{language,currency});
   const text=await page.locator('[data-customer-server]').innerText();
   assert.ok(text.replace(/\s/g,'').includes(price.replace(/\s/g,'')),price+' missing');
   assert.deepEqual(errors,[]);
   results.push({language,currency,minor,price,stamp});
   await context.close();
  }
 }finally{await browser.close();}
 fs.writeFileSync(path.join(out,'order-display.json'),JSON.stringify(results,null,2));
 console.log('TC-FULL-020 / TC-FULL-023',results.length,'PASS');
})().catch(e=>{console.error(e);process.exitCode=1;});
