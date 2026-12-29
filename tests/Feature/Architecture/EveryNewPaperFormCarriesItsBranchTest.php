<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Services\FormBranchPin;
use App\Http\Middleware\KeepsAFormInItsOwnBranch;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * ⛔ নতুন কাগজের প্রতিটা ফর্ম খোলার শাখার ছাপ বয়ে আনে — RCV-0143 / মালিক: কোনোভাবেই অন্য শাখায় নয় (ec, ১৯ অক্টোবর ২০২৬)।
 *
 * ── কী ভেঙেছিল ───────────────────────────────────────────────────────
 * ফর্ম মনে রাখত না কোন শাখায় খোলা; জমার সময় উপরের শাখা যা বলত সেবা তা-ই নিত। অন্য ট্যাবে শাখা বদলালে কাগজ অন্য শাখায়।
 *
 * ── ⭐ এই ফাইলটা কেন ──────────────────────────────────────────────────
 * সারাইটা কেন্দ্রীয় — `@csrf` ছাপটা বসায় ([[FormBranchPin]]), আর পাহারাটা ওয়েবের দলে বসে ([[KeepsAFormInItsOwnBranch]])।
 * ⚠️ কেন্দ্রীয় সারাইয়ের দাম নীরবতা: override সরলে, পাহারার লাইন মুছলে বা বোতামের জায়গা খোলস থেকে হারালে কোনো পর্দা
 * ভাঙে না — কেবল কাগজ আবার অন্য শাখায় যায়। ⓘ তাই চারটা টুকরো, আর **সংখ্যাটা গোনা হয়** যাতে শূন্য পেয়ে সবুজ না থাকে
 * ([[EveryFormCarriesItsOwnTokenTest]]-এর একই শিক্ষা)।
 */
final class EveryNewPaperFormCarriesItsBranchTest extends TestCase
{
    /** ⭐ ১৯ অক্টোবর মেপে পাওয়া ৯০টা ফর্ম (`action="{{ route('….store'`)। সীমা ৮০ — কয়েকটা পর্দা মুছে যেতে পারে। */
    private const FEWEST_FORMS = 80;

