<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Dashboard;

use App\Core\Contracts\DashboardWidgets;
use App\Core\Dashboard\Widget;
use App\Core\Services\DataScope;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\LedgerEntry;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\MoneyTransfer;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\AccountsFacts;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * টাকার সংখ্যাগুলো হোম পর্দায়।
 *
 * ── কেন এগুলো খতিয়ান থেকে ───────────────────────────────────────────
 * বকেয়া মানে "গ্রাহকদের কাছে কত পাওনা" — সেটা বিলের যোগফল নয়, বিল
 * বিয়োগ আদায় বিয়োগ ফেরত বিয়োগ ছাড়। ওই হিসাবটা খতিয়ানেই আছে, আর
 * সেখান থেকে না নিলে একদিন দুইটা সংখ্যা তৈরি হত — একটা হোম পর্দায়,
 * একটা রেওয়ামিলে।
 */
final class AccountsWidgets implements DashboardWidgets
{
    /** @return list<Widget> */
    public static function widgets(): array
    {
        // ⓘ হোমের "বাজারে বকেয়া" এখন গ্রাহক মডিউলের ([[CustomerWidgets::owedByCustomers()]], ৬ অক্টোবর ২০২৬)
        return self::base();
    }

    /** @return list<Widget> */
    private static function base(): array
    {
        return [
            /*
             * হাতে ও ব্যাংকে মোট — একটা সংখ্যা, নিচে ভাগ।
             *
             * ── কেন দুইটা কার্ড এক করা হলো ──────────────────────────
             * আগে "হাতে নগদ" ও "ব্যাংকে" আলাদা দুইটা কার্ড ছিল, আর
             * মালিকের আসল প্রশ্নটা — "আমার কত টাকা আছে" — কোথাও লেখা
             * ছিল না; দুইটা যোগ করতে হত মাথায়। কার্ড দুইটার একটা
             * শূন্য হলে (এই ডিপোয় ব্যাংক শূন্য) পর্দায় বড় করে একটা
             * শূন্য বসে থাকত, যেটা কিছুই বলে না।
             *
             * ভাগটা হারায় না — নিচে তিনটা ঘরে থেকে যায়, আর ক্লিক করলে
             * নগদ কাউন্টারের তালিকা খোলে (নিয়ম ১)।
             *
             * ── "পথে" কেন এখনো শূন্য ────────────────────────────────
             * হস্তান্তর করা টাকা এখনো দাতার টিলেই গোনা হয়, কারণ
             * Cash in Transit খাতটা এখনো বানানো হয়নি (তালিকার ৮ক)।
             * ঘরটা তবু রাখা: ওটা বসলে সংখ্যাটা নিজে থেকেই ভরবে, আর
             * ততদিন "পথে কিছু নেই" কথাটাও একটা উত্তর।
             */
            new Widget(
                group: 'today',
                label: __('accounts::dashboard.money_on_hand'),
                // ⭐ MFS-ও মোটে — আগে বাদ পড়ত, আর বিকাশের টাকা কোথাও দেখা যেত না (মালিক, ২৯ সেপ্টেম্বর ২০২৬)
                value: Money::format(bcadd(bcadd(self::cashInHand(), self::mfsBalance(), 4), self::bankBalance(), 4)),
                href: route('accounts.till.index'),
                permission: 'accounts.till.view',
                tone: 'money',
                sort: 30,
                icon: 'wallet',
                parts: [
                    __('accounts::dashboard.cash_in_hand') => Money::format(self::cashInHand()),
                    __('accounts::dashboard.mfs_balance') => Money::format(self::mfsBalance()),
                    __('accounts::dashboard.bank_balance') => Money::format(self::bankBalance()),
                    __('accounts::dashboard.in_transit') => Money::format(self::inTransit()),
                ],
                tiles: self::todayTiles(),
            ),

            new Widget(
                group: 'month',
                label: __('core.accounting.receivable'),
                value: Money::format(self::receivable()),
                href: AccountsFacts::ledgerDoor(StandardChart::RECEIVABLE),
                permission: 'accounts.view',
                tone: 'money',
                sort: 30,
            ),

            new Widget(
                group: 'month',
                label: __('core.accounting.payable'),
                value: Money::format(self::balanceOf(StandardChart::PAYABLE)),
                href: AccountsFacts::ledgerDoor(StandardChart::PAYABLE),
                permission: 'accounts.view',
                tone: 'money',
                sort: 40,
            ),

            /*
             * খসড়া ভাউচার কোনো হিসাবে নেই।
             *
             * লেখা হয়েছে, পোস্ট হয়নি — অর্থাৎ টাকাটা খাতায় ওঠেনি। মাস
             * শেষে রেওয়ামিল না মেলার সবচেয়ে সাধারণ কারণ এটাই।
             */
            new Widget(
                group: 'todo',
                label: __('accounts::dashboard.draft_vouchers'),
                value: (string) Voucher::query()->draft()->count(),
                href: route('accounts.dashboard'),
                permission: 'accounts.view',
                tone: 'warn',
                sort: 40,
                icon: 'receipt',
            ),

            /*
             * অপেক্ষমাণ হস্তান্তর — টাকা এখনো দাতার হাতে।
             *
             * যতক্ষণ গ্রহীতা নিশ্চিত করেননি ততক্ষণ দায়টা যিনি দিয়েছেন
             * তাঁরই। ভুলে গেলে দুইজনের কেউই জানে না টাকাটা কার কাছে।
             */
            new Widget(
                group: 'todo',
                label: __('accounts::dashboard.pending_transfers'),
                value: (string) self::inView(MoneyTransfer::query()->pending(), 'money_transfers.branch_id')->count(),
                href: route('accounts.transfer.index', ['status' => DocumentStatus::DRAFT]),
                permission: 'accounts.transfer.create',
                tone: 'warn',
                sort: 50,
                icon: 'handover',
            ),
        ];
    }

