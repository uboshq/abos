# What's new

## 1.9.0 — 03-01-2027

- Long rentals can be shown in the books as a lease (IFRS 16): the asset, the liability, and each month's interest and depreciation. Off at first; it is turned on in the finance settings.
- Deferred tax (IAS 12): at the year end the difference between book and tax values is drafted as a journal. It is off while the tax rate is 0.
- The cash forecast shows 13 weeks in three scenarios (good, expected, bad): the week when cash is lowest and how much to arrange.
- The group report takes trade between your own companies, their dues and the profit in goods still in stock off the total.
- New report: which paper posts to which account.

## 1.8.0 — 03-01-2027

- Many more lists have a search box, sorting and a filter by amount; pressing a column head sorts too.
- Lists where the name was the only link now have the row menu.
- Leave types and notice categories can be corrected, closed and opened again.
- An ordinary sales bill can be paid online by a link, and the goods of an ordinary challan can go by courier; when the courier collects the money, the receipt of the bill is written by itself. Both are off at first and are turned on in the sales settings.
- A login that belongs to no company can now be closed.

## 1.7.5 — 02-01-2027

- A person whose login was closed (left the job, or has not signed in for long) stays in the user list, and an administrator can open it again.
- A rule for unused logins: after a long time without a sign-in the person is warned first, then the login is closed. Off at first; it is turned on from the sign-in rules page.
- A number too large to store no longer shows an error page; the form comes back with what was typed and the reason.
- Security updates.

## 1.7.4 — 02-01-2027

- While you work at a counter, a receipt, a voucher or any form, the page no longer refreshes itself, so the cart, the customer and the typed amounts stay. Only the bottom bar and the counts at the top are updated.
- Adding a product, checking amounts or staying on a page no longer counts as new information; open pages refresh only after something was really saved.

## 1.7.3 — 02-01-2027

- Backup copies this system sends off the server, or lets you download, can be locked: they do not open without the key. It starts when a key is set and is off at first; the backup policy page shows the state.

## 1.7.2 — 31-12-2026

- "+ New brand" and "+ New category" in the product form, and a new colour or photo in the purchase counter, save again; they are no longer stopped as "an older page".

## 1.7.1 — 31-12-2026

- When the gateway's answer to a refund is lost, the money cannot go back twice: the system asks you to look in the portal and enter the number.
- With a portal refund number entered, the gateway is not asked to refund again.
- A gateway's own fault no longer shows the buyer "failed"; the payment waits.
- A fault at the courier's server no longer makes two parcels of the same goods; a parcel that could not be saved here shows its number.
- A refused refund for returned goods can be asked again.

## 1.7.0 — 31-12-2026

- Online payments: if a buyer pays and closes the page, the system asks the gateway itself and books the money once; salon pay links too.
- A "Check connection" button for payment gateways and couriers tells at once whether the keys work.
- When a courier refuses a booking, its own reason is shown; when its answer is lost, the same goods are not booked twice.
- Parcel status comes by itself; an order whose parcel was cancelled can be sent again.
- Pick city, zone and area by name; send up to 25 orders to a courier at once; print parcel labels.

## 1.6.0 — 31-12-2026

- The "+" button on top holds every "new" action: the current module first, the rest by module, with a search box. Each person sees only what they may do.
- A filter bar beside the lists: date, branch, status, customer or supplier, who entered it — whichever fits that list.
- One folded "Reports" entry in each module's menu; the report centre holds the reports of every module in order.
- Master data gathers the main lists of every module; they still open from their own module too.
- New shop reports: by category, by hour, by weekday and hour, profit by bill and by cashier, and the effect of a price change.
- Counter: Ctrl+L locks the screen; a card machine can be tied to its own bank; when buying a used phone, a code sent to the seller's mobile can be checked (switched on in the settings, off at first).
- Retail and office sales now use the same counter; saving a bill is faster than before.
- The System and administration pages are laid out afresh, on the phone too.
- Sign-in can be limited to the office network; many users can be brought in from one file.
- New modules, where a business has them on: Production, CRM, Service, Beauty & salon, Restaurant, Digital commerce.
- Many security and accounting fixes.

## 1.5.6 — 14-12-2026

