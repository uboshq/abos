// Counter v2 look lock: 1920x1080 screenshots of the sale and purchase counters in the 3 ABOS looks.
// The first run writes the baseline; later runs fail on any drift. Update ONLY with the owner's OK.
import { test, expect } from '@playwright/test';
import fs from 'node:fs';

// Dark baseline (sale/purchase/jv × rose/navy/blue, *-dark-1920.png) is new on 8 Dec 2026 with the owner's OK, taken on
// demo/8dec-b 5da9e3948. Run: THEME=dark with the user's theme set to dark; the JV needs PAGES=jv and a user with journal
// rights (Mac: user 5 via COOKIE_FILE) — user 6 gets 403 there.
// Baseline approved by the owner on 29 Nov 2026 (demo 166c33aeb). Runs on the Mac against a local copy
// served at BASE, as a test user whose session cookie JSON ({name, value}) is in COOKIE_FILE.
const BASE = process.env.BASE || 'http://127.0.0.1:8899';
const cookie = JSON.parse(fs.readFileSync(process.env.COOKIE_FILE || process.env.HOME + '/.abos_try_cookie', 'utf8'));
const LOOKS = (process.env.LOOKS || 'rose').split(',');
// THEME=dark: the dark-mode lock (owner OK 8 Dec 2026) — the user's theme must be dark too; the JV joins in dark only.
// Light keeps its own pictures and names, untouched.
const THEME = process.env.THEME === 'dark' ? 'dark' : 'light';
const SUFFIX = THEME === 'dark' ? '-dark' : '';
const PAGES = [['sale', '/sales/direct'], ['purchase', '/purchase/direct'],
  ...(THEME === 'dark' ? [['jv', '/accounts/vouchers/journal/create']] : [])]
  // PAGES=jv runs one page only: the JV needs a user with journal rights (Mac: user 5; user 6 gets 403 there).
  .filter(([n]) => !process.env.PAGES || process.env.PAGES.split(',').includes(n));

test.use({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1, locale: 'bn-BD', timezoneId: 'Asia/Dhaka', bypassCSP: true });

for (const look of LOOKS) {
  for (const [name, path] of PAGES) {
    test(`${name} @ ${look}${SUFFIX}`, async ({ page, context }) => {
      await context.addCookies([{ name: cookie.name, value: cookie.value, url: BASE }]);
      // ⓘ ঘড়ি থামানো — abos-looks.visual.mjs-এর একই নিয়ম (VISUAL_NOW)
      if (process.env.VISUAL_NOW) await page.clock.setFixedTime(new Date(process.env.VISUAL_NOW));
      const errors = [];
      page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
      // the planted fault rides on every document load: a fresh server reloads the page once after the first paint,
      // and a style added only after goto was lost then (rose JV stayed green with the fault, 8 Dec)
      if (process.env.FAULT) await page.addInitScript((css) => document.addEventListener('DOMContentLoaded', () => {
        const s = document.createElement('style'); s.textContent = css; document.head.append(s);
      }), process.env.FAULT);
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
      await expect(page.locator('html')).toHaveAttribute('data-theme', THEME);
      await expect(page).toHaveScreenshot(`${name}-${look}${SUFFIX}-1920.png`, {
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
