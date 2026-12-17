<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\Actor;
use App\Models\Approval;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Package;
use App\Modules\Service\Models\PackageSale;
use App\Modules\Service\Models\PackageUse;
use App\Modules\Service\Models\QuoteLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৯ — আগে কেনা সার্ভিস প্যাকেজ (RepairDesk prepaid; ২০ ডিসেম্বর ২০২৬)।
 *
 * - বিক্রি: টাকা আগাম, তাই দায় — ডেবিট টাকার খাত / ক্রেডিট ২১৫৭ ([[StandardChart::SERVICE_PACKAGES]])।
 *   ⛔ দামে ছাড় থাকলে আগে সই (মালিকের নিয়ম: কোনো ছাড় সই ছাড়া নয়) — সইয়ের পরে টাকা নেওয়া আর চালু ([[applySigned()]])।
 * - ব্যবহার: কাজের একটা সারি প্যাকেজে ঢাকা — সেই সারি বিলে শূন্য দামে (মাল তবু বিলেই বেরোয়), আর এক ভাগ আয়ে:
 *   ডেবিট ২১৫৭ / ক্রেডিট বিক্রি (৪১০০)। ভাগ = দাম ÷ মোট বার; শেষ বারে যা বাকি সবটা (পয়সার গরমিল নয়)।
 * - বিলের আগে ফেরানো যায় — উল্টো ভাউচার, বার আবার ফেরে।
 * - মেয়াদ পেরোলে বাকি দায় অন্যান্য আয়ে (৪৩০০, IFRS 15 breakage) — রোজকার ঘড়ি ([[expireDue()]])।
 * ⛔ শাখার নিয়ম: প্যাকেজ গ্রাহক-ID ধরে; কাজের গ্রাহক-ID না মিললে চলে না — নাম বা ফোন মিলিয়ে শাখা পেরোনো নয়।
 */
final class PackageDesk
{
    public const MODULE = 'service';

    public const ACTION = 'package_discount';

    public function __construct(
        private readonly ApprovalEngine $approvals,
        private readonly VoucherService $vouchers,
    ) {}