- POS: gadget-shop sale, exchange and buy-back on one screen; the customer display shows the right amount.
- Purchase counter: new layout; every label and receipt size.
- Ready-made catalog: bring brands, categories and models into your own products in one click.
- Roles: one Super Admin per business, with Admins below.
- The sign-in page in new colours.

## 1.5.5 — 07-12-2026

- ABOS look: "All modules" in the top bar opens full screen again — before, the bar went hazy and only the search box showed.
- ABOS look: the module icons on the left sit closer; the menu panel is as wide as its longest row, no spare blank.
- The bar and the login page show the right version.

## 1.5.4 — 07-12-2026

- The welcome page before login is gone — everyone gets the glass login card from the first day.
- The "ABOS" look (navy): a white-glass top bar — company name big in blue, the branch in its own colour (8 to choose from); a unique mark on every menu; coloured logo.
- The Copilot mark is now two stars.
- The look list in the owner's new order: ABOS, ABOS Smart, Material, Liquid Glass, Dynamic, Tiles, Suite, Odoo, ABOS Blue, Redwood, Salesforce, Linear, Classic.
- Hovering a module icon on the left shows only the module's name, not its whole menu.
- In ABOS's three looks dark means a fully black screen — menu, bar, tables and filters no longer stay white; the theme choices are Light / Dark / Same as device.
- Material and Liquid Glass sidebars: the current module on top, its pages below; the Glass sidebar on tablets.
- Six more Sales Intelligence pages: today's work, products & SKU rates, distributor summary, forecast, my submitted reports, bank match.
- The big code on error pages now reads clearly; a first page load no longer throws in the console.

## 1.4.0 — 05-12-2026

- Two new looks: "Liquid Glass" (Apple's rules, glass top bar and sidebar) and "Material" (Google's M3, navigation rail, 11 colour schemes); the look list in the owner's order.
- Both counters (direct sale and purchase) in the new design in every look; the old counter code removed.
- Journal voucher to the international standard — as many rows as needed, debit = credit.
- Sales Intelligence: targets, areas and teams, summary reports — every figure opens the entries behind it.
- Payment to a customer: the customer's receivable (1110) goes in their name.
- A customer receipt lands only on a customer account, a supplier payment only on a supplier account — web and phone alike (5 Dec fix).
- Documents: inbox and favourites.
- Control panel: last change and searchable change history on every system page; the user History tab; keyboard and screen-reader friendly; every old address still opens.
- Login security: each login attempt kept within its own company.
- Counters: the product search list no longer hides under the cart; menu order fixed.
- Till handover also moves the cash account's keeper — before, the new holder could not write a voucher on their own drawer's cash and the old holder still could.

## 1.3.32 — 30-11-2026

- Direct sale and purchase counters: the "Many items" button top-right; "Clear data" in red with the erase mark; a trolley mark on Add to cart; Gift and Clear in the tile row.
- The company scheme in the Free tile ("Scheme 12 + 1") — how much was bought and how much came free on the paper the product last arrived on; on both the sale and the purchase counter.
- Accounts: where a bank account sat on the loss-allowance code (1119), it moved to the next free code (name, balance and entries unchanged) and the real allowance account was added — the nightly books check is green again.

## 1.3.31 — 29-11-2026

- Direct sale and purchase counters (the three ABOS looks): the new design, as the 27 Nov sample — head card with the customer/supplier tile and credit room, nine coloured buttons with drawn icons, popups centred, the counter tab fits one screen (at 1920, scaled down on smaller screens).
- Direct sale: fare and loading in one card, delivery beside it, smaller.
- Direct purchase: a "Grand total" row under the list — quantity, free, discount, amount and unloading under their columns; rows in one size.
- Pages show their outline while loading instead of the logo screen; the style sheet is split, so pages open faster.
- Module marks: each module a white drawn mark on its own colour.
- Page-title descriptions moved into an ⓘ button, coloured page titles; sorting on more lists.
- New module "Sales Intelligence" — menus visible, pages "coming soon".
- Mail: the addresses and templates lists are paged (50 to start, the count can be changed).
- Colours and readability to WCAG 2.2 AA; software components updated for security.

## 1.3.30 — 27-11-2026