    /**
     * ⭐ টাকার বাক্সের নিচে "আজ এসেছে" আর "আজ গেছে" (মালিকের অনুমোদিত নকশা, ২০ অক্টোবর ২০২৬)।
     *
     * ⓘ ফোনের আজকের পাতার একই উৎস ([[DashboardTodayController]]-এর `inflow`): [[AccountsFacts::moneyFlowBetween()]] আজ থেকে
     * আজ — নগদ, ব্যাংক, MFS মিলিয়ে, নিজের মধ্যে স্থানান্তর বাদ; `in` এসেছে, `out` গেছে।
     * ⛔ একই চাবি `accounts.view` — চাবি না থাকলে ঘর দুইটাই নেই, শূন্য নয়।
     *
     * @return list<array{label: string, value: string, sign: string, tone: string}>
     */
    private static function todayTiles(): array
    {
        if (! auth()->user()?->can('accounts.view')) {
            return [];
        }

        $today = \Illuminate\Support\Carbon::today()->toDateString();
        $flow = app(\App\Modules\Accounts\Services\AccountsFacts::class)->moneyFlowBetween($today, $today);

        return [
            ['label' => __('accounts::dashboard.today_in'), 'value' => Money::format($flow['in']), 'sign' => '+', 'tone' => 'in'],
            ['label' => __('accounts::dashboard.today_out'), 'value' => Money::format($flow['out']), 'sign' => '−', 'tone' => 'out'],
        ];
    }

    /** ⓘ public — ফোনের "আজকের সংখ্যা" ([[DashboardTodayController]]) এটাই ডাকে, নিজে গোনে না। */
    public static function cashInHand(): string
    {
        /*
         * ⭐ দেখার শাখা (২৯ সেপ্টেম্বর ২০২৬) — টিল ধরে, সারি ধরে নয়: শাখার টিল
         * কেবল নিজের শাখায়, কোম্পানি-স্তরের টিল (শাখাহীন) কেবল "সব শাখা"-তে।
         * ⓘ টিলের জের গোটাটাই — টিলের পর্দার সংখ্যার সাথে মেলে।
         */
        return self::sumOf(self::inView(CashTill::query()->active(), 'cash_tills.branch_id')->pluck('account_id')->all());
    }

    public static function mfsBalance(): string
    {
        return self::sumOf(Account::query()->ofMoneyKind(Account::MFS)->pluck('id')->all(), true);
    }

    /**
     * ⭐ MFS-এর প্রতিটা খাত আর তার জের — ফোনের হোমে MFS-এ চাপলে (মালিক, ২০ অক্টোবর ২০২৬: "MFS-এ কত আছে দেখায় না")।
     * [[mfsBalance()]]-এর একই খাত, একই শাখা-ছাঁকনি, একই হিসাব — তাই সারির যোগফল ঠিক সেই মোট, পয়সা পর্যন্ত।
     *
     * @return list<array{name: string, balance: string}>
     */
    public static function mfsAccounts(): array
    {
        $accounts = Account::query()->ofMoneyKind(Account::MFS)->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn']);

        if ($accounts->isEmpty()) {
            return [];
        }

        $sums = self::inView(LedgerEntry::query()->whereIn('account_id', $accounts->pluck('id')->all()), 'ledger_entries.branch_id')
            ->groupBy('account_id')
            ->selectRaw('account_id, COALESCE(SUM(debit), 0) as d, COALESCE(SUM(credit), 0) as c')
            ->get()
            ->keyBy('account_id');

        return $accounts->map(fn (Account $account) => [
            'name' => $account->name(),
            'balance' => bcsub((string) ($sums[$account->id]->d ?? '0'), (string) ($sums[$account->id]->c ?? '0'), 4),
        ])->values()->all();
    }

