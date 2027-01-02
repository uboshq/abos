<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use App\Core\Engines\Map\MapEngine;

/**
 * ফিন্যান্স মডিউলের পুরো পরিকল্পনা — যা হয়েছে আর যা বাকি, এক পাতায়।
 *
 * ── কেন এই ফাইলটা, ২৯ আগস্ট ২০২৬ ─────────────────────────────────────
 * মালিক তেত্রিশ বিভাগের পূর্ণাঙ্গ Finance পরিকল্পনা দিয়ে বললেন: **কিছুই
 * বাদ দেওয়া যাবে না**, প্ল্যানের বাইরে যা আছে তাও থাকবে, আর গোটাটা আগে
 * চোখের সামনে থাকা চাই — *"দেখলে বুঝা যাবে আমি কোন কাজটা করছি আর কোনটা
 * করি নাই, তখন দেখে দেখে ইমপ্লিমেন্ট করবা"*।
 *
 * ── কেন মেনুতে দুইশো মৃত সারি নয় ─────────────────────────────────────
 * প্রথম ভাবনা ছিল প্রতিটা লাইনের জন্য একটা করে মেনু সারি বসানো। ওটা
 * করলে দুইশোটা বোতাম বসত যার একটাও কিছু করে না — আর সরাসরি বিক্রয়ের
 * পর্দায় ঠিক ওই জিনিসটাই আজ সকালে সারানো হয়েছে (চারটা বোতাম কেবল
 * "আসছে" বলত)। তার উপর [[ModuleMenuTest]] প্রতিটা মেনু সারি খুলে দেখে,
 * আর দুইশোটা ভাঙা সারিতে ওটা লাল হয়ে থাকত।
 *
 * একটা **মানচিত্র** ওই দুইটার কোনোটাই নয়: এটা একটা সৎ তালিকা। যেটা
 * হয়েছে তার লিংক আছে আর ক্লিক করলে আসল পর্দা খোলে; যেটা হয়নি তার পাশে
 * লেখা "বাকি"। কোনো বোতাম মিথ্যা বলে না।
 *
 * ── কেন তালিকাটা মিথ্যা বলতে পারে না ─────────────────────────────────
 * প্রতিটা "হয়েছে" লাইনে একটা রুটের নাম লেখা, আর
 * [[TheFinanceMapCannotLieTest]] প্রতিটা নাম রুটের তালিকায় মিলিয়ে দেখে।
 * কেউ একটা পর্দা মুছে ফেললে মানচিত্র লাল হয়, আর "হয়েছে" লেখা একটা লাইন
 * ফাঁকা জায়গায় নিয়ে যাওয়ার আগেই ধরা পড়ে।
 */
final class FinancePlan
{
    /**
     * শেষ কবে হাতে মিলিয়ে দেখা হয়েছে।
     *
     * ── কেন একটা তারিখ লাগে ─────────────────────────────────────────
     * [[TheFinanceMapCannotLieTest]] পাহারা দেয় **মরা লিংক** — নাম লেখা
     * আছে অথচ রুট নেই। আর [[EveryFinanceScreenIsOnTheMapTest]] পাহারা
     * দেয় **হারানো দরজা** — নতুন পর্দা মানচিত্রে ওঠেনি।
     *
     * ⚠️ কিন্তু দুইটার কোনোটাই এটা ধরতে পারে না: **একটা লাইন "বাকি"
     * লেখা থেকে গেল, অথচ কাজটা হয়ে গেছে।** ৪ সেপ্টেম্বর ২০২৬-এ ঠিক
     * সেটাই দুইবার পাওয়া গেছে — "বিক্রয় ছাড়া অন্য আয়" ও "খরচের শ্রেণি"
     * দুইটাই তৈরি ছিল, লাইন দুইটা পুরনো কথা বলছিল।
     *
     * ⓘ যান্ত্রিকভাবে ধরা যায় না, কারণ "বাকি" লাইনে রুটের নামই থাকে না।
     * তাই একটা তারিখ — **ছয় মাসের পুরনো তারিখ নিজেই বলে দেবে মানচিত্র
     * কতটা বিশ্বাস করা যায়**। পর্দার মাথায় দেখা যায়, কেবল মন্তব্যে নয়।
     */
    public const RECONCILED_ON = '2027-01-02';

    /** এই চাবিতে শুরু হওয়া টীকা মানে লাইনটা জেনেশুনে পরে রাখা — লেখাটা `finance::plan.later`, কারণ থাকলে `later:<চাবি>`। */
    private const LATER = 'later';

    /**
     * পুরো মানচিত্র, যিনি দেখছেন তাঁর ভাষায় — লেখা `finance::plan`-এ (অডিট ২৭ সেপ্টেম্বর ক §৮; ৩০ ডিসেম্বর ২০২৬)।
     *
     * ⛔ আগে লেখাগুলো এই ফাইলেই বাংলায় বসানো ছিল: ইংরেজি পর্দাতেও মানচিত্রটা বাংলাই দেখাত।
     *
     * @return list<array{no: string, title: string, items: list<array{0: string, 1: ?string, 2: ?string}>}>
     */
    public static function sections(): array
    {
        return array_map(static fn (array $section): array => [
            'no' => $section['no'].(isset($section['sub']) ? __('finance::plan.sub.'.$section['sub']) : ''),
            'title' => (string) __('finance::plan.title.'.$section['title']),
            'items' => array_map(static fn (array $item): array => [
                (string) __('finance::plan.line.'.$item[0]), $item[1], self::note($item[2]),
            ], $section['items']),
        ], self::plan());
    }

