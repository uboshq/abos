<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Services;

use App\Core\Contracts\LeaseCash;
use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\UserDataScope;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\FixedAsset;
use App\Modules\Accounts\Models\Voucher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিলম্বিত কর (IAS 12) — খাতার অঙ্ক আর করের অঙ্কের সাময়িক পার্থক্য × করের হার (২ জানুয়ারি ২০২৭)।
 *
 * ── কী গোনা হয় (স্থিতিপত্র পদ্ধতি, IAS 12.15, 12.24) ──────────────────────────
 *   · স্থায়ী সম্পদ: খাতার মূল্য − করের অবশিষ্ট মূল্য ([[AssetTaxService::schedule()]]); শ্রেণিতে করের হার না থাকলে বাদ, কয়টা বাদ পাতায় লেখা
 *   · ইজারা: ব্যবহারাধিকার সম্পদ করযোগ্য, ইজারার দায় কর্তনযোগ্য (IAS 12.22A)
 *   · পাওনার ক্ষতির ভাতা আর গ্র্যাচুইটির দায়: করে খরচ ধরা হয় সত্যি বাদ গেলে বা দিলে, তাই কর্তনযোগ্য
 *   · অব্যবহৃত করের লোকসান: মানুষ লেখেন, রিটার্ন থেকে (IAS 12.34)
 *
 * ── কী খাতায় বসে ───────────────────────────────────────────────────────────
 * এক কোম্পানি এক কর-কর্তৃপক্ষ, তাই নিট (IAS 12.74): ধনাত্মক হলে দায়, ঋণাত্মক হলে সম্পদ — আর সম্পদ কেবল সেটিং চালু থাকলে (সামনে
 * করযোগ্য লাভ সম্ভাব্য, IAS 12.24); বন্ধ থাকলে অঙ্কটা পাতায় "ধরা হয়নি"। পুনর্মূল্যায়নের উদ্বৃত্তের কর স্বত্বে (IAS 12.61A), বাকিটা খরচে।
 *
 * ⓘ আলাদা কোনো টেবিল নেই: লক্ষ্য − খাতায় যা আছে = জাবেদা, [[ReceivableCreditLoss]]-এর মতো; তাই দুইবার চাপলে দ্বিতীয়বার কিছু থাকে না।
 * ⓘ বিক্রি হওয়া সম্পদের উদ্বৃত্ত নিজের খাতেই থাকে, তাই তার করের অংশও থাকে।
 * ⛔ এখানে পোস্ট হয় না — খসড়া জাবেদা, ভাউচারের নিজের পথে পাকা।
 */
final class DeferredTaxService
{
    public const RATE = 'accounts.tax.deferred_rate';