    public static function bankBalance(): string
    {
        // ⛔ কেবল ব্যাংক — MFS আলাদা সংখ্যা, একসাথে গুনলে দুইটাই মিথ্যা
        return self::sumOf(Account::query()->ofMoneyKind(Account::BANK)->pluck('id')->all(), true);
    }

    /**
     * পথে থাকা টাকা — দেওয়া হয়েছে, এখনো গ্রহণ হয়নি।
     *
     * ── কেন খতিয়ান থেকে নয় ──────────────────────────────────────────
     * হস্তান্তর গ্রহণের আগে খতিয়ানে কিছুই বসে না (দুই ধাপের নকশা), তাই
     * এই টাকাটার কোনো খাত নেই — সে এখনো দাতার টিলের ব্যালেন্সেই গোনা
     * হচ্ছে। অর্থাৎ সংখ্যাটা আপাতত দলিল থেকে আসে, খাত থেকে নয়।
     *
     * Cash in Transit খাতটা বসলে (তালিকার ৮ক) এটাই ওই খাতের ব্যালেন্স
     * হবে আর যোগফলে দুইবার গোনা বন্ধ হবে। ততদিন এটা "কার হাতে পথে
     * কত" প্রশ্নের সৎ উত্তর, শুধু খাতায় আলাদা করা নেই।
     */
    public static function inTransit(): string
    {
        return Money::sumOf(
            self::inView(MoneyTransfer::query()->pending(), 'money_transfers.branch_id')->get(),
            fn (MoneyTransfer $transfer) => $transfer->amount,
        );
    }

    /**
     * ⭐ বকেয়া — হোমের ছাঁকনিতে এলাকা বাছা থাকলে কেবল সেই এলাকার গ্রাহকের খাতা (মালিক, ৪ অক্টোবর ২০২৬)।
     * ⓘ বকেয়া গ্রাহকের, বিলের নয় — গুদাম বা SR একে বদলায় না ([[HomeFilter::dueCustomers()]])।
     */
    private static function receivable(): string
    {
        $customers = \App\Core\Dashboard\HomeFilter::current()?->dueCustomers();

        if ($customers === null) {
            return self::balanceOf(StandardChart::RECEIVABLE);
        }

        return bcadd((string) (self::inView(LedgerEntry::query(), 'ledger_entries.branch_id')
            ->where('party_type', 'customer')
            ->whereIn('party_id', $customers ?: [0])
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as net')
            ->value('net') ?? '0'), '0', 4);
    }

    private static function balanceOf(string $code): string
    {
        // ⭐ দেখার জের — এক শাখা বাছা থাকলে সেটা, "সব শাখা"-তে মানুষের নাগাল (অডিট ⛔১১, ৬ অক্টোবর ২০২৬; [[Account::balanceInView()]])
        return StandardChart::find($code)?->balanceInView() ?? '0';
    }

    /**
     * ⭐ দেখার শাখা — হেডারে যা বাছা (২৯ সেপ্টেম্বর ২০২৬)।
     *
     * একটা শাখা বাছা থাকলে কেবল সেটা, শাখাহীন সারি ছাড়া; "সব শাখা"-তে নাগাল,
     * শাখাহীনসহ ([[DataScope::viewBranchIds()]])। ⛔ কেবল দেখানোর সংখ্যায় —
     * টাকার যাচাইয়ে (টিল শূন্যের নিচে নয়, বাকির সীমা) গোটা কোম্পানিই সত্যি।
     *
     * @template T of Builder
     *
     * @param  T  $query
     * @return T
     */
    private static function inView(Builder $query, string $column): Builder
    {
        return app(DataScope::class)->inView($query, $column);
    }

    /**
     * কয়েকটা খাতের মোট ব্যালেন্স — এক কোয়েরিতে, প্রারম্ভিক সহ।
     *
     * ⓘ `$byBranch` — ব্যাংক আর MFS-এর খাত কোম্পানির, তাই সারি ধরে শাখা
     * ছাঁকা হয়; টিল আগেই শাখা ধরে বাছা, তাই তার সারিতে আর নয়।
     *
     * @param  list<int>  $accountIds
     */
    private static function sumOf(array $accountIds, bool $byBranch = false): string
    {
        if ($accountIds === []) {
            return '0';
        }

        $row = LedgerEntry::query()
            ->whereIn('account_id', $accountIds)
            ->when($byBranch, fn ($q) => self::inView($q, 'ledger_entries.branch_id'))
            ->selectRaw('COALESCE(SUM(debit), 0) as d, COALESCE(SUM(credit), 0) as c')
            ->first();

        /* খোলার জের এখন খতিয়ানেই — এখানে যোগ করলে দ্বিগুণ হত
           ([[OpeningBalanceService]], ২৯ আগস্ট ২০২৬) */
        return bcsub((string) ($row->d ?? 0), (string) ($row->c ?? 0), 4);
    }
}
