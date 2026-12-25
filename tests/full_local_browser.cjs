'use strict';
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {readFileSync} = require('node:fs');
const {chromium} = require('playwright');
const php = process.env.SOMI_TEST_PHP || 'php';

function render(role, requestedView) {
  const admin = role === 'admin';
  const fixture = admin ? 'admin_render_fixture' : 'workspace_render_fixture';
  const uri = admin ? '/__admin-test' : '/__workspace-test';
  const view = requestedView || (admin ? 'reviews' : 'dashboard');
  return execFileSync(php, ['-r',
    '$_SERVER["REQUEST_URI"]=$argv[1]; $_GET=["view"=>$argv[2],"role"=>$argv[3]]; require $argv[4];',
    uri, view, role, 'tests/'+fixture+'.php'], {encoding:'utf8'});
}

async function run(page) {
  const pages = Object.fromEntries(['admin','customer','shipper'].map(role=>[role,render(role)]));
  const writes = [];
  const comment = '<em>QA comment</em>';
  let hidden = false, moderation = false;
  await page.route('**/*', async route=>{
    const req = route.request();
    const url = new URL(req.url());
    if (url.origin !== 'http://fixture.test') return route.abort();
    if (req.isNavigationRequest()) return route.fulfill({contentType:'text/html',body:pages[url.pathname.slice(1)]});
    if (url.pathname === '/public/assets/js/admin-live.js') {
      return route.fulfill({contentType:'application/javascript',body:readFileSync('public/assets/js/admin-live.js')});
    }
    if (url.pathname.endsWith('/account/profile.php')) return route.fulfill({json:{profile:{full_name:'Fixture Admin'}}});
    if (url.pathname.endsWith('/admin/actions.php')) {
      const data = req.postDataJSON();
      writes.push(data);
      hidden = data.visibility === 'HIDDEN';
      return route.fulfill({json:{visibility:data.visibility}});
    }
    if (url.searchParams.get('section') === 'reviews') {
      return route.fulfill({json:{moderation_available:moderation,items:[{review_id:'5',order_code:'QA-5',rating:4,
        customer_name:'Customer',shipper_name:'Shipper',comment_hidden:hidden,
        comment:hidden?null:comment,created_at:'2026-12-19T00:00:00Z'}],next_before_id:null}});
    }
    if (url.pathname.startsWith('/public/api/')) return route.fulfill({json:{}});
    return route.fulfill({status:204});
  });
  for (const role of ['customer','shipper','admin']) {
    await page.goto('http://fixture.test/'+role);
    assert.equal(await page.locator('body').getAttribute('data-page'),role);
    assert.ok((await page.locator('body').innerText()).trim().length > 0);
  }
  console.log('TC-FULL-078 three local view fixtures only, no staging deployment or login');
  const table = page.locator('[data-admin-content] table');
  await table.waitFor();
  assert.ok((await table.innerText()).includes(comment));
  assert.match(await page.locator('[data-admin-content]').innerText(), /Read-only reviews/);
  assert.equal(await page.locator('[data-action="hide-review"],[data-action="restore-review"]').count(),0);
  assert.equal(writes.length,0);
  console.log('TC-FULL-063 legacy list visible, read-only and no mutation');
  moderation = true;
  await page.reload();
  for (const [action,visibility,reason] of [['hide-review','HIDDEN','Policy'],['restore-review','VISIBLE','Approved']]) {
    const button = page.locator('[data-action="'+action+'"]');
    await button.waitFor();
    assert.equal((await table.innerText()).includes(comment),action==='hide-review');
    assert.equal(await table.locator('em').count(),0);
    await button.click();
    const form = page.locator('[data-mutation]');
    const field = form.locator('textarea[name=note]');
    const submit = form.locator('[type=submit]');
    assert.equal(await field.evaluate(el=>el.required),true);
    const count = writes.length;
    await field.fill('   ');
    await submit.click();
    await form.locator('[data-form-error] .alert-danger').waitFor();
    assert.equal(writes.length,count);
    await field.fill(reason);
    await submit.click();
    await page.locator('[data-action="'+(action==='hide-review'?'restore-review':'hide-review')+'"]').waitFor();
    assert.deepEqual(writes.at(-1),{action:'MODERATE_REVIEW',review_id:'5',visibility,reason});
    assert.ok((await table.innerText()).includes('4 ★'));
  }
  assert.equal(writes.length,2);
  assert.ok((await table.innerText()).includes(comment));
  console.log('TC-FULL-063 browser interaction passed with mocked API');
}
async function verifyMobileUI(browser) {
  const page = await browser.newPage({viewport:{width:390,height:1000}});
  page.setDefaultTimeout(10000);
  const templates = {
    '/admin': render('admin', 'payments'),
    '/customer': render('customer', 'assistant')
  };
  await page.route('**/*', async route => {
    const url = new URL(route.request().url());
    if (url.origin !== 'http://fixture.test') return route.abort();
    if (templates[url.pathname]) {
      return route.fulfill({contentType:'text/html', body:templates[url.pathname]});
    }
    if (url.pathname.startsWith('/public/assets/')) {
      const path = url.pathname.slice(1);
      if (require('node:fs').existsSync(path)) return route.fulfill({path});
      return route.abort();
    }
    return route.fulfill({json:{items:[], totals:[], profile:{full_name:'Fixture'}}});
  });

  await page.goto('http://fixture.test/customer?page=customer&view=assistant');
  const draft = page.locator('#ca-message');
  await draft.focus();
  await page.keyboard.press('Shift+Tab');
  await page.keyboard.press('Tab');
  assert(await draft.evaluate(el => {
    const style = getComputedStyle(el);
    return document.activeElement === el && style.outlineStyle !== 'none'
      && parseFloat(style.outlineWidth) >= 2;
  }), 'TC-Q-009 keyboard focus must be visible');

  await page.goto('http://fixture.test/admin?page=admin&view=payments');
  const empty = page.locator('.admin-empty[role="status"]').first();
  await empty.waitFor({state:'visible'});
  assert(await empty.evaluate(el => {
    el.scrollIntoView({block:'center',behavior:'instant'});
    const range = document.createRange();
    range.selectNodeContents(el);
    const rect = range.getBoundingClientRect();
    return el.textContent.trim().length > 0 && rect.width > 0 &&
      rect.left >= 0 && rect.right <= innerWidth &&
      el.contains(document.elementFromPoint(rect.x + rect.width/2, rect.y + rect.height/2));
  }), 'TC-FULL-073 empty payment message must fit at 390px');
  await page.close();
  console.log('TC-Q-009 and TC-FULL-073 mobile regression checks passed');
}

(async()=>{
  const browser=await chromium.launch({headless:true,...(process.env.SOMI_BROWSER_CHANNEL==='bundled'?{}:{channel:process.env.SOMI_BROWSER_CHANNEL||'chrome'})});
  try { const page=await browser.newPage(); page.setDefaultTimeout(10000); await run(page); await verifyMobileUI(browser); }
  finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
