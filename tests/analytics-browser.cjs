'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'C:/Users/valer/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');

async function run() {
  const browser = await chromium.launch({ executablePath: process.env.BROWSER_EXECUTABLE || 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
  try {
    const context = await browser.newContext();
    const tag = 'https://mc.yandex.ru/metrika/tag.js';
    const origin = 'https://store.test';
    const id = 12345;
    const tagRequests = [];
    await context.route('**/*', async route => {
      const url = new URL(route.request().url());
      if (url.href === tag) {
        tagRequests.push(url.href);
        return route.fulfill({ contentType: 'text/javascript', body: '/* offline provider fixture */' });
      }
      if (url.origin !== origin) return route.abort();
      if (url.pathname === '/assets/analytics.js') {
        return route.fulfill({ contentType: 'text/javascript', path: path.resolve(__dirname, '../assets/analytics.js') });
      }
      return route.fulfill({ contentType: 'text/html', body:
        '<!doctype html><html lang="ru"><head><script defer src="/assets/analytics.js" data-yandex="' + id + '"></script></head>' +
        '<body><footer><button data-analytics-settings>Настройки аналитики</button></footer></body></html>' });
    });

    const product = origin + '/product-tee-black.html';
    const page = await context.newPage();
    await page.goto(product + '?utm_source=telegram&utm_medium=social&utm_campaign=drop1&token=private#order-secret', { referer: 'https://referrer.test/private?q=secret' });
    const consent = page.locator('[data-analytics-consent]');
    await consent.waitFor();
    const countTags = () => page.locator('script[src="' + tag + '"]').count();
    assert.equal(await countTags(), 0);
    await page.locator('[data-analytics-choice="denied"]').click();
    await consent.waitFor({ state: 'hidden' });
    await page.reload();
    assert.equal(await countTags(), 0);
    assert.equal(tagRequests.length, 0);
    await page.locator('[data-analytics-settings]').click();
    await Promise.all([
      page.waitForResponse(response => response.url() === tag),
      page.locator('[data-analytics-choice="granted"]').click()
    ]);
    await page.evaluate(() => {
      window.maharaAnalyticsEvent('add_to_cart');
      window.maharaAnalyticsEvent('begin_checkout');
      window.maharaAnalyticsEvent('unknown');
    });
    const calls = await page.evaluate(() => window.ym.a.map(args => Array.from(args)));
    assert.equal(calls[0][1], 'init');
    assert.equal(calls[0][2].webvisor, false);
    assert.deepEqual(calls[1], [id, 'hit', product + '?utm_source=telegram&utm_medium=social&utm_campaign=drop1', { referer: 'https://referrer.test/' }]);
    assert.deepEqual(calls.slice(2), ['view_item', 'add_to_cart', 'begin_checkout'].map(name => [id, 'reachGoal', name]));
    assert.doesNotMatch(JSON.stringify(calls), /private|secret/);
    assert.equal(tagRequests.length, 1);
    await page.evaluate(() => {
      const original = window.ym;
      try {
        window.ym = () => { throw new Error('blocked'); };
        window.maharaAnalyticsEvent('begin_checkout');
      } finally { window.ym = original; }
    });

    const second = await context.newPage();
    await second.goto(origin + '/catalog.html#analytics-settings');
    await second.locator('[data-analytics-choice="denied"]').waitFor();
    assert.equal(tagRequests.length, 2);
    await Promise.all([
      page.waitForEvent('load'),
      second.waitForEvent('load'),
      second.locator('[data-analytics-choice="denied"]').click()
    ]);
    assert.equal(await countTags(), 0);
    assert.equal(await second.locator('script[src="' + tag + '"]').count(), 0);
    assert.equal(tagRequests.length, 2);

    await context.addInitScript(() => { Storage.prototype.setItem = () => { throw new Error('unavailable'); }; });
    await context.clearCookies();
    const privatePage = await context.newPage();
    await privatePage.goto(origin + '/checkout.html');
    assert.equal(await privatePage.evaluate(() => typeof window.maharaAnalyticsEvent), 'undefined');
    assert.equal(await privatePage.locator('[data-analytics-consent]').count(), 0);
    assert.equal(await privatePage.locator('script[src="' + tag + '"]').count(), 0);
    await page.goto(origin + '/#analytics-settings');
    await page.locator('[data-analytics-choice="granted"]').click();
    assert.equal(await countTags(), 0);
    assert.equal(tagRequests.length, 2);
    console.log('Analytics consent, sanitized pageviews, storefront goals, private pages and cross-tab withdrawal passed.');
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error); process.exitCode = 1; });
