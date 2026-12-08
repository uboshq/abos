# Lighthouse CI — gate tool #8

Holds the Lighthouse scores of the main counter screens (E:\ABOS\CLAUDE.md, quality tool 8).

## Rules

- **Demo only.** The config stops itself if the base URL is not `https://demo.adi.com.bd`. Live is never measured.
- **Demo test user only** (`owner@testco.local`, id 5). Never `users.id = 1`, never the owner's own account.
- **The cookie is not in the repo.** Mint it on the demo server, copy it to the Mac as a mode-600 file, pass it via `LHCI_COOKIE_FILE`, and drop it when done.
- **GET only.** Lighthouse opens pages and submits nothing (checked on the first run: 0 non-GET requests across all 15 runs).
- **The baseline changes only with the owner's or coordinator's OK**, through `record-baseline.mjs`, in the same commit, with the reason written in the commit.

## What it measures

- Pages: home `/`, direct sale counter `/sales/direct`, direct purchase counter `/purchase/direct`, sales list `/sales/invoices`, JV form `/accounts/vouchers/journal/create`.
- Desktop preset (1920), 3 runs per page, median.
- Categories:
  - **performance**: may move down 0.05 from the baseline, because network noise moves it from run to run.
  - **accessibility**: may not move down at all.
  - **best-practices**: may not move down at all.

## Run (Mac mini, `~/tools/qa`, `@lhci/cli` 0.16.1 pinned)

```sh
export PATH=/opt/homebrew/bin:$PATH
cd ~/tools/qa/lhci            # copy of tests/lighthouse/
rm -rf .lighthouseci
LHCI_COOKIE_FILE=$HOME/.abos_lh_cookie npx --prefix ~/tools/qa lhci collect --config=./lighthouserc.cjs
npx --prefix ~/tools/qa lhci assert --config=./lighthouserc.cjs     # exit 1 = a score dropped
```

Record a new baseline (only with the OK):

```sh
node record-baseline.mjs .lighthouseci <demo sha>
```

`record-baseline.mjs` refuses to write if any run landed on another page (for example the login page, because the cookie went stale).

## Baseline (8 Dec 2026, demo 6c4833545, Lighthouse 13.6.0)

| Page | Performance | Accessibility | Best practices |
|---|---|---|---|
| Home | 1.00 | 1.00 | 0.81 |
| Sale counter | 0.99 | 0.94 | 0.81 |
| Purchase counter | 0.98 | 0.94 | 0.81 |
| Sales list | 0.99 | 1.00 | 0.81 |
| JV form | 1.00 | 0.97 | 0.81 |

### Seen red on purpose

The sale-counter accessibility floor was raised to 0.99. `lhci assert` then exited 1 ("expected >=0.99, found 0.94"). After restoring the floor, it exited 0.

### Open findings (they hold the scores below 1; each is its own job)

- **best-practices, all 5 pages:** `deprecations`, "Fenced Frame API is deprecated", raised from `build/assets/app-*.js`.
- **accessibility, both counters:**
  - `color-contrast`: muted ink on the pickers, totals and dates.
  - `target-size`: the menu fold heads.
- **accessibility, JV form:** `color-contrast` on the date labels and the muted row count.

These screens are in ABOS's own looks, so the fixes go to the owner first as before / now / proposed.
