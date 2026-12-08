/*
 * baseline.json লেখে — `lhci collect`-এর রানগুলো (.lighthouseci/lhr-*.json) থেকে
 * প্রতিটা পাতার প্রতিটা বিভাগের মধ্যমা।
 *
 * ⛔ কেবল তখনই চালানো হয় যখন baseline বদলানোর ok আছে (প্রথমবার বসানো, বা
 * মালিক/সমন্বয়কের ok-তে), আর নতুন baseline.json একই কমিটে কারণসহ যায়।
 * ⛔ কোনো পাতা লগইন-পাতায় গিয়ে থামলে (কুকি বাসি) লেখা হয় না — সেটা মাপ নয়।
 *
 * চালানো: node tests/lighthouse/record-baseline.mjs <.lighthouseci-ফোল্ডার> <demo-sha>
 */
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { PAGES, CATEGORIES } = require('./lighthouserc.cjs');

const dir = process.argv[2] || '.lighthouseci';
const demoSha = process.argv[3] || 'unknown';
const base = 'https://demo.adi.com.bd';

const median = (xs) => {
  const s = [...xs].sort((a, b) => a - b);
  return s[Math.floor(s.length / 2)];
};

const runs = fs.readdirSync(dir)
  .filter((f) => /^lhr-.*\.json$/.test(f))
  .map((f) => JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8')));

const pages = {};
for (const [key, p] of Object.entries(PAGES)) {
  const mine = runs.filter((r) => r.requestedUrl === base + p);
  if (mine.length === 0) {
    throw new Error(`no runs for ${key} (${p})`);
  }
  for (const r of mine) {
    const landed = new URL(r.finalDisplayedUrl || r.finalUrl);
    if (landed.pathname !== new URL(base + p).pathname) {
      throw new Error(`${key} landed on ${landed.pathname} — stale cookie? not recording`);
    }
  }
  pages[key] = { url: p, runs: mine.length };
  for (const cat of CATEGORIES) {
    pages[key][cat] = median(mine.map((r) => r.categories[cat].score));
  }
}

const out = {
  recorded_at: new Date().toISOString(),
  demo_sha: demoSha,
  preset: 'desktop 1920',
  lighthouse: runs[0].lighthouseVersion,
  user: 'owner@testco.local (demo test user, id 5)',
  pages,
};

fs.writeFileSync(new URL('./baseline.json', import.meta.url), JSON.stringify(out, null, 2) + '\n');
console.log(JSON.stringify(pages, null, 2));