    public function sell(Customer $customer, Package $package, string $discount, ?int $moneyAccountId, ?string $note = null): PackageSale
    {
        return DB::transaction(function () use ($customer, $package, $discount, $moneyAccountId, $note): PackageSale {
            $this->mustBe($package->is_active, 'package_id', 'package_inactive');
            $list = bcadd((string) $package->price, '0', 4);
            $discount = bcadd($discount === '' ? '0' : $discount, '0', 4);
            $this->mustBe(bccomp($discount, '0', 4) >= 0 && bccomp($discount, $list, 4) <= 0, 'discount', 'package_discount_range');
            $price = bcsub($list, $discount, 4);
            $branchId = (int) ($customer->branch_id ?? 0);
            $this->mustBe($branchId > 0, 'customer_id', 'package_customer_branch');
            if (bccomp($price, '0', 4) > 0) {
                $this->mustBe($moneyAccountId !== null && Account::query()->whereKey($moneyAccountId)->whereIn('money_kind', Account::MONEY_KINDS)
                    ->where('is_group', false)->where('is_active', true)
                    ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))->exists(), 'money_account_id', 'deposit_account_needed');
            }

            $sale = PackageSale::query()->create([
                'branch_id' => $branchId, 'customer_id' => $customer->id, 'package_id' => $package->id,
                'uses_total' => (int) $package->uses, 'uses_left' => (int) $package->uses,
                'list_price' => $list, 'discount' => $discount, 'price' => $price, 'money_account_id' => $moneyAccountId,
                'status' => 'waiting', 'note' => $note, 'sold_by' => Actor::userId(),
            ]);

            // ⛔ ছাড় থাকলে সই; ছক না বসানো থাকলে জমাই অনুমোদন (ইঞ্জিনের নিজের নিয়ম)
            if (bccomp($discount, '0', 4) > 0) {
                $approval = $this->approvals->request(
                    document: $sale,
                    module: self::MODULE,
                    action: self::ACTION,
                    amount: $discount,
                    reason: $sale->drillDocumentNo().' · '.$package->name().' · '.__('service::field.package_discount').' '.\App\Core\Support\Money::format($discount),
                    userId: Actor::userId(),
                );
                if ($approval !== null) {
                    return $sale;
                }
            }

            return $this->activate($sale, Actor::userId());
        });
    }

    /** ⭐ ছাড়ের শেষ সই: "হ্যাঁ" — টাকা নেওয়া আর চালু; "না" — বাতিল (টাকা নেওয়াই হয়নি) */
    public function applySigned(Approval $approval, ?int $signer = null): void
    {
        DB::transaction(function () use ($approval, $signer): void {
            $sale = PackageSale::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)->lockForUpdate()->first();
            if ($sale === null || $sale->status !== 'waiting') {
                return;
            }
            if ($approval->status === Approval::APPROVED) {
                $this->activate($sale, $signer);
            } elseif ($approval->status === Approval::REJECTED) {
                $sale->forceFill(['status' => 'cancelled'])->save();
            }
        });
    }

    private function activate(PackageSale $sale, ?int $by): PackageSale
    {
        $voucherId = null;
        if (bccomp((string) $sale->price, '0', 4) > 0) {
            $voucherId = $this->post(Voucher::RECEIPT, (int) $sale->branch_id, (int) $sale->customer_id,
                (int) StandardChart::accountFor(StandardChart::SERVICE_PACKAGES)->id, (int) $sale->money_account_id, (string) $sale->price,
                __('service::field.package_sold_narration', ['no' => $sale->drillDocumentNo(), 'package' => (string) $sale->package?->name()]))->id;
        }
        $days = (int) ($sale->package?->valid_days ?? 0);
        $sale->forceFill([
            'status' => 'active', 'sale_voucher_id' => $voucherId,
            'expires_on' => $days > 0 ? Carbon::today()->addDays($days) : null,
            'approved_by' => $by, 'approved_at' => Carbon::now(),
        ])->save();

        return $sale;
    }

    /** এই কাজের গ্রাহকের চালু প্যাকেজ — ⛔ গ্রাহক-ID ধরে */
    public function usableFor(JobCard $job): Collection
    {
        if ($job->customer_id === null) {
            return collect();
        }

        return PackageSale::query()->withoutGlobalScope('user-branch')->with('package')
            ->where('customer_id', $job->customer_id)->where('status', 'active')->where('uses_left', '>', 0)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', Carbon::today()->toDateString()))
            ->orderBy('expires_on')->orderBy('id')->get();
    }

    /** ⭐ একবার ব্যবহার — একটা সারি, একটা বার */
    public function use(JobCard $job, PackageSale $sale, QuoteLine $line): PackageUse
    {
        return DB::transaction(function () use ($job, $sale, $line): PackageUse {
            /** @var JobCard $lockedJob */
            $lockedJob = JobCard::query()->lockForUpdate()->findOrFail($job->id);
            /** @var PackageSale $locked */
            $locked = PackageSale::query()->withoutGlobalScope('user-branch')->with('package')->lockForUpdate()->findOrFail($sale->id);

            $this->mustBe($lockedJob->isOpen() && $lockedJob->sales_invoice_id === null, 'package_sale_id', 'package_job_closed');
            // ⛔ শাখার নিয়ম — একই গ্রাহক-ID
            $this->mustBe($lockedJob->customer_id !== null && (int) $lockedJob->customer_id === (int) $locked->customer_id, 'package_sale_id', 'package_other_customer');
            $this->mustBe($locked->status === 'active' && $locked->uses_left > 0
                && ($locked->expires_on === null || $locked->expires_on->gte(Carbon::today())), 'package_sale_id', 'package_not_usable');
            $this->mustBe((int) $line->job_card_id === (int) $lockedJob->id && ! $line->customer_supplied, 'quote_line_id', 'package_line');
            // ⓘ কী ঢাকে: দামের তালিকার সেই সারি; বলা না থাকলে যেকোনো মজুরির সারি
            $item = $locked->package?->price_item_id;
            $this->mustBe($item !== null ? (int) $line->price_item_id === (int) $item : $line->kind !== QuoteLine::PART, 'quote_line_id', 'package_line_not_covered');
            $this->mustBe(bccomp((string) $line->qty, '1', 4) === 0, 'quote_line_id', 'package_one_at_a_time');
            $this->mustBe(! PackageUse::query()->where('quote_line_id', $line->id)->whereNull('reversed_at')->exists(), 'quote_line_id', 'package_line_taken');

            $spent = (string) PackageUse::query()->where('package_sale_id', $locked->id)->whereNull('reversed_at')->sum('value');
            $left = bcsub((string) $locked->price, $spent, 4);
            $value = $locked->uses_left === 1 ? $left : bcadd(bcdiv((string) $locked->price, (string) max(1, $locked->uses_total), 2), '0', 4);
            if (bccomp($value, $left, 4) > 0) {
                $value = $left;
            }

            $voucherId = bccomp($value, '0', 4) > 0
                ? $this->post(Voucher::JOURNAL, (int) $lockedJob->branch_id, (int) $locked->customer_id,
                    (int) StandardChart::accountFor(StandardChart::SALES)->id, (int) StandardChart::accountFor(StandardChart::SERVICE_PACKAGES)->id, $value,
                    __('service::field.package_used_narration', ['no' => $locked->drillDocumentNo(), 'job' => $lockedJob->document_no]))->id
                : null;

            $use = PackageUse::query()->create(['package_sale_id' => $locked->id, 'job_card_id' => $lockedJob->id, 'quote_line_id' => $line->id,
                'value' => $value, 'voucher_id' => $voucherId, 'used_by' => Actor::userId()]);
            $left = $locked->uses_left - 1;
            $locked->forceFill(['uses_left' => $left, 'status' => $left === 0 ? 'used_up' : 'active'])->save();

            return $use;
        });
    }

    /** ⓘ বিলের আগে ভুল ব্যবহার ফেরানো — উল্টো ভাউচার, বার ফেরে */
    public function reverse(PackageUse $use): void
    {
        DB::transaction(function () use ($use): void {
            /** @var PackageUse $locked */
            $locked = PackageUse::query()->lockForUpdate()->findOrFail($use->id);
            $job = JobCard::query()->lockForUpdate()->findOrFail($locked->job_card_id);
            $this->mustBe($locked->reversed_at === null && $job->sales_invoice_id === null, 'package_use_id', 'package_use_fixed');
            /** @var PackageSale $sale */
            $sale = PackageSale::query()->withoutGlobalScope('user-branch')->lockForUpdate()->findOrFail($locked->package_sale_id);

            $reverseId = bccomp((string) $locked->value, '0', 4) > 0
                ? $this->post(Voucher::JOURNAL, (int) $job->branch_id, (int) $sale->customer_id,
                    (int) StandardChart::accountFor(StandardChart::SERVICE_PACKAGES)->id, (int) StandardChart::accountFor(StandardChart::SALES)->id, (string) $locked->value,
                    __('service::field.package_unused_narration', ['no' => $sale->drillDocumentNo(), 'job' => $job->document_no]))->id
                : null;
            $locked->forceFill(['reversed_at' => Carbon::now(), 'reverse_voucher_id' => $reverseId])->save();
            // ⓘ মেয়াদ পেরোনো প্যাকেজে ফেরানো বার আর চলে না, কিন্তু খাতা ঠিক থাকে — মেয়াদের ঘড়ি বাকিটা আয়ে নেয়
            $sale->forceFill(['uses_left' => $sale->uses_left + 1, 'status' => $sale->status === 'used_up' ? 'active' : $sale->status])->save();
        });
    }

    /** @return list<int> এই কাজের যে সারিগুলো প্যাকেজে ঢাকা (ফেরানো নয়) */
    public function coveredLines(JobCard $job): array
    {
        return PackageUse::query()->where('job_card_id', $job->id)->whereNull('reversed_at')->whereNotNull('quote_line_id')
            ->pluck('quote_line_id')->map(fn ($id) => (int) $id)->all();
    }

    /** ⭐ রোজকার ঘড়ি: মেয়াদ পেরোনো চালু প্যাকেজ — বাকি দায় অন্যান্য আয়ে (৪৩০০) */
    public function expireDue(?Carbon $today = null): int
    {
        $today ??= Carbon::today();
        $n = 0;
        $due = PackageSale::query()->withoutGlobalScope('user-branch')->where('status', 'active')
            ->whereNotNull('expires_on')->where('expires_on', '<', $today->toDateString())->orderBy('id')->pluck('id');
        foreach ($due as $id) {
            DB::transaction(function () use ($id, &$n): void {
                $sale = PackageSale::query()->withoutGlobalScope('user-branch')->lockForUpdate()->find($id);
                if ($sale === null || $sale->status !== 'active') {
                    return;
                }
                $spent = (string) PackageUse::query()->where('package_sale_id', $sale->id)->whereNull('reversed_at')->sum('value');
                $left = bcsub((string) $sale->price, $spent, 4);
                $voucherId = bccomp($left, '0', 4) > 0
                    ? $this->post(Voucher::JOURNAL, (int) $sale->branch_id, (int) $sale->customer_id,
                        (int) StandardChart::accountFor(StandardChart::OTHER_INCOME)->id, (int) StandardChart::accountFor(StandardChart::SERVICE_PACKAGES)->id, $left,
                        __('service::field.package_expired_narration', ['no' => $sale->drillDocumentNo()]))->id
                    : null;
                $sale->forceFill(['status' => 'expired', 'close_voucher_id' => $voucherId])->save();
                $n++;
            });
        }

        return $n;
    }

    /** ⓘ ডেবিট `$toAccountId` / ক্রেডিট `$fromAccountId` — সাথে সাথে খাতায়, শাখায় ([[JobLogistics]]-এর ছাঁচ); গ্রাহক বিবরণে, পাওনার খাতে নয় */
    private function post(string $type, int $branchId, int $customerId, int $fromAccountId, int $toAccountId, string $amount, string $narration): Voucher
    {
        return $this->vouchers->post($this->vouchers->create([
            'type' => $type,
            'trx_date' => Carbon::now()->toDateString(),
            'branch_id' => $branchId,
            'narration' => $narration,
            'origin' => Voucher::ORIGIN_COUNTER,
        ], $this->vouchers->twoLineEntry(type: $type, fromAccountId: $fromAccountId, toAccountId: $toAccountId, amount: $amount)));
    }

    private function mustBe(bool $ok, string $field, string $key): void
    {
        if (! $ok) {
            throw ValidationException::withMessages([$field => __('service::validation.'.$key)]);
        }
    }
}