    /**
     * ⛔ প্যারামিটারহীন POST, নাম `*.store` নয়, আর [[FormBranchPin::CREATE_DOORS]]-এও নয় — কেন পাহারার বাইরে, এক লাইনে।
     *
     * ⓘ প্যারামিটারওয়ালা দরজা (`/{invoice}/confirm` …) আগে থেকেই আছে এমন কাগজের উপর কাজ করে, তার নিজের শাখায় — তাই
     * এই তালিকায় নেই। ⚠️ নতুন প্যারামিটারহীন POST এলে এখানে বা CREATE_DOORS-এ বসাতেই হবে, নইলে দাবি লাল।
     */
    private const EXCLUDED = [
        // ⭐ গভীর অডিট (২১ ডিসেম্বর ২০২৬) — প্রতিটা দরজা পড়ে লেখা
        'list.columns.save' => 'keeps which columns a list shows (a setting for everyone); no paper, no money, no branch',
        'system_admin.own_backup.agent' => 'makes the key the shop PC uses to pull its backup; a setting, no paper, no money',
        'system_admin.own_backup.revoke' => 'ends that PC key; a setting, no paper, no money',
        'pos.card_settle.compare' => 'matches a pasted bank/MFS statement against waiting receipts and shows the result; writes nothing',
        'commerce.order.tracking_import' => 'writes courier tracking numbers onto orders that already exist (each in its own branch); no new paper, no money',
        'inventory.label.print.post' => 'prints stickers for the products picked (opens the print page in a new tab); writes nothing, no paper, no money (CO, ba4, 19 Dec 2026)',
        // CRM (Architecture red ba4, CO, 19 Dec 2026) - each door read: settings, a person's own setup, or read-only
        'crm.activity.recording.rules' => 'company rule for which calls are recorded; a setting, no paper, no money, no branch',
        'crm.builder.save' => 'a person saves their own report layout; no paper, no money, no branch',
        'crm.calendar.stop' => 'a person stops their own calendar link; no paper, no money, no branch',
        'sales.pos.timing' => 'the counter PC reports how long the page took after a payment (milliseconds, written to the log); no paper, no money, no branch',
        'branch.start_all' => 'a person ticks where they start at login (own branch or all branches); their own setting, no paper, no money',
        'crm.shop_visit.seed' => 'writes the company\'s default shop-visit questions once (a playbook, a setting); no paper, no money, no branch',
        'crm.card.read' => 'reads a business-card photo and only returns the fields (JSON); writes nothing',
        'crm.deal_stage.save' => 'company deal-stage rules; a setting, no paper, no money, no branch',
        'crm.desk.hours' => 'help-desk opening hours; a company setting, no paper, no money',
        'crm.desk.member' => 'who answers the help desk; a company setting, no paper, no money',
        'crm.desk.settings' => 'help-desk settings; a company setting, no paper, no money',
        'crm.email.templates.sender' => 'which address each branch sends from; the branch is picked on the row itself, no paper, no money',
        'crm.fields.update' => 'company custom-field design; a setting, no paper, no money, no branch',
        'crm.forecast.categories.save' => 'company forecast categories; a setting, no paper, no money, no branch',
        'crm.object.define' => 'company custom-record kind design; a setting, no paper, no money, no branch',
        'crm.outlet.settings' => 'company outlet-board settings; a setting, no paper, no money',
        'crm.revenue.find' => 'searches revenue rows to show; reads only, writes nothing',
        'crm.social.check' => 'tests a social-network connection; reads only, writes nothing',
        'crm.social.connect' => 'company social-network connection; a setting, no paper, no money, no branch',
        'crm.survey.settings' => 'company survey settings; a setting, no paper, no money, no branch',
        // Digital Commerce (Architecture red ba4, CO, 20 Dec 2026) - each door read
        'commerce.marketplace.save' => 'marketplace connection (name, shop, billed-to customer, keys); a setting - its place is the shop picked on the row, no paper, no money',
        'commerce.order.bulk' => 'moves orders already made to ready or handed over (status only, OnlineOrders::markReady/handOver); each order keeps its own branch, no new paper, no money',
        'commerce.payment.compare' => 'matches a pasted gateway report against receipts and only shows the result; writes nothing',
        'platform.billing.run' => 'the platform writes this month\'s subscription bills (platform_invoices) for every company; platform-wide, not a company paper, no company branch (owner, 15 Dec 2026)',
        'platform.cbk.plan' => 'the super admin sets when the company\'s own backup runs (settings rows); no paper, no money, no branch (owner, 16 Dec 2026)',
        'platform.cbk.run' => 'the super admin takes a backup zip of the company now; reads only, no paper, no money, no branch (owner, 16 Dec 2026)',
        'platform.view_as.stop' => 'platform staff stop looking at a company as its user; session only, no paper, no money',
        'platform.staff.roles.save' => 'the Platform Admin names a platform staff role and ticks its abilities; platform-wide, no company paper, no money, no branch (owner, 14 Dec 2026)',
        'sales.pos.card_charge.start' => 'tells the card machine the amount: one CardCharge row (sent → approved/declined), behind can:sales.pos and throttle 30/min; no paper and no money until the counter sale claims it inside checkout, which is the guarded door (claimed: TheCardMachineIsToldTheAmountTest)',
        'mail.accounts.add' => 'adds a mailbox (company or approved personal); no paper, no money, no branch — mail is per person and company',
        'mail.parties' => 'reads which senders are customers/suppliers for the list tags; changes nothing',
        'mail.signature.update' => 'the person\'s own mail signature and photo; no paper, no money, no branch',
        'mail.unsubscribe' => 'a customer stops offer mail by a signed link (RFC 8058, no login); no paper, no money, no branch — one address leaves one company\'s offer list',
        'mail.trust' => 'remembers "always show this sender\'s pictures" for the person; no paper, no money',
        'commerce.listing.import.run' => 'gap 10: puts products in the header-branch shops and writes their product pages from a CSV, behind commerce.listing.manage; all or nothing; no paper, no money, no stock (prices stay on the price list); each shop already belongs to its branch',
        'mail.addresses.import' => 'creates own-domain mail addresses from a CSV, behind mail.manage; no paper, no money, no branch',
        'assistant.draft.dunning.send' => 'Copilot dunning SMS the person ticked — queues text messages on the office phone and logs them per party; no paper, no money (claimed: CopilotSeesOnlyWhatItsPersonMaySeeTest)',
        'assistant.quick' => 'Copilot quick ask from the top bar — a question in, an answer out as JSON; writes only the audit row, no paper, no money (claimed: CopilotSeesOnlyWhatItsPersonMaySeeTest)',
        'assistant.chat.ask' => 'Copilot full-screen page ask — the same question-in, answer-out as assistant.quick, kept as the person\'s own talk (AssistantConversation, company + person wall); no paper, no money, no branch',
        'assistant.dismiss' => 'Copilot "this is fine" on a watch finding — a per-person quiet note with a reason, no paper, no money (claimed: CopilotSeesOnlyWhatItsPersonMaySeeTest)',
        'accounts.voucher.simulate' => 'preview of a receipt/payment voucher\'s ledger lines; writes nothing and makes no person from a typed name (claimed: TheReceiptAndPaymentFollowTheFinalDesignTest, voucher/ledger/people counts unchanged)',
        'purchase.payment.simulate' => 'preview of the ledger lines; writes nothing (claimed: ThePaySupplierScreenFollowsTheDesignTest, row counts and audit unchanged)',
        'executive.dayclose.snooze' => 'the reminder popup\'s "later": a time in this login\'s session only; writes nothing (claimed: TheOpenDayComesBackAsAReminderTest)',
        'accounts.asset.depreciate' => 'monthly run; each asset posts in its own branch',
        'accounts.asset.tax.run' => 'year-end tax book run over every asset, company level',
        'accounts.coa.install' => 'installs the standard chart, no paper',
        'accounts.control.catch_up' => 'number series upkeep, no paper',
        'accounts.period.close' => 'company period lock, no paper',
        'appearance.save' => 'personal appearance',
        'pos.display.push' => 'the counter keeps its own bill state for the customer display in a 15-minute cache (CustomerDisplayState whitelist); no paper, no money, writes nothing to the database — the branch is only in the cache key (owner OK 12 Dec 2026)',
        'pos.purchase.pieces_file' => 'reads an uploaded IMEI/serial list into the open purchase screen; reads only, answers JSON, writes nothing — the branch pin sits on the bill save (purchase.direct.store)',
        'approval.inbox.bulk' => 'signs existing papers in their own branch',
        // ⓘ একই ধরনের দরজা — থাকা এন্ট্রিতে অনুমোদন; নতুন কাগজ বা টাকা নয়, আর si_entries-এ শাখাই নেই (২ ডিসেম্বর ২০২৬)
        'sales_intel.review.approve_many' => 'approves existing Sales Intelligence entries; no new paper, no money, and si_entries carry no branch',
        // ⓘ SI-র আরও তিন দরজা (৫ ডিসেম্বর ২০২৬) — SI-র নিজের টেবিলে লেখে, খাতা/ভাউচার ছোঁয় না, আর si_* টেবিলে শাখাই নেই
        'sales_intel.products.import' => 'imports Sales Intelligence product prices (si_products); no paper, no money, no branch',
        'sales_intel.reconcile.import' => 'imports a bank statement into si_bank_lines for matching only; no paper, no ledger, no branch',
        'sales_intel.reconcile.confirm_all' => 'marks proposed claim/bank-line pairs matched (si_entries.match_status); no paper, no ledger, no branch',
        'branch.switch' => 'the header switch itself',
        'company.switch' => 'the header switch itself',
        'customer.binding.handover' => 'moves dealers between salesmen, no paper',
        'customer.binding.supervisor' => 'sets a supervisor, no paper',
        // ⓘ ফিল্ড ফোর্সের পাতা (মালিক, ১২ নভেম্বর ২০২৬)
        'customer.fieldforce.wall' => 'turns the company dealer-wall setting on or off — owner only (SettingsService::mayChange), no paper, no money',
        'documents.ocr.fields' => 'reads text from a file, writes nothing',
        'executive.open' => 'owner centre navigation',
        'executive.refresh' => 'refreshes owner figures',
        'finance.bank_facility.accrue' => 'monthly run; each facility posts in its own branch',
        'finance.capital.owner' => 'a setting',
        'finance.deposit.accrue' => 'monthly run; each deposit posts in its own branch',
        'finance.insurance.prepay' => 'monthly run; each policy posts in its own branch',
        'finance.profit.capitalise' => 'company decision, always the head branch (ProfitDistribution::companyBranch)',
        'finance.profit.declare' => 'company decision, always the head branch (ProfitDistribution::companyBranch)',
        'finance.profit.preview' => 'preview, writes nothing',
        'finance.rental.accrue' => 'monthly run; each contract posts in its own branch',
        'finance.tenancy.charge' => 'monthly run; each tenancy posts in its own branch',
        'finance.withdrawal.cap' => 'a setting',
        'governance.error.acknowledge_all' => 'marks error rows seen',
        'home.layout' => 'personal home layout',
        'rail.layout' => 'personal left-rail layout (pins and order), no paper',
        'hr.leave_type.install' => 'installs default leave types, no paper',
        'hr.salary_head.install' => 'installs default salary heads, no paper',
        'inventory.stock.hold' => 'hold on a warehouse stock, the branch is the warehouse',
        'inventory.stock.opening.principal.update' => 'a setting for opening stock',
        'inventory.stock.release' => 'releases a hold on a warehouse stock, the branch is the warehouse',
        'locale.switch' => 'personal language',
        'logout' => 'sign out',
        // ⓘ প্রতিটা মাস্টার তালিকার "ডিফল্ট বসান" — MasterListController::kinds()-এর লুপে জন্মানো, সবগুলো installDefaults() ডাকে (ec, ২০ অক্টোবর ২০২৬)
        'master_data.brand.install' => 'installs default master lists, no paper',
        'master_data.bank.install' => 'installs default master lists, no paper',
        'master_data.country.install' => 'installs default master lists, no paper',
        'master_data.hs_code.install' => 'installs default master lists, no paper',
        'master_data.incoterm.install' => 'installs default master lists, no paper',
        'master_data.manufacturer.install' => 'installs default master lists, no paper',
        'master_data.product_attribute.install' => 'installs default master lists, no paper',
        'master_data.sub_category.install' => 'installs default master lists, no paper',
        'master_data.importer.install' => 'installs default master lists, no paper',
        'master_data.drug_class.install' => 'installs default master lists, no paper',
        'master_data.generic.install' => 'installs default master lists, no paper',
        'master_data.dosage_form.install' => 'installs default master lists, no paper',
        'master_data.strength.install' => 'installs default master lists, no paper',
        // ⓘ abos-64 (Mac run fc20) — ১৬–১৮ ডিসেম্বরের নতুন দরজা
        'pos.memberships.tiers' => 'names a member tier (company-wide list, like a master); no paper, no money, no branch',
        'pos.memberships.recalculate' => 'recomputes every customer\'s tier from the last 12 months; company-wide, no paper, no money',
        'pos.memberships.change' => 'asks to move one customer to another tier (an approval on the customer, company-wide — a customer\'s tier is not a branch\'s); no money',
        'sales.doctor.quick' => 'adds a doctor to the pharmacy list from the counter in one step (a master row, JSON, no _branch); no paper, no money',
        'sales.pos.gift_card' => 'reads a gift card\'s balance and checks its PIN for the counter (JSON); changes nothing but the wrong-PIN count',
        'sales.pos.seller_check' => 'asks whether one NID sold used phones too often (JSON); POST only so the NID stays out of the URL and the logs — changes nothing',
        'sales.pos.points_otp' => 'sends the customer a one-time code before points are spent (JSON); no paper, no money — spending happens in checkout, the guarded door',
        'sales.pos.points_verify' => 'checks that one-time code (JSON); no paper, no money',
        'service.job.bulk' => 'assigns a technician, moves the status or tags jobs already in hand, each re-read in its own branch under lock; makes no new paper, moves no money',
        'service.price.import.preview' => 'reads an uploaded price file and shows what would change; writes nothing',
        'service.price.import.run' => 'updates the company\'s service price list rows (company-wide, no branch column); no paper, no money',
        'service.track.find' => 'the customer, not signed in, finds their job by number and phone; reads only, no branch of theirs',
        'master_data.cost_center.install' => 'installs default master lists, no paper',
        'master_data.currency.install' => 'installs default master lists, no paper',
        'master_data.department.install' => 'installs default master lists, no paper',
        'master_data.designation.install' => 'installs default master lists, no paper',
        'master_data.employment_type.install' => 'installs default master lists, no paper',
        'master_data.money_category.install' => 'installs default master lists, no paper',
        'master_data.opportunity_stage.install' => 'installs default master lists, no paper',
        'master_data.party_type.install' => 'installs default master lists, no paper',
        'master_data.payment_method.install' => 'installs default master lists, no paper',
        'master_data.person.install' => 'installs default master lists, no paper',
        'master_data.price_list.install' => 'installs default master lists, no paper',
        'master_data.product_category.install' => 'installs default master lists, no paper',
        'master_data.reason.install' => 'installs default master lists, no paper',
        'master_data.sales_channel.install' => 'installs default master lists, no paper',
        'master_data.tax.install' => 'installs default master lists, no paper',
        'master_data.term.install' => 'installs default master lists, no paper',
        'master_data.transfer_mode.install' => 'installs default master lists, no paper',
        'master_data.unit.install' => 'installs default master lists, no paper',
        'master_data.vehicle.install' => 'installs default master lists, no paper',
        'master_data.vehicle_type.install' => 'installs default master lists, no paper',
        'master_data.location.install' => 'installs the location list, no paper',
        'mfa.begin' => 'two-step sign in',
        'mfa.confirm' => 'two-step sign in',
        // ⭐ the new sign-in (owner-approved login sample, 7 Dec 2026; phases ka–cha) — one's own way in, never a paper, no money, no branch
        'mfa.codes' => 'own new backup codes, asks the password again',
        'login.code' => 'sign in, the six digits after the password (guest)',
        'login.restart' => 'sign in, "change" — clears only the waiting step in the session (guest)',
        'login.passkey.options' => 'sign in with fingerprint or face, the question (guest)',
        'login.passkey' => 'sign in with fingerprint or face, the answer (guest)',
        'login.qr' => 'sign in with a phone QR, a new code for this session (guest)',
        'login.qr.finish' => 'sign in with a phone QR, once approved on the phone (guest)',
        'login.qr.cancel' => 'sign in with a phone QR, closes the waiting code (guest)',
        'password.code.send' => 'forgotten password, sends the code mail (guest)',
        'password.code.again' => 'forgotten password, sends the code again (guest)',
        'password.code.check' => 'forgotten password, checks the code (guest)',
        'passkey.options' => 'own new fingerprint or face key, the question',
        'passkey.later' => 'own sign-in offer, "not now"',
        'passkey.never' => 'own sign-in offer, "do not ask again" — a date on one\'s own row',
        'idle.alive' => 'own session clock ("still here"), writes only the session',
        'me.idle' => 'own idle-logout minutes, one field on the own user row, not a paper',
        // ⭐ Google · Microsoft · অফিসের SSO (৮ ডিসেম্বর ২০২৬; ceiling 636→638, coordinator OK 8 Dec (owner delegation))
        'login.sso' => 'sign in with Google / Microsoft / office SSO — starts the trip to the provider (guest), no paper',
        'me.sso.link' => 'own Google / Microsoft / SSO account link, with the password again — a row of the person, not a paper',
        // ⓘ বার্তা ও কল (মালিক "ok", ২১ নভেম্বর ২০২৬) — কথা কোম্পানি-জুড়ে, শাখার নয়; কোনো কাগজ বা টাকা নয়
        'messaging.x.direct' => 'opens (or finds) a 1:1 chat thread with a colleague, company-wide; no paper, no money, no branch (claimed: tests/Feature/Modules/Messaging)',
        'messaging.x.groups' => 'creates a chat group, behind messaging.group.create; no paper, no money, no branch',
        'messaging.x.forward' => 'copies messages the person can already read into other chats; no paper, no money',
        'messaging.x.papers' => 'sends a card that points at an existing paper (opens only for those with its view key); the paper itself is untouched, no money',
        'messaging.x.calls.start' => 'rings a colleague for a 1:1 call (a call-log row and a LiveKit token); no paper, no money, no branch',
        'notification.center.archive' => 'personal notifications',
        'notification.channels.vapid' => 'push channel keys',
        'notification.party_roads.check' => 'tests the company\'s WhatsApp Cloud connection with Meta (WhatsAppCloud::check) and notes the answer on the company\'s road settings (last_checked_at/ok/error); no paper, no money, no branch',
        'notification.quiet.save' => 'personal quiet hours',
        'notifications.banner.close' => 'personal notifications',
        'notifications.bulk' => 'personal notifications',
        'notifications.push.subscribe' => 'personal push',
        'notifications.push.unsubscribe' => 'personal push',
        'notifications.read-all' => 'personal notifications',
        'paper.share' => 'a share link for an existing paper',
        'password.email' => 'password reset mail',
        'profile.avatar' => 'personal profile',
        'profile.cover' => 'personal cover photo on own profile, a picture not a business paper, no branch',
        'profile.email.request' => 'personal profile',
        'promotion.coupon.redeem' => 'counts a coupon on the sale in progress; the sale door is guarded',
        'purchase.direct.overview' => 'summary before confirm, writes nothing',
        'sales.direct.depot_check.open' => 'moves an existing source paper into depot check, its own branch',
        'sales.direct.overview' => 'summary before confirm, writes nothing',
        // ⓘ টাকা নেওয়ার পর্দা (নকশা ১০০, a6, ২১ অক্টোবর ২০২৬) — দুটোই কিছু লেখে না; কাগজ লেখে `sales.collection.store`
        'sales.collection.preview' => 'ledger preview, writes nothing',
        'sales.collection.overview_new' => 'summary before confirm, writes nothing',
        'sales.direct.void' => 'voids the bill in progress',
        // ⭐ deposit step C (18 Nov 2026): bank statement lines are the bank's record, not our paper — no number, no money moved;
        // money moves only at "approve", through the collection door in the claim's own branch (TheBankStatementHasTheFinalWordTest)
        'sales.claim.match.load' => 'loads bank statement lines for a bank account; not a paper, posts nothing',
        'sales.claim.match.line' => 'one bank statement line typed by hand; not a paper, posts nothing',
        'sales.order.offers' => 'works out offers, writes nothing',
        'sales.portal.login.attempt' => 'dealer portal sign in',
        'sales.portal.logout' => 'dealer portal sign out',
        'system_admin.import.check' => 'dry run of an import, writes nothing',
        'sales_intel.connect.import.check' => 'Sales Intelligence master import: dry run of the file (outlets/routes/team), keeps the checked rows in the session, writes nothing; the rows land only at import.apply, which is master data (no paper, no money; si tables have no branch)',
        'sales_intel.connect.import.reset' => 'Sales Intelligence master import: forgets the checked file kept in the session; writes nothing',
        // ⭐ SI sales file (plan item 6, owner 7 Dec 2026) — the entries land only at connect.sales_file.store (*.store); si_entries carry no branch
        'sales_intel.connect.sales_file.check' => 'Sales Intelligence sales file: dry run (groups rows into entries, checks codes/limits), keeps the result in the session, writes nothing',
        'sales_intel.connect.sales_file.columns' => 'Sales Intelligence sales file: remembers which of the depot\'s Excel columns is which field on the connection (si_api_keys.file_columns) and checks again; no paper, no money, no branch',
        'sales_intel.connect.sales_file.reset' => 'Sales Intelligence sales file: forgets the checked file kept in the session; writes nothing',
        'system_admin.look.import' => 'appearance import',
        'system_admin.module.branches.apply' => 'writes the listed on/off module switches (settings of companies or branches) after the preview; no paper, no money',
        'system_admin.module.branches.preview' => 'lists the module switches that would change, writes nothing',
        'system_admin.module.companies.apply' => 'writes the listed on/off module switches (settings of companies or branches) after the preview; no paper, no money',
        'system_admin.module.companies.preview' => 'lists the module switches that would change, writes nothing',
        'system_admin.look.preview.stop' => 'appearance preview',
        'theme.switch' => 'personal theme',
        'look.glass' => 'personal Liquid Glass choices (wallpaper, glass), own row only',
        'look.material' => 'personal Material colour scheme, own row only',
        'service.my.next' => 'Service gap 192: the technician takes the next waiting job of their own branch onto their bench; no paper, no money',
    ];

