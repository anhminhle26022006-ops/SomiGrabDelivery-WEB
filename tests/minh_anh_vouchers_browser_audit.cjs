const fs = require('node:fs');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const results = [];
  try {
    const context = await browser.newContext({ timezoneId: 'Asia/Ho_Chi_Minh' });
    const page = await context.newPage();
    const item = {
      voucher_id: '1', code: 'AUDITUSD', title: 'Audit voucher',
      currency_code: 'USD', discount_type: 'FIXED', discount_value: '100',
      min_order_minor: '1000', max_discount_minor: null, usage_limit: null,
      per_customer_limit: 1, active: true, total_used: 0,
      starts_at: '2026-11-30T08:00:00+00:00', ends_at: '2026-12-01T08:00:00+00:00',
    };
    let submitted;
    await page.route('http://voucher-audit.test/**', route => {
      if (new URL(route.request().url()).pathname === '/') {
        return route.fulfill({ contentType: 'text/html', body:
          '<!doctype html><html><meta charset="utf-8"><body><main data-promotions-root></main><script>' +
          fs.readFileSync('public/assets/js/admin-vouchers.js', 'utf8') + '</script></body></html>' });
      }
      if (route.request().url().endsWith('/admin/vouchers.php')) {
        if (route.request().method() === 'POST') submitted = route.request().postDataJSON();
        return route.fulfill({ json: route.request().method() === 'POST' ? { voucher: item } : { items: [item] } });
      }
      return route.fulfill({ body: '', contentType: 'text/css' });
    });
    await page.goto('http://voucher-audit.test/');
    await page.locator('[data-edit]').waitFor();
    const displayedAmount = await page.locator('.promo-value').innerText();
    const expectedAmount = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'USD' }).format(1);
    results.push({ name: 'USD minor units display as dollars divided by 100',
      actual: displayedAmount, expected: expectedAmount,
      pass: displayedAmount.includes(expectedAmount) });
    await page.locator('[data-edit]').click();
    const displayedStart = await page.locator('[name=starts_at]').inputValue();
    results.push({ name: 'editing preserves local start time',
      actual: displayedStart, expected: '2026-11-30T15:00', pass: displayedStart === '2026-11-30T15:00' });
    await page.locator('[data-form] button[type=submit]').click();
    await assert.doesNotReject(async () => {
      for (let i = 0; i < 30 && !submitted; i++) await page.waitForTimeout(50);
      assert.ok(submitted, 'Edit form must submit');
    });
    results.push({ name: 'saving unchanged voucher preserves absolute start time',
      actual: submitted.starts_at, expected: new Date(item.starts_at).toISOString(),
      pass: submitted.starts_at === new Date(item.starts_at).toISOString() });
    console.log(JSON.stringify({ checks: results, live_database_writes: 0, provider_requests: 0 }, null, 2));
    process.exitCode = results.every(result => result.pass) ? 0 : 1;
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