    private static function note(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }

        [$first, $why] = array_pad(explode(':', $key, 2), 2, null);

        if ($first !== self::LATER) {
            return (string) __('finance::plan.note.'.$key);
        }

        return __('finance::plan.later').($why === null ? '' : ' — '.__('finance::plan.later_note.'.$why));
    }

    /**
     * তেত্রিশ বিভাগ, চাবিতে: `[লাইনের চাবি, রুট বা নাল, টীকার চাবি বা নাল]`।
     *
     * @return list<array{no: string, sub?: string, title: string, items: list<array{0: string, 1: ?string, 2: ?string}>}>
     */
    private static function plan(): array
    {
        return [
            [
                'no' => '1',
                'title' => 'finance_dashboard',
                'items' => [
                    ['accounts_dashboard', 'accounts.dashboard', null],
                    /*
                     * ⚠️ লাইনটা আগে শুধু "নগদ ও ব্যাংক" বলত, আর রুটও ঠিক ছিল —
                     * **তাই পাহারা চুপ ছিল**। কিন্তু বর্ণনাটা কম বলত: MFS তৃতীয়
                     * একটা মা, আর তার টাকা ৪ সেপ্টেম্বর পর্যন্ত **কোনো টালিতেই
                     * গোনা হত না** — bKash-এর খাতে `is_bank`ও নেই, `is_cash`ও নয়।
                     *
                     * ⓘ মানচিত্র মরা লিংক ধরে, **অসম্পূর্ণ বর্ণনা ধরে না** — তাই
                     * এটা হাতে মিলিয়ে দেখার জিনিস, আর সেজন্যই উপরে তারিখটা।
                     */
                    ['cash_bank_mfs_three_separate', 'module.dashboard:finance', null],
                    ['custody_money', 'accounts.custody', null],
                    ['dues_at_glance', 'customer.report.show:due-list', null],
                    ['payables_at_glance', 'supplier.report.show:payable-list', null],
                    ['cfo_dashboard', 'finance.cfo', 'cash_receivables_payables_liquidity_one'],
                    /* ⭐ ২১ সেপ্টেম্বর ২০২৬ — পর্দাটা বানানো হয়ে গেছে। */
                    ['risk_dashboard', 'finance.risk', null],
                    ['budget_status', 'finance.budget.actual', 'cards_finance_dashboard_cfo_page'],
                    ['treasury_summary', 'module.dashboard:finance', 'money_everywhere_on_one_board'],
                    ['waiting_approvals', 'approval.inbox.index', 'from_approval_centre'],
                ],
            ],
            [
                'no' => '2',
                'title' => 'finance_control_centre',
                'items' => [
                    ['books_integrity_check', 'accounts.integrity', 'whether_ledger_agrees_itself'],
                    ['bank_reconciliation', 'accounts.reconciliation.index', null],
                    ['period_status', 'accounts.period.index', null],
                    ['posting_monitor', 'accounts.control.posting', null],
                    ['exceptions_error_queue', 'governance.error.index', 'error_book_each_stays_until'],
                    ['integration_monitor', null, 'later:engine_platform_management'],
                ],
            ],
            [
                'no' => '3',
                'title' => 'finance_configuration',
                'items' => [
                    ['chart_accounts', 'accounts.coa.index', null],
                    ['account_heads_groups', 'accounts.coa.index', 'same_screen'],
                    ['cost_centres', 'master_data.cost_center.index', null],
                    ['financial_year', 'accounts.year_end.index', 'every_financial_year_year_end'],
                    ['number_series', 'master_data.series.index', null],
                    ['tax_table', 'master_data.tax.index', null],
                    ['accounts_settings', 'accounts.settings', null],
                    ['profit_centres_segments', null, 'later:cost_centres_do_this_for'],
                    ['currency_exchange_rates', null, 'later:screen_there_master_data_currency'],
                    ['automatic_posting_map', null, 'later:accounts_are_fixed_code_for'],
                    ['approval_rules', 'approval.inbox.index', 'from_approval_centre'],
                ],
            ],
            [
                'no' => '4',
                'title' => 'general_ledger_gl',
                'items' => [
                    ['ledger', 'accounts.report.show:ledger', null],
                    ['trial_balance', 'accounts.report.show:trial-balance', null],
                    ['day_book', 'accounts.daybook', null], // ⭐ মালিকের নমুনা v7-এর জার্নাল-খাতা, মেনুর একই পাতা (১৮ নভেম্বর ২০২৬)
                    ['year_end', 'accounts.year_end.index', null],
                    ['period_close_reopen', 'accounts.period.index', null],
                    ['opening_balance', 'inventory.stock.opening', 'opening_balance_stock'],
                    ['account_analysis', 'finance.account_analysis.index', 'movement_one_account_by_month'],
                ],
            ],
            [
                'no' => '5',
                'title' => 'receivables_ar',
                'items' => [
                    ['customer_ledger', 'customer.index', 'transactions_customer_page'],
                    ['dues_list', 'customer.report.show:due-list', null],
                    ['dues_ageing', 'customer.report.show:ageing', null],
                    ['who_paid_how_much', 'customer.report.show:collection', null],
                    ['customers_no_limit', 'customer.report.show:no-limit', null],
                    ['collection_list', 'sales.collection.index', null],
                    ['advance_collection', null, 'later:counter_deposit_receipt_for_now'],
                ],
            ],
            [
                'no' => '6',
                'title' => 'payables_ap',
                'items' => [
                    ['supplier_ledger', 'supplier.index', null],
                    ['payables_list', 'supplier.report.show:payable-list', null],
                    ['payables_ageing', 'supplier.report.show:ageing', null],
                    ['payments', 'purchase.payment.index', null],
                    ['payment_schedule', 'purchase.payment_schedule.index', 'purchase_page_purchase_knows_due'],
                    ['transport_labour_ledger', 'finance.carrier_labour.index', null],
                ],
            ],
            [
                'no' => '7',
                'title' => 'vouchers',
                'items' => [
                    ['receipt_voucher', 'accounts.voucher.index:receipt', null],
                    ['payment_voucher', 'accounts.voucher.index:payment', null],
                    ['journal_voucher', 'accounts.voucher.index:journal', null],
                    ['contra_voucher', 'accounts.voucher.index:contra', null],
                    ['expense_voucher', 'accounts.voucher.index:expense', null],
                    ['expense_page_every_expense_one', 'finance.expense.index', 'recent_waiting_totals_by_account'],
                    ['withdrawal_voucher', 'finance.withdrawal.index', 'made_from_withdrawal_screen'],
                    /* ⭐ ২১ সেপ্টেম্বর ২০২৬ — আর টীকাটাও বদলাল।
                       ⓘ আগে লেখা ছিল "এখন ফেরতের কাগজ দিয়ে", কিন্তু ফেরত
                       মানে মাল নড়ে। ⛔ দাম ভুল বসা বা মাল নষ্ট হয়ে ছাড় —
                       এগুলোতে গুদামে কিছুই বদলায় না, আর ফেরতের কাগজ কাটলে
                       স্টক মিথ্যা বলত। */
                    ['debit_credit_notes', 'accounts.note.cn.index', null],
                    ['voucher_history_audit', 'governance.audit.index', 'from_audit_trail'],
                ],
            ],
            [
                'no' => '8',
                'title' => 'cash_management',
                'items' => [
                    ['cash_book', 'accounts.report.show:cash-book', null],
                    ['cash_till', 'accounts.till.index', null],
                    ['cash_count', 'accounts.count.index', null],
                    ['money_handover', 'accounts.transfer.index', null],
                    ['money_custody', 'accounts.custody', null],
                    ['cash_forecast', 'finance.forecast.cash', '30_60_90_days_from'],
                ],
            ],
            [
                'no' => '9',
                'title' => 'bank_management',
                'items' => [
                    ['bank_book', 'accounts.report.show:bank-book', null],
                    ['cheque_register', 'accounts.cheque.index', 'deposited_cleared_returned'],
                    ['bank_reconciliation', 'accounts.reconciliation.index', null],
                    ['bank_bank_transfer', 'accounts.transfer.index', 'contra'],
                    /* ⭐ ২১ সেপ্টেম্বর ২০২৬।
                       ⓘ আলাদা রুট নেই — দরজাটা মিলকরণের পর্দার ভিতরে, আর সেটা
                       ইচ্ছাকৃত: সাধারণ ইমপোর্ট পর্দায় যেতে লাগে
                       `system_admin.import.manage`, অর্থাৎ নতুন কোম্পানি বসানোর
                       ক্ষমতা — অথচ স্টেটমেন্ট তোলা মাসের রোজকার কাজ।
                       ⚠️ এখান থেকে একটাও দাখিলা বইয়ে যায় না: ব্যাংক "SERVICE
                       CHARGE 230" লিখলে সেটা কোন খাতে যাবে ব্যাংক জানে না। */
                    ['bank_statement_import', 'accounts.reconciliation.index', 'from_reconciliation_page'],
                    ['bank_charges', 'finance.bank_charge.index', null],
                    ['financial_institutions', 'finance.institution.index', 'banks_mfs_insurance_companies_linked'],
                    ['new_institution', 'finance.institution.create', null],
                    ['insurance_policies', 'finance.insurance.index', 'policies_premiums_before_they_expire'],
                    ['new_policy', 'finance.insurance.create', null],
                ],
            ],
            [
                'no' => '10',
                'title' => 'income_management',
                'items' => [
                    ['sales_income_analysis', 'sales.report.show:by-product', null],
                    ['income_by_customer', 'sales.report.show:by-customer', null],
                    ['income_by_brand', 'sales.report.show:by-brand', null],
                    ['income_by_head', 'accounts.report.show:income-by-head', 'mirror_expenses_how_much_income'],
                    // ৪ সেপ্টেম্বর: পাতাটা আগেই ছিল, লাইনটা "বাকি" রয়ে গিয়েছিল
                    ['income_other_than_sales', 'finance.income.index', null],
                ],
            ],
            [
                'no' => '11',
                'title' => 'expense_management',
                'items' => [
                    ['expense_voucher', 'accounts.voucher.index:expense', null],
                    ['cost_centres', 'master_data.cost_center.index', null],
                    ['how_much_which_centre', 'accounts.report.show:by-cost-centre', null],
                    /*
                     * ৪ সেপ্টেম্বর: শ্রেণিগুলো হিসাব-ছকের সন্তান, আর খরচের পাতা
                     * সেগুলো ধরে ধরেই দেখায়। ⭐ একই দিনে পরিবহনের খাতটা **পাঁচ ভাগে
                     * ভাঙা** হয়েছে (জ্বালানি · গাড়ির ভাড়া · লোডিং · আনলোডিং ·
                     * হাম্মালি), তাই শ্রেণিটা এখন সত্যিই কাজের।
                     */
                    ['expense_by_head', 'accounts.report.show:expense-by-head', null],
                    ['expense_approval', 'approval.inbox.index', 'from_approval_centre'],
                ],
            ],
            [
                'no' => '12',
                'title' => 'capital_investment',
                'items' => [
                    ['capital_investment', 'finance.capital.index', 'done_29_august_2026'],
                    ['who_stands_where', 'finance.capital.index', 'same_screen'],
                    // ⭐ চলতি মূলধনের পুরো পাতা — কেবল মালিকের চাবি (finance.working_capital.view; মালিক, ১০ নভেম্বর ২০২৬)
                    ['working_capital_advances_deposits', 'finance.working_capital', 'owner_only_separate_permission'],
                    ['record_new_capital', 'finance.capital.create', '13_september_2026_form_was'],
                    /* ⭐ ২১ সেপ্টেম্বর ২০২৬ — পর্দাটা বানানো হয়ে গেছে। */
                    ['return_investment', 'finance.investment.returns', null],
                    /*
                     * ⛔ লাইনটা "পরের ধাপ" বলত, অথচ পর্দাটা তৈরি — ২২ সেপ্টেম্বর ২০২৬।
                     *
                     * ⓘ [[ProfitDistributionController]], চারটা রুট, নিজের ভিউ ফোল্ডার
                     * আর দুইটা মাইগ্রেশন (`acc_profit_shares`) — সবই ছিল।
                     *
                     * ⚠️ [[EveryFinanceScreenIsOnTheMapTest]] এটা ধরেছিল আর **লাল হয়ে
                     * বসে ছিল** — অর্থাৎ পাহারাটা অন্ধ ছিল না, কেউ চালায়নি। ⛔ আর
                     * ততদিন মানচিত্র কম বলে গেছে: মালিক পড়তেন "অংশীদারি হলে করা হবে",
                     * অথচ কাজটা করাই আছে।
                     */
                    ['profit_sharing', 'finance.profit.index', null],
                ],
            ],
            [
                'no' => '13',
                'title' => 'withdrawal_management',
                'items' => [
                    ['owner_partner_withdrawals', 'finance.withdrawal.index', null],
                    ['withdrawal_request_approval', 'finance.withdrawal.index', 'goes_through_approval_flow_when'],
                    ['withdrawal_limit', 'finance.withdrawal.index', 'same_screen_monthly'],
                    ['withdrawals_against_profit_capital', 'finance.capital.index', 'owner_investor_tab_who_has'],
                    ['withdrawal_statement_by_person', 'finance.withdrawal.index', null],
                    ['record_withdrawal', 'finance.withdrawal.create', null],
                ],
            ],
            [
                'no' => '14',
                'title' => 'loans_leases',
                'items' => [
                    ['loan_list', 'accounts.loan.index', null],
                    ['loan_disbursement', 'accounts.loan.create', null],
                    ['instalment_schedule_repayment', 'accounts.loan.index', null],
                    ['interest_calculation', 'accounts.loan.index', null],
                    ['lease', 'finance.lease.index', null],
                ],
            ],
            /*
             * সঞ্চয় ও বিনিয়োগ — মালিকের নির্দেশে ঋণ থেকে আলাদা।
             *
             * ── কেন '১৪ক', নতুন একটা নম্বর নয় ────────────────────────
             * তেত্রিশটা নম্বর মালিকের নিজের লেখা, আর তিনি ওই তালিকা ধরে
             * কাজ মেলান। মাঝখানে একটা ঢোকালে পরের উনিশটা বিভাগের নম্বর
             * সরে যেত, আর তাঁর কাগজের সাথে পর্দা আর মিলত না।
             *
             * ── কেন ঋণের ঘরে নয় ─────────────────────────────────────
             * তাঁর কথা: *"fd, deposit, সঞ্চয়পত্র ইত্যাদি আলাদাভাবে করতে
             * হবে"*। ঋণ মানে টাকা খাটানো বা নেওয়া; জমা মানে টাকা সরিয়ে
             * রাখা। ঘরগুলোই আলাদা — জামানত আর পুনর্বিবেচনার তারিখ জমায়
             * লাগে না, আর মেয়াদপূর্তি ও কিস্তির দিন ঋণে নেই।
             */
            [
                'no' => '14',
                'sub' => 'a',
                'title' => 'savings_investments',
                'items' => [
                    ['bank_deposits_fd_dps_monthly', 'finance.deposit.index:bank', null],
                    ['savings_certificates', 'finance.deposit.index:national_savings', null],
                    ['bonds', 'finance.deposit.index:bond', null],
                    ['instalments_profit_encashment', 'finance.deposit.index:bank', 'deposit_own_page'],
                    /*
                     * ৪ সেপ্টেম্বর: তিন ইস্যুকারী একসাথে — অর্থের ড্যাশবোর্ডের
                     * "জমা" টালিটা এখানেই নামে।
                     *
                     * ⚠️ টালিটা তিনটার **যোগফল** দেখায়, তাই একটা ইস্যুকারীর পাতায়
                     * নামালে সংখ্যা মিলত না। ⓘ দরজা না থাকলে মানুষ জানেন কিছু নেই;
                     * **ভুল দরজা থাকলে তাঁরা ভুল সংখ্যাটাই বিশ্বাস করেন।**
                     */
                    ['all_deposits_three_issuers_together', 'finance.deposit.all', null],
                    ['new_deposit', 'finance.deposit.create:bank', 'form_for_each_issuer'],
                    /*
                     * ⭐ ২০ সেপ্টেম্বর ২০২৬ — তিনটাই নেমেছে।
                     *
                     * ⓘ ধরনগুলো এখন নিজের পর্দায় যোগ ও সম্পাদনা করা যায়, আর
                     * মেয়াদ ও বন্ধক দুইটাই জমার তালিকার ট্যাব। ⚠️ কেবল আগাম
                     * **খবর পাঠানো** বাকি — পর্দায় গোনা হয়, কিন্তু কেউ না খুললে
                     * কেউ জানে না।
                     */
                    ['deposit_kind_settings', 'finance.deposit_kind.index', null],
                    ['add_new_kind', 'finance.deposit_kind.create', null],
                    ['maturing_soon_30_60_90', 'finance.deposit.index:bank', 'tab_deposit_list'],
                    ['pledged_deposits_against_loans', 'finance.deposit.index:bank', 'tab_deposit_list'],
                    ['how_much_which_institution', 'finance.deposit.index:bank', 'tab_deposit_list'],
                    /*
                     * ⛔ লাইনটা "বাকি" বলত, অথচ খবরটা যায় — ২৩ সেপ্টেম্বর ২০২৬।
                     *
                     * ⓘ [[DueNotices]] আর `abos:money-due` তৈরি ও সূচিতে বসানো
                     * (`a2933e1c`), আর আজ রাতে বিজ্ঞপ্তির ইঞ্জিনটাও ঘণ্টার পাশে
                     * ইমেইল পাঠাতে শিখেছে। ⚠️ টীকাটা লেখা হয়েছিল তার আগে, আর
                     * তারপর কেউ ফিরে এসে কাটেনি।
                     *
                     * ⓘ লিংকটা বিজ্ঞপ্তির সেটিংসে যায়, কারণ খবরটার **নিজের কোনো
                     * পর্দা নেই** — ওটা সূচিতে চলে আর ঘণ্টায় ও ইমেইলে পৌঁছায়।
                     * ⛔ কোনো তালিকা-পাতার দিকে পাঠালে মানচিত্র এমন একটা পর্দার
                     * কথা বলত যা এই কাজটা করে না — আর সেটা "বাকি" লেখার চেয়েও
                     * খারাপ, কারণ ওটা নির্দিষ্ট করে ভুল বলে।
                     */
                    ['advance_notice_maturity', 'notifications.settings', 'runs_schedule_abos_money_due'],
                ],
            ],
            /*
             * হাতধার — মালিকের নির্দেশে ঋণ থেকে সম্পূর্ণ আলাদা।
             *
             * *"এটা ঋণের ধরন হইলে হবে না, এটা টোটালি আলাদা একটা জিনিস।
             * hand loan আলাদা মেনু করো মানে পূর্ণাঙ্গ হিসাব আলাদা।"*
             */
            [
                'no' => '14',
                'sub' => 'b',
                'title' => 'hand_loans',
                'items' => [
                    ['who_owed_who_owes', 'finance.hand_loan.index', null],
                    ['giving_taking_money', 'finance.hand_loan.index', 'person_own_page'],
                    ['marking_as_settled', 'finance.hand_loan.index', null],
                    ['new_hand_loan', 'finance.hand_loan.create', null],
                    /* ⭐ ২১ সেপ্টেম্বর ২০২৬ — হয়ে গেছে।
                       ⓘ আলাদা রুট নেই: জোড়াটা হাতধারের নিজের পাতাতেই বসে,
                       কারণ প্রশ্নটা ঐ ধারের — "এই মানুষটা কি আমাদের গ্রাহক
                       বা সরবরাহকারীও?" ⚠️ আলাদা পর্দা হলে কেউ খুঁজত না। */
                    ['link_party', 'finance.hand_loan.index', 'hand_loan_page'],
                    /* ⓘ উপরের §১৪ক-এর একই কারণ — [[DueNotices]] হাতধারের তাগাদাও পাঠায়। */
                    ['reminders', 'notifications.settings', 'runs_schedule_abos_money_due'],
                ],
            ],
            /*
             * ব্যাংক ঋণ — মালিকের নির্দেশে হাতধার থেকে সম্পূর্ণ আলাদা।
             *
             * ⭐ *"bank loan alada rako"* (১৪ সেপ্টেম্বর ২০২৬)।
             *
             * ⛔ পর্দাটা ১৬ সেপ্টেম্বর বানানো হয়েছিল, কিন্তু মানচিত্রে
             * বসানো হয়নি — আর `test_no_finance_screen_is_missing_from_the_map`
             * ঠিক সেটাই ধরেছে। ⓘ মানচিত্র না থাকলে পর্দাটা থাকে, কিন্তু
             * "ফাইন্যান্সে কী কী আছে" প্রশ্নের উত্তরে সে অদৃশ্য।
             */
            [
                'no' => '14',
                'sub' => 'c',
                'title' => 'bank_loans',
                'items' => [
                    ['facility_list_limits_terms', 'finance.bank_facility.index', null],
                    ['open_new_facility', 'finance.bank_facility.index', 'cc_term_ltr_lease_guarantee'],
                    ['new_facility_form', 'finance.bank_facility.create', null],
                    ['drawing_power', 'finance.bank_facility.index', 'for_cc_from_stock_margin'],
                    ['advance_notice_renewal', 'finance.bank_facility.index', 'shown_separately_above_list'],
                    ['close_facility', 'finance.bank_facility.index', 'facility_own_page'],
                    ['amount_used_outstanding', 'finance.bank_facility.index', 'column_list_counted_from_ledger'],
                ],
            ],
            /*
             * ভাড়ার চুক্তি — গুদাম বা দোকানের অগ্রিম ও মাসিক ভাড়া।
             *
             * ⭐ মালিকের ছক, ৫ সেপ্টেম্বর ২০২৬: *"ভাড়া ৩০ হাজার, অ্যাডভান্স
             * ১২ লাখ, ২০ হাজার নগদে আর বাকি ১০ হাজার অ্যাডভান্স থেকে কাটবে,
             * মেয়াদ দুই বছর।"* আর সাথে: *"চুক্তি কিন্তু ক্যানসেল হয়, আপডেট
             * হয় — সব এডিটের ব্যবস্থা রাখতে হবে।"*
             *
             * ⛔ পর্দাগুলো ৫ সেপ্টেম্বরেই তৈরি হয়েছিল, কিন্তু **মানচিত্রে
             * লেখা হয়নি** — আর [[TheFinanceMapCannotLieTest]] ঠিকই ধরেছে।
             * ⚠️ টেস্টের নিজের বার্তাটাই কারণটা বলে: *"মানচিত্র কম বললে
             * মালিক ভাবেন কাজটা হয়নি — মিথ্যার মতোই ক্ষতিকর।"*
             */
            [
                'no' => '14',
                'sub' => 'd',
                'title' => 'rental_contracts',
                'items' => [
                    /*
                     * ⚠️ সবগুলো `index`-এ, `show`-তে নয়।
                     *
                     * ⓘ `finance.rental.show`-এর URI `finance/rentals/{contract}` —
                     * একটা প্যারামিটার চায়। ⛔ মানচিত্রের পরীক্ষা প্রতিটা রুট
                     * খুলে দেখে, আর প্যারামিটার ছাড়া `route()` ব্যতিক্রম ছোড়ে।
                     *
                     * ⭐ হাতধারের সারিগুলোতেও ঠিক এই ছাঁচ (`hand_loan.index` +
                     * *"মানুষটার নিজের পাতায়"*) — কাজটা যে ভিতরের পাতায় হয়,
                     * সেটা **নোটে** বলা হয়, ভাঙা লিংকে নয়।
                     */
                    ['contract_list_expiry', 'finance.rental.index', null],
                    ['new_rental_contract', 'finance.rental.create', null],
                    ['advance_monthly_rent', 'finance.rental.index', 'contract_own_page'],
                    ['posting_month_rent', 'finance.rental.index', 'cash_deducted_from_advance'],
                    ['changing_terms_adding_advance', 'finance.rental.index', 'contract_own_page'],
                    ['ending_contract_returning_advance', 'finance.rental.index', 'contract_own_page'],
                ],
            ],
            /*
             * ⭐ ভাড়া দেওয়া — আমাদের জায়গা অন্যকে (মালিকের উত্তর ৩, ৬ অক্টোবর ২০২৬; 7d6677e6)।
             *
             * ⛔ পর্দাগুলো সেদিনই এসেছিল, মানচিত্রে লেখা হয়নি — [[EveryFinanceScreenIsOnTheMapTest]] তখন থেকে লাল (১০ অক্টোবর ২০২৬)।
             * ⓘ উপরের "ভাড়ার চুক্তি"-র হুবহু ছাঁচ: ভিতরের পাতার কাজ তালিকার লিংকে, নোটে কোথায়।
             */
            [
                'no' => '14',
                'sub' => 'e',
                'title' => 'letting_out_tenant_contracts',
                'items' => [
                    ['tenant_list_expiry', 'finance.tenancy.index', null],
                    ['new_tenant_contract', 'finance.tenancy.create', null],
                    ['monthly_rent_demand', 'finance.tenancy.index', 'posts_itself_at_start_month'],
                    ['rent_collection_deposit', 'finance.tenancy.index', 'contract_own_page'],
                    ['changing_terms_ending_contract', 'finance.tenancy.index', 'contract_own_page'],
                ],
            ],
            [
                'no' => '15',
                'title' => 'fixed_assets',
                'items' => [
                    ['asset_list', 'accounts.asset.index', null],
                    ['depreciation', 'accounts.asset.index', null],
                    ['asset_disposal', 'accounts.asset.index', null],
                    /* ⭐ ২১ সেপ্টেম্বর ২০২৬ — হয়ে গেছে।
                       ⓘ সম্পদের নিজের পাতা থেকেই সরানো যায়, আর সঞ্চিত
                       অবচয়টাও সাথে যায় — নাহলে নতুন শাখায় জিনিসটা
                       নতুনের দামে বসত। */
                    ['asset_transfer', 'accounts.asset.index', 'asset_page'],
                ],
            ],
            [
                'no' => '16',
                'title' => 'budget',
                'items' => [
                    ['budget_planning', 'finance.budget.index', 'by_account_month_optional_cost'],
                    ['new_budget', 'finance.budget.create', null],
                    ['budget_against_actual', 'finance.budget.actual', 'actual_figures_come_from_ledger'],
                    ['budget_by_department', 'finance.budget.centers', null],
                ],
            ],
            [
                'no' => '17',
                'title' => 'cost_accounting',
                'items' => [
                    ['how_much_which_centre', 'accounts.report.show:by-cost-centre', null],
                    ['product_cost', 'inventory.report.show:stock-summary', 'weighted_average'],

                    // ৪ সেপ্টেম্বর: অর্থের পাতা থেকে সরাসরি — ⚠️ `inventory.cost.view`-এর পিছনে
                    ['money_tied_up_each_product', 'inventory.stock.movement', null],
                    ['which_route_pays', 'sales.report.show:by-customer', null],
                ],
            ],
            [
                'no' => '18',
                'title' => 'project_accounting',
                'items' => [
                    /* ⭐ ২১ সেপ্টেম্বর ২০২৬।
                       ⚠️ খতিয়ানে আলাদা `project_id` কলাম বসানো হয়নি: প্রতিটা
                       সারি হ্যাশ-শিকলে বাঁধা, আর সই করা ঘরের তালিকায় নতুন নাম
                       ঢোকালে **আগের প্রতিটা সারির হ্যাশ অবৈধ** হয়ে যেত — খাতা
                       "বদলানো হয়েছে" বলে চিৎকার করত, অথচ কিছুই বদলায়নি।
                       ⓘ তাই বিদ্যমান খরচের কেন্দ্র মাত্রাটাই ব্যবহার করা; ডিপোতে
                       প্রকল্প আর খরচের কেন্দ্র একই জিনিস। প্রকল্পকে সত্যিই আলাদা
                       মাত্রা বানানো মালিকের সিদ্ধান্ত, আর তার সাথে শিকলের একটা
                       যুগ-বদল লাগবে। */
                    ['ledger_by_project', 'accounts.report.show:project-ledger', null],
                ],
            ],
            [
                'no' => '19',
                'title' => 'tax_vat',
                'items' => [
                    ['tax_table', 'master_data.tax.index', null],
                    ['tax_calculation_posting', 'accounts.report.show:ledger', 'posted_bill'],
                    ['mushak_challan', null, 'later:be_matched_nbr_format'],
                    ['nbr_reporting', null, 'later:be_matched_nbr_format'],
                ],
            ],
            [
                'no' => '20',
                'title' => 'treasury',
                'items' => [
                    ['fund_planning', 'finance.forecast.cash', '30_60_90_days_from'],
                    ['investing_surplus_funds', null, 'later'],
                ],
            ],
            [
                'no' => '21',
                'title' => 'intercompany',
                'items' => [
                    ['transfer_between_branches', 'inventory.transfer.index', 'stock_transfer'],
                    ['intercompany_reconciliation', 'accounts.inter_company.index', 'both_books_written_together'],
                ],
            ],
            [
                'no' => '22',
                'title' => 'consolidated_statements',
                'items' => [
                    ['consolidated_group_accounts', 'accounts.group_report', 'every_company_and_the_total'],
                ],
            ],
            [
                'no' => '23',
                'title' => 'planning_analysis',
                'items' => [
                    ['forecasts_scenarios', 'finance.forecast.scenarios', null],
                ],
            ],
            [
                'no' => '24',
                'title' => 'month_year_end',
                'items' => [
                    ['period_close', 'accounts.period.index', null],
                    ['year_end', 'accounts.year_end.index', null],
                    ['month_end_checklist', 'accounts.control.month_end', null],
                ],
            ],
            [
                'no' => '25',
                'title' => 'finance_governance',
                'items' => [
                    ['audit_trail', 'governance.audit.index', 'old_new_values'],
                    ['who_can_do_what', 'system_admin.role.index', 'roles_permissions'],
                    // ৪ সেপ্টেম্বর: কে কী অনুমোদন করেন — অর্থের পাতা থেকে
                    ['approval_table', 'approval.flow.index', null],
                    ['policy_management', null, 'later'],
                ],
            ],
            [
                'no' => '26',
                'title' => 'finance_integration',
                'items' => [
                    ['sales_ledger', 'accounts.report.show:ledger', 'as_soon_as_bill_confirmed'],
                    ['purchase_ledger', 'accounts.report.show:ledger', 'as_soon_as_bill_confirmed'],
                    ['stock_ledger', 'accounts.report.show:ledger', 'as_soon_as_goods_move'],
                    ['bank_tax_api', null, 'later:platform_management'],
                ],
            ],
            [
                'no' => '27',
                'title' => 'ai_finance',
                'items' => [
                    ['ocr_smart_posting_fraud_detection', null, 'later:owner_after_two_months_november'],
                ],
            ],
            [
                'no' => '28',
                'title' => 'compliance_audit',
                'items' => [
                    ['audit_trail', 'governance.audit.index', null],
                    ['books_integrity_check', 'accounts.integrity', null],
                    ['export_log', 'governance.export.index', 'who_downloaded_what'],
                    ['document_retention_policy', 'governance.retention.index', 'what_kept_how_long_exactly'],
                ],
            ],
            [
                'no' => '29',
                'title' => 'reports',
                'items' => [
                    ['day_book', 'accounts.daybook', null], // ⭐ মালিকের নমুনা v7-এর জার্নাল-খাতা, মেনুর একই পাতা (১৮ নভেম্বর ২০২৬)
                    ['cash_book', 'accounts.report.show:cash-book', null],
                    ['bank_book', 'accounts.report.show:bank-book', null],
                    ['ledger', 'accounts.report.show:ledger', null],
                    ['trial_balance', 'accounts.report.show:trial-balance', null],
                    /*
                     * ⓘ তিনটাই নিজের দরজার নামে — ২ অক্টোবর ২০২৬। ঠিকানা হুবহু আগেরটাই (`/accounts/reports/profit-loss`),
                     * কেবল নামটা বদলাল: স্লাগের সাক্ষী মেনু-সারি, আর মেনু এই তিনটাকে নিজের নামেই ডাকে ([[MapEngine::exists()]])।
                     */
                    ['profit_loss', 'accounts.report.final.profit_loss', null],
                    ['balance_sheet', 'accounts.balance_sheet', null],
                    ['cash_flow', 'accounts.report.final.cash_flow', null],
                    ['collection_list', 'accounts.report.show:inflow', null],
                    ['how_much_which_centre', 'accounts.report.show:by-cost-centre', null],
                    ['withdrawal_report', 'finance.withdrawal.index', 'who_took_how_much_by'],
                    ['budget_report', 'finance.budget.report', null],
                ],
            ],
            [
                'no' => '30',
                'title' => 'analytics',
                'items' => [
                    ['finance_metrics', 'finance.cfo', 'cash_receivables_payables_liquidity_one'],
                ],
            ],
            [
                'no' => '31',
                'title' => 'monitoring',
                'items' => [
                    ['books_integrity_check', 'accounts.integrity', null],
                    ['failed_posting_queue', 'accounts.control.failed', null],
                    ['background_jobs_alerts', 'accounts.control.jobs', 'schedule_queue_failed_jobs_last'],
                ],
            ],
            [
                'no' => '32',
                'title' => 'settings',
                'items' => [
                    ['accounts_settings', 'accounts.settings', null],
                    ['control_panel', 'system_admin.control-panel', 'switch_for_every_field'],
                    ['notification_settings', 'notifications.settings', 'who_gets_which_notice_your'],
                ],
            ],
            [
                'no' => '33',
                'title' => 'supporting_work',
                'items' => [
                    ['import_export', 'governance.export.index', null],
                    ['recount_balances', 'accounts.integrity', null],
                    ['realign_number_series', 'accounts.control.numbers', 'screen_for_abos_catch_up'],
                    ['find_repair_duplicates', 'accounts.control.duplicates', 'it_finds_them_repair_by'],
                ],
            ],
        ];
    }

    /**
     * এই লাইনটার ঠিকানা — না থাকলে নাল।
     *
     * ── কেন `:` দিয়ে প্যারামিটার ─────────────────────────────────────
     * রিপোর্টগুলো একটাই রুট, স্লাগ বদলায় (`accounts.report.show:ledger`)।
     * প্রতিটার জন্য আলাদা রুট বানানোর চেয়ে এক জায়গায় লিখে এখানে ভাগ
     * করে নেওয়া সস্তা, আর তালিকাটাও পড়া যায়।
     */
    public static function urlFor(?string $route): ?string
    {
        /*
         * ⭐ এখন মানচিত্রের ইঞ্জিন বলে — ২ অক্টোবর ২০২৬, মালিক: *"ফিন্যান্স মানচিত্রের মতো সব জায়গায়"*।
         *
         * ⓘ লেখার রীতি একই (`রুট:প্যারামিটার`), আর প্যারামিটারের নাম এখন রুট নিজেই বলে — আগের তিনটা হাতে লেখা
         * নিয়ম (`slug`, `type`, ক্রমিক) আর লাগে না। ⛔ পার্থক্য একটাই: প্যারামিটারের একজন সাক্ষী চাই (রুটের বাঁধন বা
         * কোনো মডিউলের মেনু-সারি) — নাহলে নামহীন স্লাগও "হয়েছে" লেখা হত ([[MapEngine::exists()]])।
         */
        return app(MapEngine::class)->urlFor($route);
    }

    /**
     * কয়টা হয়েছে, কয়টা বাকি।
     *
     * ── কেন লাইন গোনা হয়, বিভাগ নয় ──────────────────────────────────
     * বিভাগ গুনলে "৩৩-এর ১৬" শোনায় ভালো, কিন্তু একটা বিভাগে দশটা লাইন
     * আর অন্যটায় একটা। লাইন গুনলে সংখ্যাটা সত্যিকারের কাজের অনুপাত
     * বলে — আর ওটাই মালিক জানতে চেয়েছেন।
     *
     * ── "পরের ধাপ", ২০ সেপ্টেম্বর ২০২৬ ─────────────────────────────────
     * মালিক: *"bachai koro kongulo jororin rater modho ses hobe"*। যে লাইন
     * জেনেশুনে পরে রাখা হয়েছে, তার টীকা শুরু হয় [[self::LATER]] দিয়ে, আর
     * সেগুলো আলাদা গোনা হয়। ⛔ মোট থেকে বাদ নয়: তাহলে শতাংশটা মিথ্যা
     * বলত যে কাজ শেষ।
     *
     * @return array{done: int, total: int, later: int}
     */
    public static function tally(): array
    {
        $done = 0;
        $total = 0;
        $later = 0;

        foreach (self::sections() as $section) {
            foreach ($section['items'] as $item) {
                $total++;

                if ($item[1] !== null && self::urlFor($item[1]) !== null) {
                    $done++;
                } elseif (self::isLater($item)) {
                    $later++;
                }
            }
        }

        return ['done' => $done, 'total' => $total, 'later' => $later];
    }

    /** জেনেশুনে পরের ধাপে রাখা লাইন — টীকার শুরু দেখে। */
    public static function isLater(array $item): bool
    {
        return $item[1] === null && is_string($item[2] ?? null) && str_starts_with($item[2], (string) __('finance::plan.later'));
    }
}