- Bell and left rail (the three ABOS looks): every page is lighter — the bell list loads when first opened, the rail's side menu on first hover; the red count stays instant.
- The full bar on more pages: notices, notice kinds and templates, scheduled reports, custom fields, looks, payment schedule, all deposits, paper history, exchange rates — search, filter and sort in one row.
- Direct sale: the cost-price door is guarded more strictly; the counter colours follow the theme rules.
- Approval board: the "changed" warning uses a drawn icon.
- New module "Mail" — office mail inside ABOS in one tab of its own (menu, profile menu "My mail", or the envelope on the bar with the unread count); a second click goes to the same tab. Mail stays on the mail server; ABOS stores none of it.
- Inbox: all inboxes together, starred, look later, spam; filters; act on many at once; customer dues in the list; the customer card on the right (due, limit, still allowed, open bills, "Take money"); small tabs when several mails are open; Undo after delete or archive; the unread count in the browser tab; keyboard shortcuts (c, /, r, e, j/k, ? for the list).
- New mail: templates filled with the customer's real data (a mail with an unfilled field does not go — a fallback can be written), signature, attach bills/challans/receipts/ledgers from ABOS — the paper's page then says "mailed"; send later, drafts.
- Signatures: 20 designs, festival greetings; templates: 23 by work and 19 for festivals and days — 21 February in mourning, Victory and Independence Day proud; the admin is reminded to set moon-dated festival dates.
- Offer mail carries one-click unsubscribe (Gmail/Yahoo rules); bills and receipts still go.
- Personal Gmail/Hotmail by approval with a reason and a period; own-domain addresses created, paused, deleted (kept 30 days); every sent mail and every change is logged.
- Menu: the merged modules' menus follow the international order — lists first, actions next, reports last.

## 1.3.29 — 26-11-2026

- Direct sale: Cost price in "This line" opens a popup in the middle of the screen — the last posted purchase rate, discount, unloading per unit, total cost per unit, cost counting free goods, the cost in the books now, which bill · when · which supplier, and notes. Only for people allowed to see cost.

## 1.3.28 — 26-11-2026

- Direct purchase: the bill total box on the right fits the screen — the figures scroll inside it when needed, the buttons and Receive goods always stay visible, at 1080p or zoomed.
- Direct sale: with the menu open the quantity, unit and free boxes were squeezed — every box now gets its share. The lot box is smaller and sits at the far right over the Cart button, so long product names are no longer cut.
- Blue look: with the menu folded, the tab row covered the top of the page — it now sits at the top of the panel with the page below.
- ABOS looks: tab-row dropdowns (e.g. Reports) went under the list toolbar — they now open above it, in full.

## 1.3.27 — 26-11-2026

- Direct sale — the new counter (ABOS, Navy and Blue looks; SAP, Dynamic and Odoo unchanged): customer and the bill's date and number in one teal box, point and mobile under the name; stock in coloured boxes right above their own fields; Gift before Cart; Enter in the quantity row adds to cart; with nothing picked the list takes the whole screen; editing opens as a popup.
- The bill total on the right: slate head, teal figure; how the money came (cash, bKash…) written under it; vehicle, driver, transport and fare on their own lines; delivery and note in their own coloured boxes; nine buttons (Note added); one screen, no scrolling. A Grand Total row under the product list.
- Vehicle & fare: five buttons — we pay now · we pay later · we pay and add to the bill · customer pays the driver · no fare; who paid, from which account, then the fare; 'later' shows whose name it is owed to; loading cost folded.
- Counter mode (sales): after confirming, the same tab opens a new blank bill; the top bar shows the company bold and the branch in a yellow pill.
- Direct purchase: a product never bought from this supplier says so again when you hover on its name.

## 1.3.26 — 26-11-2026

- Sales bill dues now follow the customer's ledger by themselves: money taken without naming a bill shows the older bills as settled, and the customer's balance rests only on the newest bills — no bill-by-bill matching needed. No receipt, bill or ledger row changes.

## 1.3.25 — 26-11-2026