    /**
     * ⛔ নতুন কাগজের প্রতিটা POST দরজা হয় `*.store`, নয় [[FormBranchPin::CREATE_DOORS]]-এ, নয় উপরের বাদের তালিকায় কারণসহ।
     *
     * ⓘ রাউটার থেকে পড়া, ফাইল থেকে নয় — দলের নামের উপসর্গ (`sales.` + `pos.`) রাউটারই জানে।
     */
    public function test_every_post_door_without_a_paper_in_hand_is_guarded_or_excused(): void
    {
        $unlisted = [];
        $seen = [];

        foreach (app('router')->getRoutes() as $route) {
            if (! in_array('POST', $route->methods(), true) || str_starts_with($route->uri(), 'api/')
                || ! str_starts_with($route->getActionName(), 'App\\') || $route->parameterNames() !== []) {
                continue;
            }

            $name = (string) $route->getName();
            $seen[] = $name;

            if ($name === '' || (! str_ends_with($name, '.store') && ! in_array($name, FormBranchPin::CREATE_DOORS, true)
                && ! array_key_exists($name, self::EXCLUDED))) {
                $unlisted[] = $name === '' ? '(নামহীন) '.$route->uri() : $name;
            }
        }

        $this->assertGreaterThan(100, count($seen), '⛔ প্যারামিটারহীন POST দরজাই পাওয়া গেল না — খোঁজার ছাঁচ ভেঙেছে।');

        sort($unlisted);
        $this->assertSame([], $unlisted, implode("\n", array_merge(
            ['⛔ এই POST দরজাগুলো `*.store` নয়, পাহারার তালিকায়ও নেই, বাদের তালিকায়ও নেই:', ''],
            $unlisted,
            ['', 'নতুন কাগজ বানালে বা টাকা নাড়ালে FormBranchPin::CREATE_DOORS-এ, নইলে EXCLUDED-এ কারণসহ।'],
        )));

        // ⚠️ বাসি নাম নয় — তালিকার প্রতিটা নাম আজও একটা প্যারামিটারহীন POST দরজা
        $stale = array_values(array_diff([...FormBranchPin::CREATE_DOORS, ...array_keys(self::EXCLUDED)], $seen));
        $this->assertSame([], $stale, "⛔ তালিকায় আছে, দরজা নেই:\n".implode("\n", $stale));
        $this->assertSame([], array_values(array_intersect(FormBranchPin::CREATE_DOORS, array_keys(self::EXCLUDED))),
            '⛔ একই দরজা পাহারাতেও, বাদেও।');
    }

