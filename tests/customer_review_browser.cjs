const fs = require('node:fs');
const cp = require('node:child_process');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const path = require('node:path');

(async () => {
  const browser = await chromium.launch({ ...(process.env.SOMI_BROWSER_CHANNEL === 'bundled' ? {} : { channel: process.env.SOMI_BROWSER_CHANNEL || 'chrome' }), headless: true });
  const checks = [];
  const output = process.env.SOMI_AUDIT_OUTPUT;
  const screenshots = [];
  if(output) fs.mkdirSync(path.join(output,'screenshots'),{recursive:true});
  try {
    const page = await browser.newPage();
    await page.addInitScript(() => { if (!localStorage.getItem('somi-language')) localStorage.setItem('somi-language','vi'); });
    async function capture(name) {
      if(!output)return;
      for(const width of [1440,390]) {
        await page.setViewportSize({width,height:width===390?844:1000});
        const file=`screenshots/${name}-${width}.png`;
        await page.screenshot({path:path.join(output,file),fullPage:true});
        screenshots.push({state:name,width,file});
      }
    }
    const errors = [];
    page.on('pageerror', error => errors.push(error.stack || error.message));
    const order = { order_id: '7', order_code: 'AUDIT-RATING-7', status: 'DELIVERED',
      currency_code: 'VND', total_charge_minor: '30000', pickup_address: 'Pickup',
      delivery_address: 'Drop-off', sender_name: 'Sender', sender_phone: '0900000001',
      receiver_name: 'Receiver', receiver_phone: '0900000002', distance_km: '3.2',
      estimated_weight_kg: '1.5', created_at: '2026-11-30T01:00:00Z',
      pricing_snapshot: { components: {} }, status_history: [] };
    let submitted;let reviewPosts=0;
    let failure = null;
    let savedReview = null;
    await page.route('**/*', async route => {
      const url = new URL(route.request().url());
      if (url.hostname !== 'rating-audit.test') return route.abort();
      if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body:
        cp.execFileSync(process.env.SOMI_TEST_PHP || 'C:/xampp/php/php.exe', ['-r', "$_SERVER['REQUEST_URI']='/__workspace-test';parse_str($argv[1],$_GET);$_GET['role']='customer';require 'tests/workspace_render_fixture.php';", url.search.slice(1)], { encoding: 'utf8', windowsHide: true }) });
      if (url.pathname.startsWith('/public/assets/')) {
        const file = url.pathname.slice(1);
        return fs.existsSync(file) ? route.fulfill({ path: file }) : route.fulfill({ body: '' });
      }
      let data = { items: [] };
      if (url.pathname.endsWith('/orders.php')) data = { order };
      if (url.pathname.endsWith('/payments.php')) data = { payment: { status: 'PAID', amount_minor: '30000', currency_code: 'VND' } };
      if (url.pathname.endsWith('/delivery-proof.php')) data = { deliveries: [], evidence: [] };
      if (url.pathname.endsWith('/reviews.php')) {
        if (route.request().method() === 'POST') {
          reviewPosts++;
          if (failure) {
            if (failure === 'duplicate') savedReview = {rating:4,tags:[],comment:'Saved in another tab'};
            return route.fulfill({status: failure === 'duplicate' ? 409 : 503,json:{code:failure === 'duplicate' ? 'REVIEW_ALREADY_EXISTS' : 'SERVICE_UNAVAILABLE',error:'Test failure'}});
          }
          submitted = route.request().postDataJSON();
          data = { review: { ...submitted, created_at: '2026-12-01T00:00:00Z' } };
        } else data = { order, shipper: { user_id: '3', name: 'Audit shipper', rating_average: 0, rating_count: 0 }, eligible: !savedReview, review: savedReview };
      }
      return route.fulfill({ json: data });
    });
    await page.goto('http://rating-audit.test/?page=customer&view=order&id=7');
    await page.locator('[data-customer-proof-panel]').waitFor();
    checks.push({ name: 'delivered order offers a review entry point',
      pass: await page.locator('a[href*="view=review"]').count() > 0 });
    await capture('delivered-order');
    const reviewLink=page.locator('a[href*="view=review"]').first();
    if(await reviewLink.count()) await reviewLink.click();
    else await page.goto('http://rating-audit.test/?page=customer&view=review&code=AUDIT-RATING-7');
    await page.locator('[data-star="5"]').waitFor();
    checks.push({ name: 'direct review URL loads eligible order', pass: true });
    checks.push({ name: 'unrated shipper is shown as unrated instead of 0 out of 5',
      pass: !(await page.locator('[data-review]').innerText()).includes('0.00 / 5') });
    checks.push({name:'no demo simulator or demo store on review',pass:await page.locator('[data-demo]').count()===0 && await page.locator('script[src*="store.js"], script[src*="ui.js"]').count()===0});
    checks.push({name:'TC-R-039 no star means disabled submit and no POST',pass:await page.locator('[data-submit]').isDisabled() && reviewPosts===0});
    checks.push({name:'TC-R-040 only one star is a tab stop',pass:await page.locator('[data-star][tabindex="0"]').count()===1});
    await page.locator('[data-star="1"]').focus();
    await page.keyboard.press('ArrowRight');
    checks.push({name:'keyboard selects next star',pass:await page.locator('[data-star="2"]').getAttribute('aria-checked')==='true'});
    await page.keyboard.press('ArrowLeft');
    checks.push({name:'TC-R-040 ArrowLeft selects previous star',pass:await page.locator('[data-star="1"]').getAttribute('aria-checked')==='true'});
    await page.keyboard.press('Home');
    checks.push({name:'TC-R-040 Home selects first star',pass:await page.locator('[data-star="1"]').getAttribute('aria-checked')==='true'});
    await page.keyboard.press('End');
    checks.push({name:'End selects fifth star',pass:await page.locator('[data-star="5"]').getAttribute('aria-checked')==='true'});
    const beforeKeyboard=reviewPosts;
    await page.locator('[data-submit]').focus();await page.keyboard.press('Enter');
    await page.getByRole('heading', { name: /Bạn đã đánh giá|You reviewed/ }).waitFor();
    checks.push({name:'TC-R-040 keyboard submits exactly once',pass:reviewPosts===beforeKeyboard+1&&submitted.rating===5});
    await page.reload();
    await page.locator('[data-star="5"]').waitFor();
    await capture('rating-unrated');
    await page.locator('[data-star="5"]').click();
    await page.locator('[data-tag]').first().click();
    if(output) {
      await page.locator('#review-comment').fill('Giao đúng giờ, kiện hàng nguyên vẹn.');
      await capture('rating-selected');
    }
    await page.locator('#review-comment').fill('<img src=x onerror=alert(1)> Good delivery');
    await page.locator('[data-submit]').click();
    await page.getByRole('heading', { name: /Bạn đã đánh giá|You reviewed/ }).waitFor();
    await capture('rating-saved');
    assert.equal(submitted.rating, 5);
    assert.equal(submitted.code, order.order_code);
    checks.push({ name: 'review sends rating, tags and comment to API', pass: submitted.tags.length === 1 });
    checks.push({ name: 'review comment is rendered as text', pass: await page.locator('[data-review] img').count() === 0 });
    for(const status of ['RETURNED','CANCELLED']) {
      order.status=status;
      await page.goto('http://rating-audit.test/?page=customer&view=order&id=7');
      await page.locator('[data-customer-proof-panel]').waitFor();
      checks.push({name:`${status} order has no delivery review entry point`,pass:await page.locator('a[href*="view=review"]').count()===0});
      await capture(status.toLowerCase()+'-order');
    }
    order.status='DELIVERED';
    await page.goto('http://rating-audit.test/?page=customer&view=review&code=AUDIT-RATING-7');
    await page.locator('[data-star="4"]').click();
    await page.locator('#review-comment').fill('Keep this draft');
    failure='network';
    await page.locator('[data-submit]').click();
    await page.getByText('Test failure',{exact:true}).waitFor();
    checks.push({name:'failed submit preserves draft and enables retry',pass:await page.locator('#review-comment').inputValue()==='Keep this draft' && await page.locator('[data-submit]').isEnabled() && await page.locator('[data-star="4"]').isEnabled()});
    failure=null;await page.locator('[data-submit]').click();
    await page.getByRole('heading', { name: /Bạn đã đánh giá|You reviewed/ }).waitFor();
    checks.push({name:'TC-R-041 retry succeeds with original draft',pass:submitted.comment==='Keep this draft'&&submitted.rating===4});
    await page.reload();await page.locator('[data-star="4"]').click();
    failure='duplicate';
    await page.locator('[data-submit]').click();
    await page.getByText('Saved in another tab',{exact:true}).waitFor();
    await capture('rating-duplicate-saved');
    checks.push({name:'duplicate submit refreshes saved review',pass:await page.locator('[data-submit]').count()===0});
    await page.reload();
    await page.getByText('Saved in another tab',{exact:true}).waitFor();
    checks.push({name:'existing review remains read only after reload',pass:await page.locator('[data-star]').count()===0});
    savedReview=null;failure=null;
    await page.evaluate(()=>localStorage.setItem('somi-language','en'));
    await page.reload();
    await page.getByRole('heading',{name:'Rate your delivery'}).waitFor();
    checks.push({name:'English review loads without demo',pass:await page.locator('[data-demo]').count()===0});
    checks.push({ name: 'no browser JavaScript errors', pass: errors.length === 0, errors });
    const result={ checks, screenshots, live_database_writes: 0, provider_requests: 0,
      screenshot_source:'Current PHP templates and JavaScript; mocked API responses and fixture identities, not production screenshots.' };
    if(output)fs.writeFileSync(path.join(output,'browser-validation.json'),JSON.stringify(result,null,2));
    console.log(JSON.stringify(result, null, 2));
    process.exitCode = checks.every(check => check.pass) ? 0 : 1;
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
