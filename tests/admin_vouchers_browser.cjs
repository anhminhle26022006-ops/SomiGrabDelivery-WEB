const fs = require('node:fs');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
  const browser = await chromium.launch({ ...(process.env.SOMI_BROWSER_CHANNEL === 'bundled' ? {} : { channel: process.env.SOMI_BROWSER_CHANNEL || 'chrome' }), headless: true });
  const results = [];
  try {
    const context = await browser.newContext({ timezoneId: 'Asia/Ho_Chi_Minh' });
    const page = await context.newPage();
    let item = {
      voucher_id: '1', code: 'AUDITUSD', title: 'Audit voucher',
      currency_code: 'USD', discount_type: 'FIXED', discount_value: '100',
      min_order_minor: '1000', max_discount_minor: null, usage_limit: null,
      per_customer_limit: 1, active: true, total_used: 0,
      starts_at: '2026-12-05T10:00:00+07:00', ends_at: '2026-12-06T10:00:00+07:00',
    };
    let submitted;
    const submittedWaiters = [];
    function recordSubmission(payload) {
      submitted = payload;
      for (const resolve of submittedWaiters.splice(0)) resolve(payload);
    }
    function waitForSubmission(timeout = 1500) {
      if (submitted) return Promise.resolve(submitted);
      return new Promise((resolve, reject) => {
        const waiter = payload => {
          clearTimeout(timer);
          resolve(payload);
        };
        const timer = setTimeout(() => {
          const index = submittedWaiters.indexOf(waiter);
          if (index !== -1) submittedWaiters.splice(index, 1);
          reject(new Error('Timed out waiting for voucher form submission'));
        }, timeout);
        submittedWaiters.push(waiter);
      });
    }
    async function capture(name) {
      if(!process.env.SOMI_AUDIT_OUTPUT)return;
      const folder=require('path').join(process.env.SOMI_AUDIT_OUTPUT,'screenshots');fs.mkdirSync(folder,{recursive:true});
      for(const width of [1440,390]){await page.setViewportSize({width,height:width===390?844:1000});await page.screenshot({path:require('path').join(folder,`${name}-${width}.png`),fullPage:true});}
    }
    await page.route('http://voucher-audit.test/**', route => {
      if (new URL(route.request().url()).pathname === '/') {
        return route.fulfill({ contentType: 'text/html', body:
          '<!doctype html><html><meta charset="utf-8"><link rel="stylesheet" href="public/assets/css/app.css"><body><main data-promotions-root></main><script>' +
          fs.readFileSync('public/assets/js/admin-vouchers.js', 'utf8') + '</script></body></html>' });
      }
      if (route.request().url().endsWith('/admin/vouchers.php')) {
        if (route.request().method() === 'POST') { const payload=route.request().postDataJSON(); recordSubmission(payload); item={...item,...payload}; }
        return route.fulfill({ json: route.request().method() === 'POST' ? { voucher: item } : { items: [item] } });
      }
      const asset = new URL(route.request().url()).pathname.slice(1);
      if(asset.startsWith('public/assets/') && fs.existsSync(asset))return route.fulfill({path:asset});
      return route.fulfill({ body: '', contentType: 'text/css' });
    });
    await page.goto('http://voucher-audit.test/');
    await page.locator('[data-edit]').waitFor();
    const displayedAmount = await page.locator('.promo-value').innerText();
    const expectedAmount = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'USD' }).format(1);
    results.push({ name: 'USD minor units display as dollars divided by 100',
      actual: displayedAmount, expected: expectedAmount,
      pass: displayedAmount.includes(expectedAmount) });
    const originalStart=item.starts_at;
    await page.locator('[data-edit]').click();
    const displayedStart = await page.locator('[name=starts_at]').inputValue();
    results.push({ name: 'editing preserves local start time',
      actual: displayedStart, expected: '2026-12-05T10:00', pass: displayedStart === '2026-12-05T10:00' });
    await page.locator('[name=title]').fill('Updated audit title');
    await page.locator('[data-form] button[type=submit]').click();
    await waitForSubmission();
    assert.ok(submitted, 'Edit form must submit');
    results.push({ name: 'saving unchanged voucher preserves absolute start time',
      actual: submitted.starts_at, expected: new Date(originalStart).toISOString(),
      pass: submitted.starts_at === new Date(originalStart).toISOString() });
    results.push({name:'TC-V-025 USD save retains exactly 100 cents',pass:submitted.discount_value==='100'});
    await page.reload();await page.locator('[data-edit]').waitFor();
    results.push({name:'TC-V-025 reload still displays one USD',pass:(await page.locator('.promo-value').innerText()).includes(expectedAmount)});
    await page.locator('[data-edit]').click();
    results.push({name:'TC-V-024 reload preserves local time and new title',pass:await page.locator('[name=starts_at]').inputValue()==='2026-12-05T10:00' && await page.locator('[name=title]').inputValue()==='Updated audit title'});
    item={...item,currency_code:'VND',discount_type:'PERCENT',discount_value:'1250'};
    submitted=null;
    await page.reload();
    await page.locator('[data-edit]').waitFor();
    await capture('voucher-percent');
    const percent=await page.locator('.promo-value').innerText();
    results.push({name:'fractional percent is displayed without rounding',pass:percent.includes('12,5%'),actual:percent});
    await page.locator('[data-edit]').click();
    await capture('voucher-edit');
    const editable=await page.locator('[name=discount_value]').inputValue();
    results.push({name:'percent editor uses human percent units',pass:Number(editable)===12.5,actual:editable});
    await page.locator('[name=discount_value]').fill('12.75');
    await page.locator('[data-form] button[type=submit]').click();
    await waitForSubmission();
    results.push({name:'percent save converts to basis points',pass:submitted?.discount_value===1275,actual:submitted?.discount_value??null});
    item={...item,discount_type:'FIXED',discount_value:'9007199254740993',min_order_minor:'9007199254740993',max_discount_minor:'9007199254740993'};
    submitted=null;
    await page.reload();await page.locator('[data-edit]').waitFor();
    const largeLabel=await page.locator('.promo-value').innerText();
    results.push({name:'large money label is exact',pass:largeLabel.includes(new Intl.NumberFormat('vi-VN',{style:'currency',currency:'VND'}).format(9007199254740993n))});
    await page.locator('[data-edit]').click();await page.locator('[data-form] button[type=submit]').click();
    await waitForSubmission();
    results.push({name:'large money values are sent without Number precision loss',pass:submitted?.discount_value==='9007199254740993'&&submitted?.min_order_minor==='9007199254740993'&&submitted?.max_discount_minor==='9007199254740993'});
    await page.locator('[data-edit]').waitFor();await page.locator('[data-edit]').click();
    await page.locator('[name=title]').fill('Unsaved draft');
    const draftDate=await page.locator('[name=starts_at]').inputValue();
    await page.evaluate(()=>{localStorage.setItem('somi-language','en');document.dispatchEvent(new CustomEvent('somi:language-change',{detail:{language:'en'}}));});
    results.push({name:'language switch translates open voucher dialog',pass:await page.locator('[data-dialog-title]').innerText()==='Edit voucher'&&(await page.locator('[name=title]').locator('..').innerText()).includes('Campaign name')});
    results.push({name:'language switch preserves unsaved title money and time',pass:await page.locator('[name=title]').inputValue()==='Unsaved draft'&&await page.locator('[name=discount_value]').inputValue()==='9007199254740993'&&await page.locator('[name=starts_at]').inputValue()===draftDate&&await page.locator('[data-dialog]').evaluate(d=>d.open)});
    await page.evaluate(()=>{localStorage.setItem('somi-language','vi');document.dispatchEvent(new CustomEvent('somi:language-change',{detail:{language:'vi'}}));});
    results.push({name:'switching back to Vietnamese preserves draft',pass:await page.locator('[data-dialog-title]').innerText()==='Chỉnh sửa voucher'&&await page.locator('[name=title]').inputValue()==='Unsaved draft'});
    const result={checks:results,live_database_writes:0,provider_requests:0};
    if(process.env.SOMI_AUDIT_OUTPUT){fs.mkdirSync(process.env.SOMI_AUDIT_OUTPUT,{recursive:true});fs.writeFileSync(require('path').join(process.env.SOMI_AUDIT_OUTPUT,'voucher-browser.json'),JSON.stringify(result,null,2));}
    console.log(JSON.stringify(result, null, 2));
    process.exitCode = results.every(result => result.pass) ? 0 : 1;
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
