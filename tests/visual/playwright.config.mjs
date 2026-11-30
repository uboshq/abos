// Counter look lock (owner-approved baseline, 29 Nov 2026). Run on the Mac only:
//   LOOKS=rose npx playwright test -c tests/visual/playwright.config.mjs --update-snapshots=none
// Switch the test user's look between runs (LOOKS must match it). Update the pictures ONLY with the owner's OK,
// in the same commit, with the reason.
import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: '.',
  testMatch: [process.env.SPEC || 'counter.visual.mjs'],
  snapshotPathTemplate: '{testDir}/baseline/{arg}{ext}',
  workers: 1,
  retries: 0,
  reporter: [['line']],
  use: { headless: true },
});
