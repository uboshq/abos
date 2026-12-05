# Material রূপ — Google-এর মানের সাথে মাপে মেলানো

মালিক, ৩ ডিসেম্বর ২০২৬: "ম্যাটেরিয়াল Google-এর নিয়মে 100%", "রঙের ধাঁচ… বেগুনি ডিফল্ট… Google-এর সব রং"।
মাপ: demo.adi.com.bd, পরীক্ষার ব্যবহারকারী (manager@testco.local), `/sales/invoices`, ধাঁচ বেগুনি, Playwright `getComputedStyle`
(`~/tools/qa/m38.mjs`, Mac mini), ৩ ডিসেম্বর ২০২৬, সংস্করণ c653deae9। প্রতিটা সারি ১৬০০ আর ৩৭৫ দুই মাপেই একই (৩৭৫-এ রেল আর FAB লুকানো — Google-এর নিয়মে ফোনে রেল নেই)।

উৎস:
- [M3] m3.material.io — Color roles, Navigation rail, FAB, Cards, Icon buttons, Dialogs, Search
- [MW] Material Web টোকেন `md.sys.color.*` (baseline) — github.com/material-components/material-web
- [MCU] Google material-color-utilities 0.3.0, `SchemeFidelity` (Material Theme Builder-এর "Color match")

## রং — বেগুনি (ডিফল্ট, M3 baseline)

| অংশ | Google-এর মান | উৎস | আমাদের মাপা মান (আলো · অন্ধকার) |
|---|---|---|---|
| পাতার জমিন (surface) | #FEF7FF · #141218 | [MW] | rgb(254,247,255) · rgb(20,18,24) ✓ |
| লেখা (on-surface) | #1D1B20 · #E6E0E9 | [MW] | rgb(29,27,32) · rgb(230,224,233) ✓ |
| উপরের বার | surface · ৬৪dp | [M3] Top app bar | surface · 64px ✓ |
| খোঁজার বাক্স | surface-container-high #ECE6F0 · #2B2930, পুরো গোল | [M3] Search | rgb(236,230,240) · rgb(43,41,48), 999px ✓ (উচ্চতা ৪৮ — মালিকের ok পাওয়া নমুনা; M3 spec ৫৬) |
| রেলের বাছা সারি | secondary-container #E8DEF8 / on-secondary-container #4A4458, পুরো গোল, ৫৬dp | [M3] Navigation rail | rgb(232,222,248) / rgb(74,68,88), 999px, 56px ✓ |
| FAB (＋ তৈরি) | primary-container #EADDFF / on-primary-container #4F378B, কোণ ১৬dp, ৫৬dp | [M3] FAB | rgb(234,221,255) / rgb(79,55,139), 16px, 56px ✓ |
| কার্ড | surface-container-lowest #FFFFFF (অন্ধকারে container-low #1D1B20), কোণ ১২dp | [M3] Cards | rgb(255,255,255) · rgb(29,27,32), 12px ✓ |
| লিংক / primary | #6750A4 · #D0BCFF | [MW] | rgb(103,80,164) · rgb(208,188,255) ✓ |
| সারির "⋯" | standard icon button, ৪০dp, দাগ নেই | [M3] Icon buttons | transparent, 40×40, 999px ✓ |
| বাছা তালিকা-কার্ড | secondary-container | [M3] Cards (selected) | rgb(232,222,248) ✓ |
| চিহ্ন | Material Symbols Outlined, ২৪dp | [M3] Icons | "Material Symbols Outlined Variable" 24px (☰ menu, খোঁজা, ＋, অনুমোদন, ঘণ্টা, রেল) ✓ |
| পপআপ (dialog) | surface-container-high, কোণ ২৮dp, headline-small ২৪/৩২ | [M3] Dialogs | surface-c-high, 28px, 24/32 ✓ |

## বাকি ১০ ধাঁচ — primary (আলো · অন্ধকার)

| ধাঁচ | বীজ | primary | উৎস |
|---|---|---|---|
| Google নীল | — | #0B57D0 · #A8C7FA | মালিকের ok পাওয়া GM3 নমুনা |
| গাঢ় নীল | #3F51B5 | #24389C · #BAC3FF | [MCU] |
| আকাশি | #00ACC1 | #006876 · #55D7ED | [MCU] |
| সবুজাভ নীল | #009688 | #00685E · #67D9C9 | [MCU] |
| সবুজ | #34A853 | #006E2C · #6DDD81 | [MCU] |
| হলুদ | #FBBC05 | #795900 · #FFDE9F | [MCU] |
| কমলা | #FF9800 | #8B5000 · #FFC081 | [MCU] |
| লাল | #EA4335 | #B51B15 · #FFB4A9 | [MCU] |
| গোলাপি | #E91E63 | #B80049 · #FFB2BE | [MCU] |
| বাদামি | #795548 | #5F3E32 · #EBBCAC | [MCU] |

প্রতিটা ধাঁচের ৩১টা ভূমিকা (primary থেকে inverse-surface পর্যন্ত), আলো আর অন্ধকার — `resources/css/material-colors.css`, বানায় `scripts/material-colors.mjs`।

## ইচ্ছা করে Google থেকে আলাদা (মালিকের আদেশ)

- কাউন্টারের বিলের মোটের মাথা primary-র ফিতা (মালিক: "বারের মতো" চোখে পড়ুক) — রং ধাঁচের primary/on-primary, তাই Google-এর ভূমিকাই।
- অবস্থার রং (লাল জরুরি, কমলা আজ, হলুদ সপ্তাহ, সবুজ ঠিক) ধাঁচে বদলায় না — অর্থ বহন করে।
- খোঁজার বাক্স ৪৮dp (Google-এর নিজের Gmail/Drive-এর মতো, মালিকের ok পাওয়া নমুনা)।