- Sign-in: Enter in the ID or password box signs in; coming back with the browser's Back no longer leaves it stuck. "ABOS Version" on its own line, a little larger and bolder, with released · updated on the line below.
- Direct purchase: Enter in any box of the entry row adds to cart; the Gift · Add to cart · Clear buttons are only as wide as their words, so the other boxes are wider.

## 1.3.24 — 26-11-2026

- Counter mode: "Direct purchase" in the menu opens in a new tab on large screens — only the bill, no menu, bar or footer; a thin strip with company, branch, who is billing, the bell and "✕ Close". After saving the tab stays open — "saved" on top with Print · View, and a fresh bill below.

## 1.3.23 — 26-11-2026

- Approval inbox: party · point (highlighted, bold; "—" when none) · branch in the head, larger; the first tile shows who asked — one line less below.
- Direct purchase: no box around the product part, only the search at first; picking a product brings the lot and the entry row, adding to cart hides them again. No per-carton suggestion for unloading — the amount is typed.

## 1.3.22 — 26-11-2026

- Approval inbox (the three ABOS looks): "changed after it was asked" on top; party and point under the number; branch · date · where · transaction no. on one row, the rest as small chips; the confirmation as one-line name:value pairs; this party's earlier papers open on click; the decide buttons always in view — only the list on the left scrolls.

## 1.3.21 — 26-11-2026

- Direct purchase: the ⋯ on list rows — add gift, edit and delete work again.

## 1.3.20 — 26-11-2026

- Direct purchase: the bill discount box now reads "Amount or %".

## 1.3.19 — 26-11-2026

- Unloading bill, "Paid in cash now": first who got it (a labour contractor from the list, or a typed name), then the till and the amount on one line; the name stays on the bill and in the ledger narration.
- Under the supplier only "Can still bill"; from bill total to total outstanding one rounded, coloured box with a thin line between rows.
- No box around the product: the search button and the name; stock and rates right under the name, so the entry row moves up.
- The item summary in the same style — a blue rounded box, white inside, a line between rows; the buttons below sit in one light rounded box.

## 1.3.18 — 26-11-2026

- Direct purchase: the lot box is yellow as in the sample; thin, light lines between list rows; long product names no longer clip their letters.

## 1.3.17 — 26-11-2026

- The two boxes at the top of direct purchase are smaller: the supplier's name one step smaller, no empty space above or below, smaller date text.
- The bill discount box is smaller, with a ✎ beside it — click to write the reason for the discount or a note; it stays on the bill.

## 1.3.16 — 26-11-2026

- The top of direct purchase is smaller: under the supplier's name one line with "Can still bill" and the previous balance; the six paper boxes on one line.
- The totals on the right speak one language only — Bengali in Bengali, English in English.

## 1.3.15 — 26-11-2026

- Direct purchase exactly as the sample: the supplier box drops the mobile and keeps only the address; credit limit and previous balance right under the name.
- A yellow lot box right of the product (lot number, expiry, printed price) — left blank, the lot is still numbered by date as before; stock, last rate and sales price on one line under the product.
- The entry row in small boxes on one line, ending with Gift · Add to cart · Clear; list rows on one line with only the lot under the name, an unloading column, and actions in one small ⋯.
- The sign-in page writes the version in full — "ABOS Version 1.3.15".

## 1.3.14 — 26-11-2026

- The direct purchase screen, redrawn: the whole job on one screen and only the product list scrolls. A big product search; quantity, rate, amount and Gift · Add to cart · Clear on one row; a gift sits right under its product.
- The unloading bill is now one button that opens a popup in the middle of the screen: one amount for the lorry, or a rate per carton for each product (one rate on all in one click); who pays — cash, owed to the contractor, the supplier, or not needed; "New contractor" right there when there is none.
- On the right the bill total is green; the bill discount is one box — type taka or %, the amount shows beside it; standard names (amount paid, balance due, previous balance, total outstanding); total outstanding is red when the supplier is owed, green when we are.
- The supplier box shows the credit limit, the previous balance and how much more can be billed.
- When a bill cannot be saved, the reason shows in red right above "Receive goods".

## 1.3.13 — 25-11-2026

