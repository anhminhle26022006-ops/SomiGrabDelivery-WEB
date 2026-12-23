'use strict';
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const read = file => readFileSync(file,'utf8');
const render = file => execFileSync(process.env.SOMI_TEST_PHP || 'php',
  ['-r', 'function e($str){return htmlspecialchars($str, ENT_QUOTES);} $shipperPage="history"; require $argv[1];',file],
  {encoding:'utf8'});
async function exercise(page) {
  const origin = 'http://exp03.test';
  const auth = render('app/Views/shared/auth.php');
  const history = render('app/Views/shipper/pages/history.php');
  const popup = read('app/Views/shipper/index.php').match(/<section id="shipperNotificationPopup"[\s\S]*?<\/section>/)[0];
  const notices = [{notification_id:88,order_id:123,title_vi:'QA 123',title_en:'QA 123',
    message_vi:'Test',message_en:'Test',created_at:'2026-12-11T00:00:00Z'}];
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', async route => {
    const url = new URL(route.request().url());
    if (url.origin !== origin) return route.abort();
    if (url.pathname.endsWith('/interactions.php')) {
      return route.fulfill({json:{items:notices,unread_count:1,next_cursor:null}});
    }
    if (url.pathname.startsWith('/js/')) {
      const name=url.pathname.slice(4);
      if (!['app','shipper-notifications','shipper-active'].includes(name)) return route.abort();
      return route.fulfill({contentType:'application/javascript',body:read('public/assets/js/'+name+'.js')});
    }
    const login=url.searchParams.get('page')==='auth';
    const body=login ? auth+'<script src="/js/app"></script>' :
      '<button id="bellBtn">Notifications</button>'+popup+history+
      '<script src="/js/shipper-notifications"></script><script src="/js/shipper-active"></script>';
    return route.fulfill({contentType:'text/html; charset=utf-8',body:'<!doctype html><html lang="en"><body data-page="'+(login?'auth':'shipper')+'">'+body+'</body></html>'});
  });
  await page.addInitScript(() => {
    const row={order_id:123,assignment_id:41,order_code:'QA-123',assignment_status:'COMPLETED'};
    window.SomiShipper={
      esc:x=>String(x??''), distance:()=>'', toast:()=>{window.unavailable=true;},
      currentDelivery:async()=>({delivery:null}), offers:async()=>({items:[]}),
      history:async()=>({items:[],next_before_id:'45'}),
      historyPage:async()=>({items:[row],next_before_id:null}),
      historyDetail:async id=>{window.receiptId=id;return {receipt:row};}
    };
  });
  await page.goto(origin+'/?page=auth');
  const user=page.locator('#identifier'), password=page.locator('#password');
  await user.press('Enter');
  const alertId=await page.locator('[data-form-error]').getAttribute('id');
  assert.ok(alertId);
  for(const input of [user,password]){
    assert.equal(await input.getAttribute('aria-invalid'),'true');
    assert.equal(await input.getAttribute('aria-errormessage'),alertId);
  }
  assert.equal(await page.evaluate(()=>document.activeElement.id),'identifier');
  await user.fill('test@example.invalid');
  assert.equal(await user.getAttribute('aria-invalid'),null);
  await user.press('Enter');
  assert.equal(await page.evaluate(()=>document.activeElement.id),'password');
  await password.fill('test-only');
  assert.equal(await password.getAttribute('aria-errormessage'),null);
  assert.ok(await page.locator('[data-form-error]').isHidden());
  console.log('TC-FULL-074 login validation PASS');
  await page.goto(origin+'/?page=shipper&view=offers');
  await page.locator('#bellBtn').click();
  await page.locator('[data-notification-order="123"]').click();
  await page.waitForURL('**/*view=history&order_id=123');
  await page.locator('[data-history-content] .s-receipt-heading').waitFor();
  assert.equal(await page.evaluate(()=>window.receiptId),41);
  await page.goto(origin+'/?page=shipper&view=history&order_id=456');
  await page.waitForFunction(()=>window.unavailable);
  assert.equal(await page.evaluate(()=>window.receiptId),undefined);
  assert.deepEqual(errors,[]);
  console.log('TC-FULL-075 scoped notification and missing target PASS');
}
(async()=>{
  const browser=await chromium.launch({headless:true,...(process.env.SOMI_BROWSER_CHANNEL==='bundled'?{}:{channel:process.env.SOMI_BROWSER_CHANNEL||'chrome'})});
  try {const page=await browser.newPage();page.setDefaultTimeout(10000);await exercise(page);}
  finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
