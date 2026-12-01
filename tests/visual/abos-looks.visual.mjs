// ABOS's own 3 looks (rose/navy/blue) — the wall's picture layer, beside counter.visual.mjs.
// Owner, 30 Nov 2026: "3টা রূপ যেমন আছে এখন 100% এইভাবেই থাকবে … দেয়ালটা আগে ঠিক করে নেও" — the screens as they are
// on main 425d7e942 are the baseline. Every copied-look branch (Business Central, F&O, Odoo, SAP …) must pass this
// unchanged before it merges. Update the pictures ONLY with the owner's OK, in the same commit, with the reason.
//   SPEC=abos-looks.visual.mjs LOOKS=rose npx playwright test -c tests/visual/playwright.config.mjs --update-snapshots=none
import { test, expect } from '@playwright/test';
import fs from 'node:fs';

// Runs on the Mac against a local copy served at BASE, as a test user whose session cookie JSON ({name, value})
// is in COOKIE_FILE.
const BASE = process.env.BASE || 'http://127.0.0.1:8899';
const cookie = JSON.parse(fs.readFileSync(process.env.COOKIE_FILE || process.env.HOME + '/.abos_try_cookie', 'utf8'));
const LOOKS = (process.env.LOOKS || 'rose').split(',');
const PAGES = [['home', '/'], ['invoices', '/sales/invoices'], ['orders', '/sales/orders'], ['customers', '/customers'], ['customer-new', '/customers/create'], ['products', '/inventory/products'], ['purchase-bills', '/purchase/bills'], ['suppliers', '/suppliers'], ['supplier-new', '/suppliers/create'], ['accounts', '/accounts'], ['reports', '/reports'], ['approvals', '/approvals'], ['dash-sales', '/dashboard/sales'], ['dash-accounts', '/dashboard/accounts']];

test.use({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1, locale: 'bn-BD', timezoneId: 'Asia/Dhaka', bypassCSP: true });

for (const look of LOOKS) {
  for (const [name, path] of PAGES) {
    test(`${name} @ ${look}`, async ({ page, context }) => {
      await context.addCookies([{ name: cookie.name, value: cookie.value, url: BASE }]);
      // ⓘ ঘড়ি থামানো (১ ডিসেম্বর ২০২৬): শুভেচ্ছা, ১২ মাসের চার্ট আর "আগের একই দিন" দিন বদলালেই নড়ত। সার্ভারের ঘড়ি একই মুহূর্তে
      //   থামায় কপির public/index.php (VISUAL_NOW → Carbon::setTestNow), ব্রাউজারেরটা এখানে — দুই দিকে একই সময়, কিছু ঢাকা নয়
      if (process.env.VISUAL_NOW) await page.clock.setFixedTime(new Date(process.env.VISUAL_NOW));
      const errors = [];
      page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
      await page.goto(BASE + path, { waitUntil: 'networkidle' });
      if (process.env.FAULT) await page.addStyleTag({ content: process.env.FAULT });
      await page.evaluate(() => document.fonts.ready);
      // the day's urgent-notice popup is not the counter: close it like a user would
      const later = page.getByText('পরে মনে করাবেন', { exact: true });
      const shown = await later.waitFor({ state: 'visible', timeout: 5000 }).then(() => true).catch(() => false);
      if (shown) { await later.click(); await later.waitFor({ state: 'hidden', timeout: 5000 }); await page.waitForTimeout(300); }
      await page.mouse.move(0, 1079);
      // mark what changes by itself: dates, paper numbers, counts
      await page.evaluate(() => {
        const moving = /\d{2}-\d{2}-\d{4}|^[A-Z]{1,4}-\d{3,}$/;
        document.querySelectorAll('input').forEach((i) => { if (moving.test(i.value.trim())) i.setAttribute('data-pw-mask', ''); });
        document.querySelectorAll('body *').forEach((e) => {
          if (e.children.length === 0 && moving.test((e.textContent || '').trim())) e.setAttribute('data-pw-mask', '');
        });
      });
      await expect(page.locator('html')).toHaveAttribute('data-ui', look);
      await expect(page).toHaveScreenshot(`${name}-${look}-1920.png`, {
        fullPage: false,
        animations: 'disabled',
        caret: 'hide',
        maxDiffPixelRatio: 0.001,
        // clock, date and the live "Ai" mark change on their own
        // the footer notice line and the bell count are the shell, not the counter
        mask: [page.locator('[data-pw-mask], [data-clock], time, [data-footer], [data-notify-count]')],
      });
      expect(errors).toEqual([]);
    });
  }
}