    public function test_the_csrf_directive_stamps_the_branch(): void
    {
        $this->assertStringContainsString(FormBranchPin::class, Blade::compileString('@csrf'),
            '⛔ `@csrf` আর শাখার ছাপ বসাচ্ছে না — override-টা `AppServiceProvider::boot()`-এ।');

        $html = app(FormBranchPin::class)->field();
        $this->assertStringContainsString('name="'.FormBranchPin::FIELD.'"', $html);
        $this->assertStringContainsString('type="hidden"', $html);
    }

    public function test_the_guard_stands_in_the_web_group(): void
    {
        $this->assertContains(KeepsAFormInItsOwnBranch::class, app('router')->getMiddlewareGroups()['web'] ?? [],
            '⛔ পাহারার ক্লাস আছে, কিন্তু ওয়েবের দলে বসানো নেই — ছাপ মেলানোই হয় না।');
        $this->assertNotContains(KeepsAFormInItsOwnBranch::class, app('router')->getMiddlewareGroups()['api'] ?? [],
            '⛔ ফোনের দরজায় ছাপ নেই — সেখানে পাহারা বসলে প্রতিটা লেখা থামত।');
    }

    public function test_the_button_has_its_place_in_the_shell(): void
    {
        $layout = (string) file_get_contents(resource_path('views/components/layouts/app.blade.php'));

        // ⓘ দুইবার — পুরো পাতা আর পপআপ (পিক), দুই শাখাতেই ফর্ম ফেরত আসে
        $this->assertSame(2, substr_count($layout, '<x-shell.branch-pin />'), '⛔ থামার কারণ আর "X-এই জমা দিন" বোতাম খোলসে নেই।');
    }