    public const TAKE_ASSET = 'accounts.tax.deferred_asset';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly AssetTaxService $assetTax,
        private readonly LeaseCash $leases,
        private readonly VoucherService $vouchers,
        private readonly VoucherApproval $approval,
    ) {}

    public function rate(): string
    {
        $rate = (string) $this->settings->get(self::RATE, 0);

        return is_numeric($rate) && bccomp($rate, '0', 4) > 0 && bccomp($rate, '100', 4) <= 0 ? bcadd($rate, '0', 4) : '0';
    }

    /** শেষ হওয়া আয়বর্ষের শেষ দিন — দিন না বললে এটাই */
    public function lastYearEnd(): Carbon
    {
        return $this->assetTax->yearOf(now())[0]->copy()->subDay();
    }

    /**
     * @return array<string, mixed>
     */
    public function position(Carbon|string $on, string $losses = '0'): array
    {
        $this->assertWholeCompany();
        [, $end] = $this->assetTax->yearOf($on);

        if ($end->isFuture()) {
            throw ValidationException::withMessages(['as_of' => __('accounts::deferred_tax.refuse.year_running', ['date' => $end->toDateString()])]);
        }

        $asOf = $end->toDateString();
        $rate = $this->rate();
        $assets = $this->assets($end);
        $lease = $this->leases->carryingOn($asOf);
        $held = $this->balances($asOf, [
            StandardChart::LOSS_ALLOWANCE, StandardChart::GRATUITY_LIABILITY,
            StandardChart::DEFERRED_TAX_ASSET, StandardChart::DEFERRED_TAX_LIABILITY, StandardChart::DEFERRED_TAX_ON_SURPLUS,
        ]);

        // ⓘ পার্থক্য: ধনাত্মক = পরে কর দিতে হবে, ঋণাত্মক = পরে কর কমবে
        $rows = [
            $this->row('assets', $assets['book'], $assets['tax'], bcsub($assets['book'], $assets['tax'], 2)),
            $this->row('lease_asset', $lease['asset'], '0', $lease['asset']),
            $this->row('lease_liability', $lease['liability'], '0', bcmul($lease['liability'], '-1', 2)),
            $this->row('loss_allowance', bcmul($held[StandardChart::LOSS_ALLOWANCE], '-1', 2), '0', $held[StandardChart::LOSS_ALLOWANCE]),
            $this->row('gratuity', bcmul($held[StandardChart::GRATUITY_LIABILITY], '-1', 2), '0', $held[StandardChart::GRATUITY_LIABILITY]),
            $this->row('losses', '0', $losses, bcmul($losses, '-1', 2)),
        ];
        $difference = '0';

        foreach ($rows as &$row) {
            $row['tax'] = $this->percent($row['difference'], $rate);
            $difference = bcadd($difference, $row['difference'], 2);
        }
        unset($row);

        $net = $this->percent($difference, $rate);
        $isAsset = bccomp($net, '0', 2) < 0;
        $notTaken = $isAsset && ! (bool) $this->settings->get(self::TAKE_ASSET, false);

        // ⓘ চারটাই Dr − Cr চিহ্নে: সম্পদ +, দায় −, স্বত্বের বিপরীত অংশ +
        $target = [
            StandardChart::DEFERRED_TAX_ASSET => $isAsset && ! $notTaken ? bcmul($net, '-1', 2) : '0.00',
            StandardChart::DEFERRED_TAX_LIABILITY => $isAsset ? '0.00' : bcmul($net, '-1', 2),
            StandardChart::DEFERRED_TAX_ON_SURPLUS => $this->percent($assets['surplus'], $rate),
        ];
        $change = [];
        $toExpense = '0';

        foreach ($target as $code => $amount) {
            $change[$code] = bcsub($amount, $held[$code], 2);
            $toExpense = bcsub($toExpense, $change[$code], 2);
        }

        $change[StandardChart::DEFERRED_TAX_EXPENSE] = $toExpense;

        return [
            'as_of' => $asOf, 'rate' => $rate, 'rows' => $rows, 'difference' => $difference, 'net' => $net,
            'not_taken' => $notTaken ? bcmul($net, '-1', 2) : '0.00',
            'target' => $target, 'held' => $held, 'change' => $change,
            'nothing_to_book' => collect($change)->every(fn (string $c) => bccomp($c, '0', 2) === 0),
            'without_rate' => $assets['without_rate'],
        ];
    }

    /** তফাতের খসড়া জাবেদা, আয়বর্ষের শেষ দিনে; সইয়ের ছক থাকলে সোজা অনুমোদনে */
    public function draft(Carbon|string $on, string $losses = '0'): Voucher
    {
        return DB::transaction(function () use ($on, $losses): Voucher {
            // ⓘ একসাথে দুইবার চাপলে দ্বিতীয়জন প্রথমের খসড়া দেখে থামে
            DB::table('companies')->where('id', CompanyContext::id())->lockForUpdate()->value('id');

            if (bccomp($this->rate(), '0', 4) === 0) {
                throw ValidationException::withMessages(['as_of' => __('accounts::deferred_tax.refuse.no_rate')]);
            }

            $position = $this->position($on, $losses);
            $accounts = [];

            foreach (array_keys($position['change']) as $code) {
                $accounts[$code] = StandardChart::accountFor((string) $code);
            }

            $this->assertNoneWaiting($accounts);

            if ($position['nothing_to_book']) {
                throw ValidationException::withMessages(['as_of' => __('accounts::deferred_tax.refuse.nothing')]);
            }

            $narration = __('accounts::deferred_tax.narration', ['date' => $position['as_of'], 'rate' => $this->plain($position['rate'])]);
            $lines = [];

            foreach ($position['change'] as $code => $amount) {
                if (bccomp($amount, '0', 2) === 0) {
                    continue;
                }

                $lines[] = [
                    'account_id' => $accounts[$code]->id, 'narration' => $narration,
                    'debit' => bccomp($amount, '0', 2) > 0 ? $amount : '0',
                    'credit' => bccomp($amount, '0', 2) < 0 ? ltrim($amount, '-') : '0',
                ];
            }

            $voucher = $this->vouchers->create([
                'type' => Voucher::JOURNAL, 'is_adjusting' => true, 'trx_date' => $position['as_of'], 'narration' => $narration,
            ], $lines);
            $this->approval->stopping($voucher);

            return $voucher;
        });
    }

    public function plain(string $rate): string
    {
        return str_contains($rate, '.') ? rtrim(rtrim($rate, '0'), '.') : $rate;
    }

    /**
     * @return array{book: string, tax: string, surplus: string, without_rate: int}
     */
    private function assets(Carbon $end): array
    {
        $sum = ['book' => '0', 'tax' => '0', 'surplus' => '0', 'without_rate' => 0];
        $all = FixedAsset::acrossBranches()->with('category')->where('status', '!=', FixedAsset::AWAITING)
            ->whereDate('acquired_on', '<=', $end->toDateString())->get();

        foreach ($all as $asset) {
            $gone = $asset->disposed_on !== null && $asset->disposed_on->lte($end);

            if ($asset->category?->tax_rate === null) {
                $sum['without_rate'] += $gone ? 0 : 1;

                continue;
            }

            $surplus = (string) ($asset->postedEvents($end)->sum('surplus_change') ?: '0');
            $sum['surplus'] = bcadd($sum['surplus'], $surplus, 4);

            if ($gone) {
                continue;
            }

            $book = $asset->bookValue($end);
            $years = $this->assetTax->schedule($asset, $end);
            $last = end($years);
            $sum['book'] = bcadd($sum['book'], $book, 4);
            // ⓘ এখনো ব্যবহারে আসেনি — করেও কেনা দামেই
            $sum['tax'] = bcadd($sum['tax'], $last === false ? $book : $last['closing_wdv'], 4);
        }

        return [
            'book' => Money::round($sum['book'], 2), 'tax' => Money::round($sum['tax'], 2),
            'surplus' => Money::round($sum['surplus'], 2), 'without_rate' => $sum['without_rate'],
        ];
    }

    /**
     * @param  list<string>  $codes
     * @return array<int|string, string> কোড => Dr − Cr, দুই দশমিকে (ⓘ কেবল অঙ্কের কোড PHP পূর্ণসংখ্যার চাবি বানায়)
     */
    private function balances(string $asOf, array $codes): array
    {
        $net = DB::table('ledger_entries as e')->join('accounts as a', 'a.id', '=', 'e.account_id')
            ->where('e.company_id', CompanyContext::id())->whereIn('a.code', $codes)->whereDate('e.trx_date', '<=', $asOf)
            ->groupBy('a.code')->selectRaw('a.code, SUM(e.debit - e.credit) as net')->pluck('net', 'code');
        $found = [];

        foreach ($codes as $code) {
            $found[$code] = Money::round((string) ($net[$code] ?? '0'), 2);
        }

        return $found;
    }

    /** @return array{key: string, book: string, tax_base: string, difference: string} */
    private function row(string $key, string $book, string $base, string $difference): array
    {
        return ['key' => $key, 'book' => bcadd($book, '0', 2), 'tax_base' => bcadd($base, '0', 2), 'difference' => bcadd($difference, '0', 2)];
    }

    private function percent(string $amount, string $rate): string
    {
        return Money::round(bcdiv(bcmul($amount, $rate, 8), '100', 8), 2);
    }

    /** @param  array<int|string, Account>  $accounts */
    private function assertNoneWaiting(array $accounts): void
    {
        $ids = array_map(fn (Account $a) => (int) $a->id, array_values($accounts));
        $waiting = Voucher::acrossBranches()->where('type', Voucher::JOURNAL)
            ->whereNotIn('status', [DocumentStatus::CONFIRMED, DocumentStatus::CANCELLED])
            ->whereHas('lines', fn ($q) => $q->whereIn('account_id', $ids))->first();

        if ($waiting !== null) {
            throw ValidationException::withMessages(['as_of' => __('accounts::deferred_tax.refuse.waiting', ['no' => $waiting->document_no])]);
        }
    }

    private function assertWholeCompany(): void
    {
        if (app(DataScope::class)->idsFor(auth()->user(), UserDataScope::BRANCH) !== null) {
            throw ValidationException::withMessages(['as_of' => __('accounts::deferred_tax.refuse.whole_company')]);
        }
    }
}