- Profit and loss in the international statement order (IAS 1): gross, operating and pre-tax results beside the same period last year; the bottom bar is green for a profit and red for a loss, with the amount in words; "By account" keeps the old list.
- Fixes from the whole-system audit: one form of digits and dates, filters on the lists that had none, search inside long choices, row actions in one small menu, and faster pages.
- Areas and routes list: point, area, region and division in their own columns and in the right-hand filter, with how many points each holds; the branch too while all branches are viewed. Sales reports use the master data's own level names (area, region).
- Credit notes, debit notes and stock-free vouchers with a lines grid, plus the Mushak-6.7/6.8/6.3 papers; a posted stock-free voucher goes back only by a reversal with its own number; purchase prices show only to those who hold the cost key.
- HR and payroll law (the owner's plan of 21 Oct): a leaver's final settlement, expected credit loss (ECL) on customer dues, "approve" wording everywhere.
- Meetings and group calls on the web (up to ten people, one screen shown at a time), off until a setting turns them on; a call history with missed, incoming and outgoing calls.
- System pages: the control panel by subject with the whole list bar, module pages and packages, a page that says why a module is hidden, and a type for each branch.
- Sales reports: target vs sales, trend, product and customer ABC, new/sleeping/lost customers, collection efficiency, scheme and discount cost, sales and dues by area; branches side by side, charts above the tables.
- Lists (ABOS looks): title, filter, search and buttons on one row; filters in the right-hand panel; bulk actions on sales orders, challans, invoices, returns, purchase bills and orders, customers, suppliers and products.
- No path, date and branch line on any page; the filter bar stays while the list scrolls, and a two-sided page scrolls each side on its own.
- Module dashboards wear the sample's titles, with nothing lost and nothing twice; "Keep an eye on" now sits at the bottom.
- Print opens in a new tab and the counter stays where it was; every report gets a "Print view".
- The day-close checklist warns about today's credit bills, supplier bills due today and a cash-count gap.
- Looks: ABOS Blue without the outer frame, a white ABOS Navy rail, three frame colours.
- Long lists open with fewer questions to the database.
- A call stays open on a PC with no microphone; and every page draws its menu in less time.

## 1.3.12 — 25-11-2026

- New report "Money in by customer" (Sales → Reports): how much came from each customer in cash, bank and mobile banking; click a figure for its receipts.

## 1.3.11 — 25-11-2026

- Call and message alerts reach the phone at once: Google used to refuse them, so calls did not ring in the app.
- A call no longer turns "missed" after two seconds; calls also ring within seconds on the web, with clearer video.
- Messages and calls are open to everyone in every company of the group: find anyone by name or mobile; a call from another company rings too.
- A person's own designation in Bengali and English, set only by the owner; shown beside the name in messages.
- The approval inbox is a board in the three ABOS looks: papers in coloured groups on the left, the chosen paper on the right; "View" shows it exactly as it prints, and viewing is not counted as printing.
- The users list has the filter, the name opens the person, and password reset has its own column.
- Web top bar on phones: the ☰ menu opens properly, and the logo and search icon no longer overlap.

## 1.3.10 — 23-11-2026

- Copilot has its own full page: questions and answers on a big screen; each person's earlier talks are kept and open again later.
- Bank matching: one bank line's money can now be matched to several deposit reports or receipts; the ticked total shows at once.
- Two more modules are now one each: "System & Administration" (System Administration + Governance + Backup & Recovery) and "Communication" (Notifications + Messages and calls). No menu lost; old addresses and permissions unchanged.
- WhatsApp and SMS to parties: send straight from a paper's page with a ready text; one book of who sent what to whom; due reminders and "money received" notes go out by themselves (when the owner turns them on).
- Search: it searches after three letters; find a party by name, mobile, address or point; searching or paging a list changes only the list, not the whole page.
- Reports run only on "Show" or Enter, not again on every field change.
- Pages open faster, lists and dashboards above all; a new notice reaches the phone at once.
- A sale is now credited to the salesperson responsible for the party, not to whoever typed the bill; reports, boards and targets all count it the same way.

## 1.3.9 — 21-11-2026

- Copilot's new live "Ai" mark: a small i with a golden dot, gently moving; in the three "ABOS" looks.
- A new left menu in the three "ABOS" looks: a bar heads each group, its rows indented; one group open at a time.
- New "Messages": chat with colleagues, sending pictures, files and ERP papers; sent, delivered and read ticks, who is typing and who is online. "Send in a message" on every paper's own page.
- One-to-one audio and video calls: they switch on once the server's call service (LiveKit) is set up; until then no call buttons show.
- The "You are writing in … branch" strip on forms is removed; the branch shows in the top bar.

## 1.3.8 — 21-11-2026

- The left menu in the three "ABOS" looks comes in groups, each with its own icon; a group opens or folds on a click, the current page's group open.
- Three modules are now one each: "Accounts & Finance" (Accounts + Finance + Fixed assets), "Sales" (Sales + Customers + Credit control + Offers), "Purchase" (Purchase + Suppliers). Each one's dashboards sit in tabs, nothing lost; old addresses and permissions unchanged. SAP and Dynamic stay as before.
- The "ABOS" look opens its left menu with the module's coloured icon and name.
- The "ABOS" look is now called "ABOS Smart".
- Two more pages moved the grey line under their title behind the ⓘ.
- The same receipt or slip given twice now warns on expense claims too, with a link to the earlier paper.
- The app stays signed in until you sign out: no more signing out by itself now and then, and not after many days unopened.

## 1.3.7 — 20-11-2026

- Every module dashboard opens on colourful charts: six same-size charts of six kinds in two rows; all earlier boxes below, no figure shown twice. Copilot has its own dashboard too.
- Finance, stock and sales dashboards: charts first, the problem centre at the very bottom.
- "ABOS" lists get a pick column on the left: pick rows to copy, print or export to Excel.
- One paper for money in, the receipt: "take money" on customers and bills opens the receipt; an accepted deposit report becomes a receipt; earlier collections show in the receipt list as "Collection (old)".
- "All branches" is view-only: writing buttons are greyed with the reason; forms say "You are writing in … branch".
- A paper waiting for approval is changed by no one: approve, send back for correction, or reject; a rejected collection cancels itself. A draft's "Cancel" is at the top of its page.
- When the owner approves his own paper it carries a permanent mark, and Accounts reports list "Papers the owner wrote and approved himself".

## 1.3.6 — 19-11-2026

- Home: the head on one line; "Top 10 customers" (was "shops"); top products, customers and collection by channel fall back to the month or year when today is empty; channel collection now counts voucher receipts too.
- The notice bar at the foot is never blank: with nothing urgent it says "No urgent notice today, all is well".
- "ABOS" top bar: the module ⊞ at the far left, the live logo in a white box sized to it; ⊞ opens a centred popup.
- Page heads on one row: name ⓘ · tabs · filter and chips … buttons. No description line under titles, hover ⓘ instead. More than five tabs fold into one slim "▾" button.
- List heads in one white rounded box, stronger row stripes; the coloured cards above a list at a third of their height, on one line.
- In "ABOS", hiding the left menu brings the current module's menu across the top.
- "Dynamic": right-hand module menus no longer run off the screen; company name bold in the bar with the branch below; your picture at the far right; description lines behind ⓘ.
- "SAP": the module bar on one line, no scrolling.

## 1.3.5 — 19-11-2026

- New look "ABOS", now everyone's look: a flat blue menu, a module picker at its foot (arrange it your way), a thin round footer with the running notices. Anyone can go back to their earlier look on the Appearance page.
- The "ABOS" home is a whole-business board: 8 colourful charts first, then colourful number tiles and the gold "cash and bank" box, principal, commission and point lists, every company in a row, and today's to-dos.
- The "SAP" look now follows this year's SAP (Horizon): a white bar, space tabs, white tiles, a floating save bar.
- The "Dynamic" look now follows Business Central: a black bar, menus across the top, dense lists, forms in sections.
- The Appearance page in a new order: ABOS, ABOS Navy, ABOS Blue, Dynamic; then SAP, Odoo, NetSuite, Redwood; then Salesforce, Linear, Classic.
- The day-close popup's "never show" works; the Day Book follows the branch picked in the header; the deposit register has its menu icon.

## 1.3.4 — 19-11-2026

- New look "ABOS Blue": a bright blue frame, round floating panels, light and dark; now everyone's default. Go back to ABOS Navy or any other look in one click on the Appearance page, now in a new order, four to a row.
- The home page opens on its charts; the number tiles, the cash and bank box and "To do today" sit below, each to-do with its word: urgent, today, this week.
- Day Book: one day's journals, entry by entry, with a print.
- Day Closing: money in and out, deliveries, sales and margin, expenses, the cash count, balances, profit and loss; close the day, reopen it with a reason. Cash held by staff shows in a yellow box, by name.
- Day-close checklist: cash count, vehicle fares, drafts, approvals, deposits not yet matched in the bank, each with a link. An open working day comes back the next morning as a reminder in the middle of the screen; it can be closed and never stops work.
- At 5 pm, whoever still holds company cash is told.
- Month Close; trial balance by class and a balance sheet with notes and ratios: the full statement set.
- Deposit reports: matched against the bank statement, a money receipt, a daily deposit register.

## 1.3.3 — 17-11-2026

- Every list and report prints on the ledger paper — "Print view" opens in the browser, "PDF file" downloads; one info line on top, the action column never reaches paper.
- Date buttons on the list bar — today, yesterday, 7 days, this month, last month, 90 days, or your own; the row action is now a small ⋯, its name only in the column head.
- Trial balance in 6 columns — opening, movement and closing, each debit and credit; a figure opens that account's ledger.
- Balance sheet print in the IAS 1 layout, beside it the last day of the previous financial year.
- Deposit slips: gallery and WhatsApp photos work; picking a photo opens the scanner — finds the corners, straightens, clean/original colour/grey/black-and-white; under 100 KB (a setting); the same slip coming again is recognised.
- The approval "Sure?" box names whose paper it is — now above the question.

## 1.3.2 — 16-11-2026

- Ledger: the opening row now reads "Opening balance" — before, an internal code showed.
- Ledger: page 1 is filled; if the total and reconciliation do not fit, only they move to the next page.

## 1.3.1 — 16-11-2026

- Ledger print — customer, supplier, service provider, party and account ledgers: every page of any period at once, on A4. Brought and carried forward balances on each page, total and reconciliation at the end, page numbers at the foot.
- The party page's transactions print and the ledger reports' print now print the whole ledger — before, only the 50 rows on screen.
- The approval confirm box names whose paper it is under the question — name · point · branch.
- Order list: colour cards and the right-hand filter; the tab counts follow the filters.
- A reversed date range (from the 31st to the 1st) is now read the right way round.

## 1.3.0 — 15-11-2026

- Colour cards on top of the customer, distributor, invoice and challan lists — tap one and its filter is set.
- The new filter opens from the right: each section in its own colour, a count beside every box, several ticks in one section, and "Show N" before you apply.
- Chosen filters as coloured chips on top; ✕ removes one, "Clear all filters" removes all.
- Invoice list: payment — still owing, overdue, paid — by the dues report's own sum.
- Challan list: delivery — waiting and delivered; the tab no longer disappears on a search.

## 1.2.0 — 14-11-2026

- A living logo with the gold ball on the left bar's home button, and a living brain on Copilot's tile.
- Copilot's microphone listens as long as you speak — "Send" sends the question, "Done" puts it in the box to check first.
- Copilot understands "all stock", "today's stock", "what stock is there" — the largest quantities first, with a count of what has run out.
- Copilot knows products by meaning — it finds the right one even with a small spelling slip.
- The field-force tree: who is under whom, which position, which depots and which areas — on one page.
- "Rows per page" under every list — 25, 50, 100 or 200; the choice is remembered on every list.

## 1.1.0 — 13-11-2026

- A living brain beside search on the top bar — tap it to ask Copilot full screen, by typing or by voice; it reads the answer aloud.
- Copilot's microphone now asks for permission — tap "Allow" once.
- Copilot for everyone who holds its key.
- The approval screen shows a purchase bill's lines — product, quantity, free, rate, total.
- Field-force safety: inside the dealer wall no depot means nothing; targets and commission only for one's own team.
- Bengali names for every new permission and setting on the control panel.

## 1.0.0 — 24-10-2026

- ABOS now carries a version: the bottom bar shows the version, the date and the running code.
- This page lists what each version brought.