    public function test_every_form_that_creates_a_paper_carries_the_csrf_anchor(): void
    {
        $naked = [];
        $counted = 0;

        foreach ($this->bladeFiles() as $path => $source) {
            foreach ($this->storeForms($source) as $form) {
                $counted++;

                if (! str_contains($form, '@csrf')) {
                    $naked[] = $path;
                }
            }
        }

        $this->assertGreaterThanOrEqual(self::FEWEST_FORMS, $counted,
            "⛔ নতুন কাগজের ফর্ম পাওয়া গেল মাত্র {$counted}টা — খোঁজার ছাঁচ ভেঙেছে, পর্দা কমেনি।");

        $naked = array_values(array_unique($naked));
        sort($naked);

        $this->assertSame([], $naked, implode("\n", array_merge(
            ['⛔ এই পর্দাগুলোর নতুন-কাগজের ফর্মে `@csrf` নেই — তাই শাখার ছাপও নেই:', ''],
            $naked,
        )));
    }

    /**
     * একটা ফাইলের যে POST ফর্মগুলো `*.store`-এ যায় (খোলা ট্যাগের `action="{{ route('….store'`)।
     *
     * ⚠️ `->` ট্যাগের ভিতরে থাকতে পারে (`$model->id`), তাই খোলা ট্যাগ `>` দেখে কাটা হয় না।
     *
     * @return list<string>
     */
    private function storeForms(string $source): array
    {
        $forms = [];
        $offset = 0;

        while (($open = strpos($source, '<form', $offset)) !== false) {
            $close = strpos($source, '</form>', $open);
            $offset = $open + 5;

            if ($close === false) {
                continue;
            }

            $form = substr($source, $open, $close - $open);

            if (stripos($form, 'method="POST"') === false) {
                continue;
            }

            if (preg_match('/^<form\b(?:[^>]|->)*?\baction\s*=\s*"\{\{\s*route\(\s*[\'"]([A-Za-z0-9_.]+)[\'"]/s', $form, $m) === 1
                && str_ends_with($m[1], '.store')) {
                $forms[] = $form;
            }
        }

        return $forms;
    }

    /** @return array<string, string> */
    private function bladeFiles(): array
    {
        $files = [];

        foreach ([resource_path('views'), app_path('Modules')] as $root) {
            $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

            foreach ($walk as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                    $files[str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1))] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        ksort($files);

        return $files;
    }
}
