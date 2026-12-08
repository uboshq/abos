/*
 * Lighthouse CI — গেট-যন্ত্র #৮ (E:\ABOS\CLAUDE.md): মূল কাউন্টার-পর্দার স্কোর ধরে রাখা।
 *
 * ── কোথায়, কার হয়ে ─────────────────────────────────────────────────────
 * ⛔ কেবল DEMO (https://demo.adi.com.bd)। লাইভ পড়ার-জন্যও নয় — নিচে ঠিকানা
 *    যাচাই করে না মিললে কনফিগ নিজেই থেমে যায়।
 * ⛔ একটা DEMO পরীক্ষা-ব্যবহারকারী (owner@testco.local, id 5)। কখনো users.id=1
 *    বা মালিকের নিজের অ্যাকাউন্ট নয়।
 * ⓘ কুকিটা রিপোতে নেই: LHCI_COOKIE_FILE (600) থেকে চলার সময় পড়া হয় — ফাইলটা
 *    সার্ভারের ~/mint_session.php বানায়, আর কাজ শেষে `--drop` করে মুছতে হয়।
 * ⓘ Lighthouse কেবল পাতা খোলে (GET)। কোনো ফর্ম জমা হয় না।
 *
 * ── কী মাপে, কখন লাল ───────────────────────────────────────────────────
 * ১৯২০ ডেস্কটপ (preset desktop), প্রতি পাতায় ৩ রান, মধ্যমা। তিন বিভাগ:
 * performance · accessibility · best-practices। প্রতিটা পাতার নিচের সীমা
 * baseline.json থেকে — স্কোর তার নিচে নামলেই `lhci assert` লাল।
 *   accessibility, best-practices — স্থির মাপ, তাই ছাড় শূন্য।
 *   performance — নেটওয়ার্কে রান-থেকে-রানে নড়ে, তাই PERF_SLACK (০.০৫) ছাড়।
 * baseline বদলায় কেবল record-baseline.mjs দিয়ে, মালিকের/সমন্বয়কের ok-তে,
 * আর একই কমিটে কারণসহ (নিয়ম: "কোনো চেক ঢিলা নয়")।
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');

const BASE = process.env.LHCI_BASE || 'https://demo.adi.com.bd';
if (BASE !== 'https://demo.adi.com.bd') {
  throw new Error(`Lighthouse CI runs on demo only, not ${BASE}`);
}

const PAGES = {
  home: '/',
  'sale-counter': '/sales/direct',
  'purchase-counter': '/purchase/direct',
  'sales-list': '/sales/invoices',
  'jv-form': '/accounts/vouchers/journal/create',
};

const CATEGORIES = ['performance', 'accessibility', 'best-practices'];
const PERF_SLACK = 0.05;

// কুকি লাগে কেবল পাতা খোলার সময় (collect/autorun)। assert আর record-baseline
// কেবল জমা রানগুলো পড়ে — তখন কুকি পড়া হয় না।
const OPENS_PAGES = process.argv.some((a) => a === 'collect' || a === 'autorun');

function cookieHeader() {
  if (!OPENS_PAGES) {
    return '';
  }
  const file = process.env.LHCI_COOKIE_FILE;
  if (!file) {
    throw new Error('LHCI_COOKIE_FILE is not set (a minted demo test-user cookie, mode 600)');
  }
  const { name, value } = JSON.parse(fs.readFileSync(file, 'utf8'));
  return `${name}=${value}`;
}

function baseline() {
  const file = path.join(__dirname, 'baseline.json');
  return fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')).pages : null;
}

function escapeRe(s) {
  return s.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&');
}

function assertMatrix(floor) {
  return Object.entries(PAGES).map(([key, p]) => {
    const scores = floor[key];
    if (!scores) {
      throw new Error(`baseline.json has no scores for ${key}`);
    }
    const assertions = {};
    for (const cat of CATEGORIES) {
      const slack = cat === 'performance' ? PERF_SLACK : 0;
      const min = Math.max(0, Math.round((scores[cat] - slack) * 100) / 100);
      assertions[`categories:${cat}`] = ['error', { minScore: min, aggregationMethod: 'median-run' }];
    }
    return { matchingUrlPattern: `^${escapeRe(BASE + p)}$`, assertions };
  });
}

const floor = baseline();

module.exports = {
  ci: {
    collect: {
      url: Object.values(PAGES).map((p) => BASE + p),
      numberOfRuns: 3,
      settings: {
        preset: 'desktop',
        onlyCategories: CATEGORIES,
        extraHeaders: OPENS_PAGES ? { Cookie: cookieHeader() } : {},
        chromeFlags: '--headless=new',
      },
    },
    assert: floor ? { assertMatrix: assertMatrix(floor) } : undefined,
    upload: {
      target: 'filesystem',
      outputDir: process.env.LHCI_OUT || './lhci-report',
    },
  },
  PAGES,
  CATEGORIES,
  PERF_SLACK,
};
