<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services;

use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Engines\Prepaid\PrepaidRefused;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\MembershipRenewal;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\PrepaidSale;
use App\Modules\Beauty\Models\WebOrder;
use App\Modules\Beauty\Services\Digital\PayLinks;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটি — সদস্যপদের নবায়ন (CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * - মেয়াদের `days_before` দিন আগে: একটা ওয়েব-অর্ডার (সদস্যপদ, একই পরিকল্পনা, আজকের দাম — ইঞ্জিনের quote()) আর তার পে-লিংক
 *   (purpose `membership`, [[PayLinks::openForOrder()]]), SMS-এ লিংক। এক মেয়াদে একবার (`bwmr_once_uq`)।
 * - টাকা এলে: পে-লিংকের পুরোনো পথ ([[PayLinks::complete()]] → [[Digital\WebOrders::fulfil()]]) — [[PrepaidEngine::issue()]] এক চাবিতে
 *   একবার; নতুন মেয়াদ শুরু পুরোনোটার পরের দিন (আগে দিলে), নইলে যেদিন টাকা এল ([[startFor()]])।
 * - না এলে: মেয়াদ শেষে সদস্যপদ থামে (ইঞ্জিনের রাতের expire()); grace-এর দিনগুলোয় লিংক চলে; তারপর নবায়ন বন্ধ, লিংক বাতিল ([[sweep()]])।
 * ⛔ নিজে-চলা অংশ ডিফল্ট বন্ধ (`beauty.renewal.on`); ডেস্ক হাতে একজনকে লিংক পাঠাতে পারে। SMS কেবল আউটবক্স দিয়ে; টাকা bcmath-এ।
 *
 * Tab2-এর review (CO, ১৯ ডিসেম্বর ২০২৬):
 * - ⛔ একই মেয়াদের টাকা দুবার নয়: পরে নতুন সদস্যপদ নিয়ে থাকলে চাওয়া নয় ([[replaced()]]); ডেস্কে বা অনলাইনে নতুন সদস্যপদ বসলে
 *   খোলা নবায়ন-লিংক বাতিল ([[closeOpenLinks()]]); তবু লিংকের টাকা এলে নতুন মেয়াদ বসে না — অর্ডারে "ফেরত দিন" ([[REFUND_DUE]])।
 * - grace-এ (মেয়াদ গেছে, grace চলছে) চাওয়া যায়; গ্রাহক যে দাম দেখে দিলেন সেই দামেই নবায়ন; আটকে থাকা অর্ডার ডেস্কের "আটকে আছে" তালিকায়।
 * - সব তারিখ বেচা শাখার সময়-অঞ্চলে ([[BranchClock]])।
 */
final class MembershipRenewals
{
    public const SOURCE = 'bw_membership_renewal';

    public const DUE = 'due';

    public const GRACE = 'grace';

    public const STOPPED = 'stopped';

    /** টাকা এসেছে কিন্তু নবায়ন বসেনি (ফেরত দিতে হবে, বা কোনো কারণে আটকে আছে) */
    public const STUCK = 'stuck';

    /** অর্ডারের `failed_reason` — এর মধ্যে নতুন সদস্যপদ বসে গেছে, টাকা ফেরত দিতে হবে */
    public const REFUND_DUE = 'refund_due';

    /** ইঞ্জিন মেয়াদ পেরোনো সদস্যপদ যে অবস্থায় বন্ধ করে ([[PrepaidEngine::expire()]]) */
    public const EXPIRED = 'expired';

    private const CHUNK = 500;

    /** "থেমে গেছে" তালিকা কত দিন পেছনে দেখে */
    public const STOPPED_DAYS = 60;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly PrepaidEngine $prepaid,
        private readonly PayLinks $links,
        private readonly SmsOutboxService $sms,
    ) {}

    public function on(): bool
    {
        return (bool) $this->settings->get('beauty.renewal.on', false);
    }

    public function daysBefore(): int
    {
        return max(1, min(30, (int) $this->settings->get('beauty.renewal.days_before', 7)));
    }

    public function graceDays(): int
    {
        return max(0, min(30, (int) $this->settings->get('beauty.renewal.grace_days', 7)));
    }

    /**
     * ঘড়ির কাজ — আগে grace পেরোনোগুলো বন্ধ, তারপর (চালু থাকলে) নতুনদের লিংক।
     *
     * @return array{asked: int, lapsed: int}
     */
    public function run(?CarbonImmutable $today = null): array
    {
        $lapsed = $this->sweep($today);
        $asked = 0;
        if (! $this->on()) {
            return ['asked' => 0, 'lapsed' => $lapsed];
        }

        // ⓘ প্রতি শাখা নিজের ক্যালেন্ডারে; ভাগে ভাগে সবাই
        foreach (Membership::query()->whereIn('state', [Holding::ACTIVE, self::EXPIRED])->distinct()->pluck('sold_branch_id') as $branchId) {
            $day = $this->dayAt((int) $branchId, $today);
            $last = 0;
            do {
                $batch = $this->openFor($day)->where('sold_branch_id', (int) $branchId)
                    ->whereBetween('ends_on', [$day->subDays($this->graceDays())->toDateString(), $day->addDays($this->daysBefore())->toDateString()])
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bw_membership_renewals as r')->where('r.company_id', CompanyContext::id())
                        ->whereColumn('r.membership_id', 'bw_memberships.id'))
                    ->where('id', '>', $last)->orderBy('id')->limit(self::CHUNK)->get();
                foreach ($batch as $membership) {
                    $last = (int) $membership->id;
                    $asked += $this->ask($membership, null, $today) !== null ? 1 : 0;
                }
            } while ($batch->count() >= self::CHUNK);
        }

        return ['asked' => $asked, 'lapsed' => $lapsed];
    }

    /**
     * চাওয়া যায় এমন সদস্যপদ: চালু, বা মেয়াদ গেছে কিন্তু grace চলছে; আর একই গ্রাহক পরে নতুন সদস্যপদ নেননি।
     *
     * @return \Illuminate\Database\Eloquent\Builder<Membership>
     */
    private function openFor(CarbonImmutable $day): \Illuminate\Database\Eloquent\Builder
    {
        return Membership::query()
            ->where(fn ($q) => $q->where('state', Holding::ACTIVE)
                ->orWhere(fn ($w) => $w->where('state', self::EXPIRED)->where('ends_on', '>=', $day->subDays($this->graceDays())->toDateString())))
            ->whereNotExists(fn ($q) => $this->newerOf($q));
    }

    /** ⓘ "পরে নতুন সদস্যপদ" — একই গ্রাহক, পরে শুরু, চালু (ডেস্ক, অনলাইন বা আগের নবায়ন যেখান থেকেই) */
    private function newerOf($q): void
    {
        $q->selectRaw('1')->from('bw_memberships as n')->where('n.company_id', CompanyContext::id())
            ->whereColumn('n.customer_id', 'bw_memberships.customer_id')->whereColumn('n.id', '!=', 'bw_memberships.id')
            ->whereColumn('n.starts_on', '>', 'bw_memberships.starts_on')->where('n.state', Holding::ACTIVE);
    }

    /** এই সদস্যপদের পরে একই গ্রাহক নতুন সদস্যপদ নিয়েছেন কি */
    public function replaced(Membership $membership): bool
    {
        return Membership::query()->where('customer_id', $membership->customer_id)->whereKeyNot($membership->id)
            ->where('starts_on', '>', $membership->starts_on->toDateString())->where('state', Holding::ACTIVE)->exists();
    }

    /**
     * ⭐ নতুন সদস্যপদ বসল (ডেস্ক বা অনলাইন বিক্রি, [[BeautyPrepaidStore::issueHolding()]]) — গ্রাহকের খোলা নবায়ন-লিংক বাতিল,
     *   যাতে একই মেয়াদের টাকা দুবার না আসে। ⓘ টাকা-আসা লিংক ছোঁয়া নয়।
     */
    public function closeOpenLinks(int $customerId): int
    {
        $links = MembershipRenewal::query()->where('customer_id', $customerId)->where('state', MembershipRenewal::ASKED)->pluck('pay_link_id')->filter();

        return $links->isEmpty() ? 0 : PayLink::query()->whereKey($links->all())->whereNull('paid_at')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
    }

    /** শাখার ক্যালেন্ডারে আজ — পরীক্ষা বা ঘড়ি একটা দিন দিলে সেটাই */
    private function dayAt(int $branchId, ?CarbonImmutable $today): CarbonImmutable
    {
        return $today !== null ? CarbonImmutable::parse($today->toDateString()) : BranchClock::today($branchId);
    }

    /**
     * একজনের নবায়ন চাওয়া — অর্ডার, পে-লিংক, SMS; একই মেয়াদে দ্বিতীয়বার কিছু নয় (আগেরটাই ফেরে)।
     * null = এখন চাওয়া যায় না (পরিকল্পনা বন্ধ, ফোন নেই, অনলাইনে টাকা নেওয়ার পথ নেই) — কারণ ডেস্কে।
     */
    public function ask(Membership $membership, ?int $by, ?CarbonImmutable $today = null): ?MembershipRenewal
    {
        $done = MembershipRenewal::query()->where('membership_id', $membership->id)->first();
        if ($done !== null) {
            return $done;
        }

        $branchId = (int) $membership->sold_branch_id;
        $day = $this->dayAt($branchId, $today);
        // ⓘ চালু, বা মেয়াদ গেছে কিন্তু grace-এর ভেতরে (Tab2-এর review ২)
        $open = $membership->state === Holding::ACTIVE
            || ($membership->state === self::EXPIRED && $membership->ends_on->toDateString() >= $day->subDays($this->graceDays())->toDateString());
        $plan = MembershipPlan::query()->whereKey($membership->plan_id)->where('is_active', true)->first();
        $phone = trim((string) Customer::query()->whereKey($membership->customer_id)->value('phone'));
        if ($plan === null || $phone === '' || ! $open || $this->replaced($membership)) {
            return null;
        }
        // ⛔ নবায়নের খবর সেবার, বিজ্ঞাপন নয় — তবু গ্রাহক SMS বন্ধ করে থাকলে নয় (CO, ১৯ ডিসেম্বর ২০২৬)
        if (app(CustomerProfiles::class)->optedOut((int) $membership->customer_id, 'sms')) {
            return null;
        }

        try {
            $quote = $this->prepaid->quote(Holding::MEMBERSHIP, (int) $plan->id, (int) $membership->sold_branch_id);
        } catch (PrepaidRefused) {
            return null;
        }

        try {
            return DB::transaction(function () use ($membership, $plan, $quote, $phone, $by): MembershipRenewal {
                $order = WebOrder::query()->create([
                    'branch_id' => (int) $membership->sold_branch_id, 'customer_id' => (int) $membership->customer_id,
                    'kind' => WebOrder::MEMBERSHIP, 'plan_id' => (int) $plan->id,
                    'label' => mb_substr(__('beauty::renewal.label', ['plan' => (string) ($plan->name_bn ?: $plan->name_en)]), 0, 160),
                    'net' => (string) $quote['net'], 'vat' => (string) $quote['vat'], 'total' => (string) $quote['total'], 'state' => WebOrder::OPEN,
                ]);
                $endsOn = CarbonImmutable::parse($membership->ends_on->toDateString());
                [$link, $token] = $this->links->openForOrder($order, PayLink::MEMBERSHIP, BranchClock::endOf((int) $membership->sold_branch_id, $endsOn->addDays($this->graceDays())));
                $renewal = MembershipRenewal::query()->create([
                    'branch_id' => (int) $membership->sold_branch_id, 'membership_id' => (int) $membership->id, 'customer_id' => (int) $membership->customer_id,
                    'plan_id' => (int) $plan->id, 'period_ends_on' => $endsOn->toDateString(), 'state' => MembershipRenewal::ASKED,
                    'web_order_id' => (int) $order->id, 'pay_link_id' => (int) $link->id, 'created_by' => $by,
                ]);
                $sms = $this->sms->queue($phone, __('beauty::renewal.sms', [
                    'plan' => (string) ($plan->name_bn ?: $plan->name_en), 'ends' => $endsOn->format('d/m/Y'),
                    'amount' => Money::format((string) $quote['total']), 'url' => route('beauty.public.pay', $token),
                ]), 'beauty_renewal', (int) $renewal->id);
                $renewal->forceFill(['sms_outbox_id' => (int) $sms->id])->save();

                return $renewal;
            });
        } catch (ValidationException) {
            // ⓘ অনলাইনে টাকা নেওয়ার পথ নেই (গেটওয়ে নেই) — কিছুই লেখা হয়নি, ডেস্কে "বাকি" দেখায়
            return null;
        } catch (UniqueConstraintViolationException) {
            return MembershipRenewal::query()->where('membership_id', $membership->id)->first();
        }
    }

    /**
     * টাকা-আসা অর্ডারটা নবায়ন হলে নতুন মেয়াদের প্রথম দিন — পুরোনোটার পরের দিন, কিংবা আজ (grace-এ এলে)। নবায়ন না হলে null।
     */
    public function startFor(WebOrder $order, ?CarbonImmutable $today = null): ?CarbonImmutable
    {
        $renewal = $this->forOrder($order);
        if ($renewal === null) {
            return null;
        }
        $today = $this->dayAt((int) $order->branch_id, $today);
        $next = CarbonImmutable::parse($renewal->period_ends_on->toDateString())->addDay();

        return $next->greaterThan($today) ? $next : $today;
    }

    public function forOrder(WebOrder $order): ?MembershipRenewal
    {
        return MembershipRenewal::query()->where('web_order_id', $order->id)->first();
    }

    /**
     * ⛔ নবায়নের টাকা এল, অথচ এর মধ্যে নতুন মেয়াদ বসে গেছে (ডেস্কে কেনা) — নতুন মেয়াদ বসবে না, টাকা ফেরত দিতে হবে।
     *   ⓘ এই অর্ডারের মেয়াদ আগেই বসে থাকলে (দ্বিতীয় IPN) "ফেরত" নয় — ইঞ্জিনের চাবি একই জিনিস ফেরায়।
     */
    public function refundDue(WebOrder $order, MembershipRenewal $renewal): bool
    {
        if (PrepaidSale::query()->withoutGlobalScope('user-branch')->where('idempotency_key', 'bwweb:'.$order->id)->exists()) {
            return false;
        }
        $old = Membership::query()->find($renewal->membership_id);

        return $old !== null && $this->replaced($old);
    }

    /** ইঞ্জিন নতুন সদস্যপদ বসাল — নবায়ন "হয়েছে" */
    public function renewed(WebOrder $order, int $membershipId): void
    {
        MembershipRenewal::query()->where('web_order_id', $order->id)->where('state', '!=', MembershipRenewal::RENEWED)
            ->update(['state' => MembershipRenewal::RENEWED, 'renewed_membership_id' => $membershipId, 'renewed_at' => now()]);
    }

    /** grace পেরোনো চাওয়া বন্ধ আর তার লিংক বাতিল */
    public function sweep(?CarbonImmutable $today = null): int
    {
        $n = 0;
        $grace = $this->graceDays();
        // ⓘ শাখার ক্যালেন্ডার সার্ভারের থেকে বড়জোর এক দিন আগে — তাই এক দিন বেশি ধরে খোঁজা, তারপর প্রতি সারি নিজের শাখার দিনে
        $edge = ($today !== null ? CarbonImmutable::parse($today->toDateString()) : CarbonImmutable::today())->addDay()->subDays($grace);
        $last = 0;
        do {
            $batch = MembershipRenewal::query()->where('state', MembershipRenewal::ASKED)->where('period_ends_on', '<', $edge->toDateString())
                ->where('id', '>', $last)->orderBy('id')->limit(self::CHUNK)->get();
            foreach ($batch as $r) {
                $last = (int) $r->id;
                if ($r->period_ends_on->toDateString() >= $this->dayAt((int) $r->branch_id, $today)->subDays($grace)->toDateString()) {
                    continue;
                }
                $n += $this->lapse((int) $r->id);
            }
        } while ($batch->count() >= self::CHUNK);

        return $n;
    }

    private function lapse(int $renewalId): int
    {
        return DB::transaction(function () use ($renewalId): int {
            $fresh = MembershipRenewal::query()->lockForUpdate()->find($renewalId);
            if ($fresh === null || $fresh->state !== MembershipRenewal::ASKED) {
                return 0;
            }
            $fresh->update(['state' => MembershipRenewal::LAPSED, 'lapsed_at' => now()]);
            PayLink::query()->whereKey($fresh->pay_link_id)->whereNull('paid_at')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);

            return 1;
        });
    }

    /**
     * ডেস্কের তালিকা — নবায়ন বাকি (মেয়াদ সামনে), grace-এ (মেয়াদ গেছে, grace চলছে), থেমে গেছে (grace-ও গেছে; শেষ ৬০ দিন)।
     * ⓘ নবায়িত, বা একই গ্রাহক পরে নতুন সদস্যপদ নিয়েছেন — তালিকায় নেই।
     *
     * @return list<array<string, mixed>>
     */
    public function desk(string $state, CarbonImmutable $today, ?array $branches = null): array
    {
        if ($state === self::STUCK) {
            return $this->stuck($branches);
        }
        $today = $today->startOfDay();
        $grace = $this->graceDays();
        [$from, $to] = match ($state) {
            self::DUE => [$today, $today->addDays($this->daysBefore())],
            self::GRACE => [$today->subDays($grace), $today->subDay()],
            default => [$today->subDays($grace + self::STOPPED_DAYS), $today->subDays($grace + 1)],
        };

        $rows = Membership::query()->whereBetween('ends_on', [$from->toDateString(), $to->toDateString()])
            ->when($state === self::DUE, fn ($q) => $q->where('state', Holding::ACTIVE))
            ->when($branches !== null, fn ($q) => $q->whereIn('sold_branch_id', $branches))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bw_membership_renewals as r')->where('r.company_id', CompanyContext::id())
                ->whereColumn('r.membership_id', 'bw_memberships.id')->where('r.state', MembershipRenewal::RENEWED))
            // ⓘ পরে নতুন সদস্যপদ নিয়েছেন (ডেস্কে কিনে) — হারাননি
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bw_memberships as n')->where('n.company_id', CompanyContext::id())
                ->whereColumn('n.customer_id', 'bw_memberships.customer_id')->whereColumn('n.starts_on', '>', 'bw_memberships.starts_on')
                ->whereIn('n.state', [Holding::ACTIVE]))
            ->orderBy('ends_on')->orderBy('id')->limit(500)->get();

        $renewals = MembershipRenewal::query()->whereIn('membership_id', $rows->pluck('id'))->get()->keyBy('membership_id');
        $links = PayLink::query()->whereIn('id', $renewals->pluck('pay_link_id')->filter())->get()->keyBy('id');
        $plans = MembershipPlan::query()->whereIn('id', $rows->pluck('plan_id')->unique())->get()->keyBy('id');
        $customers = Customer::query()->whereIn('id', $rows->pluck('customer_id')->unique())->get()->keyBy('id');

        return $rows->map(function (Membership $m) use ($renewals, $links, $plans, $customers): array {
            $r = $renewals->get($m->id);
            $link = $r?->pay_link_id !== null ? $links->get($r->pay_link_id) : null;
            $c = $customers->get($m->customer_id);
            $plan = $plans->get($m->plan_id);

            return [
                'public_id' => (string) $m->public_id, 'customer' => $c?->nameWithPoint() ?? '—', 'customer_key' => $c?->public_id,
                'phone' => (string) ($c?->phone ?? ''), 'plan' => (string) ($plan?->name_bn ?: $plan?->name_en),
                'ends_on' => CarbonImmutable::parse($m->ends_on->toDateString()), 'price' => (string) $m->price,
                'asked_at' => $r?->created_at, 'link_open' => $link?->isOpen() ?? false, 'renewal_state' => $r?->state, 'problem' => null,
            ];
        })->values()->all();
    }

    /**
     * ⭐ টাকা এসেছে কিন্তু নবায়ন বসেনি — "ফেরত দিন" (এর মধ্যে নতুন মেয়াদ বসেছে) বা ইঞ্জিন আটকেছে (কারণসহ)। হাতে দেখার তালিকা।
     *
     * @param  list<int>|null  $branches
     * @return list<array<string, mixed>>
     */
    private function stuck(?array $branches): array
    {
        $orders = WebOrder::query()->where('kind', WebOrder::MEMBERSHIP)->where('state', WebOrder::PAID)->whereNull('fulfilled_at')
            ->whereNotNull('failed_reason')
            ->whereIn('id', MembershipRenewal::query()->select('web_order_id'))
            ->when($branches !== null, fn ($q) => $q->whereIn('branch_id', $branches))
            ->orderBy('id')->limit(500)->get();
        $renewals = MembershipRenewal::query()->whereIn('web_order_id', $orders->pluck('id'))->get()->keyBy('web_order_id');
        $plans = MembershipPlan::query()->whereIn('id', $orders->pluck('plan_id')->unique())->get()->keyBy('id');
        $customers = Customer::query()->whereIn('id', $orders->pluck('customer_id')->unique())->get()->keyBy('id');
        $memberships = Membership::query()->whereIn('id', $renewals->pluck('membership_id'))->get(['id', 'public_id'])->keyBy('id');

        return $orders->map(function (WebOrder $o) use ($renewals, $plans, $customers, $memberships): array {
            $r = $renewals->get($o->id);
            $c = $customers->get($o->customer_id);
            $plan = $plans->get($o->plan_id);
            $reason = (string) $o->failed_reason;

            return [
                'public_id' => (string) ($memberships->get($r?->membership_id)?->public_id ?? $o->public_id),
                'customer' => $c?->nameWithPoint() ?? '—', 'customer_key' => $c?->public_id,
                'phone' => (string) ($c?->phone ?? ''), 'plan' => (string) ($plan?->name_bn ?: $plan?->name_en),
                'ends_on' => CarbonImmutable::parse($r?->period_ends_on?->toDateString() ?? $o->created_at->toDateString()), 'price' => (string) $o->total,
                'asked_at' => $o->paid_at, 'link_open' => false, 'renewal_state' => $r?->state,
                'problem' => $reason === self::REFUND_DUE ? __('beauty::renewal.refund_due') : __('beauty::renewal.stuck_because', ['why' => $reason]),
            ];
        })->values()->all();
    }
}
