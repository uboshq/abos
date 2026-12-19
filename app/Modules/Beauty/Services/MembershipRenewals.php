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
use App\Modules\Beauty\Models\WebOrder;
use App\Modules\Beauty\Services\Digital\PayLinks;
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
 */
final class MembershipRenewals
{
    public const SOURCE = 'bw_membership_renewal';

    public const DUE = 'due';

    public const GRACE = 'grace';

    public const STOPPED = 'stopped';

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
        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $lapsed = $this->sweep($today);
        $asked = 0;
        if ($this->on()) {
            foreach (Membership::query()->where('state', Holding::ACTIVE)
                ->whereBetween('ends_on', [$today->toDateString(), $today->addDays($this->daysBefore())->toDateString()])
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bw_membership_renewals as r')->where('r.company_id', CompanyContext::id())
                    ->whereColumn('r.membership_id', 'bw_memberships.id'))
                ->orderBy('ends_on')->orderBy('id')->limit(500)->get() as $membership) {
                $asked += $this->ask($membership, null) !== null ? 1 : 0;
            }
        }

        return ['asked' => $asked, 'lapsed' => $lapsed];
    }

    /**
     * একজনের নবায়ন চাওয়া — অর্ডার, পে-লিংক, SMS; একই মেয়াদে দ্বিতীয়বার কিছু নয় (আগেরটাই ফেরে)।
     * null = এখন চাওয়া যায় না (পরিকল্পনা বন্ধ, ফোন নেই, অনলাইনে টাকা নেওয়ার পথ নেই) — কারণ ডেস্কে।
     */
    public function ask(Membership $membership, ?int $by): ?MembershipRenewal
    {
        $done = MembershipRenewal::query()->where('membership_id', $membership->id)->first();
        if ($done !== null) {
            return $done;
        }

        $plan = MembershipPlan::query()->whereKey($membership->plan_id)->where('is_active', true)->first();
        $phone = trim((string) Customer::query()->whereKey($membership->customer_id)->value('phone'));
        if ($plan === null || $phone === '' || $membership->state !== Holding::ACTIVE) {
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
                [$link, $token] = $this->links->openForOrder($order, PayLink::MEMBERSHIP, $endsOn->addDays($this->graceDays())->endOfDay());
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
    public function startFor(WebOrder $order, CarbonImmutable $today): ?CarbonImmutable
    {
        $renewal = MembershipRenewal::query()->where('web_order_id', $order->id)->first();
        if ($renewal === null) {
            return null;
        }
        $next = CarbonImmutable::parse($renewal->period_ends_on->toDateString())->addDay();

        return $next->greaterThan($today) ? $next : $today->startOfDay();
    }

    /** ইঞ্জিন নতুন সদস্যপদ বসাল — নবায়ন "হয়েছে" */
    public function renewed(WebOrder $order, int $membershipId): void
    {
        MembershipRenewal::query()->where('web_order_id', $order->id)->where('state', '!=', MembershipRenewal::RENEWED)
            ->update(['state' => MembershipRenewal::RENEWED, 'renewed_membership_id' => $membershipId, 'renewed_at' => now()]);
    }

    /** grace পেরোনো চাওয়া বন্ধ আর তার লিংক বাতিল */
    public function sweep(CarbonImmutable $today): int
    {
        $n = 0;
        foreach (MembershipRenewal::query()->where('state', MembershipRenewal::ASKED)
            ->where('period_ends_on', '<', $today->subDays($this->graceDays())->toDateString())->orderBy('id')->limit(500)->get() as $r) {
            DB::transaction(function () use ($r, &$n): void {
                $fresh = MembershipRenewal::query()->lockForUpdate()->find($r->id);
                if ($fresh === null || $fresh->state !== MembershipRenewal::ASKED) {
                    return;
                }
                $fresh->update(['state' => MembershipRenewal::LAPSED, 'lapsed_at' => now()]);
                PayLink::query()->whereKey($fresh->pay_link_id)->whereNull('paid_at')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
                $n++;
            });
        }

        return $n;
    }

    /**
     * ডেস্কের তালিকা — নবায়ন বাকি (মেয়াদ সামনে), grace-এ (মেয়াদ গেছে, grace চলছে), থেমে গেছে (grace-ও গেছে; শেষ ৬০ দিন)।
     * ⓘ নবায়িত, বা একই গ্রাহক পরে নতুন সদস্যপদ নিয়েছেন — তালিকায় নেই।
     *
     * @return list<array<string, mixed>>
     */
    public function desk(string $state, CarbonImmutable $today, ?int $branch = null): array
    {
        $today = $today->startOfDay();
        $grace = $this->graceDays();
        [$from, $to] = match ($state) {
            self::DUE => [$today, $today->addDays($this->daysBefore())],
            self::GRACE => [$today->subDays($grace), $today->subDay()],
            default => [$today->subDays($grace + self::STOPPED_DAYS), $today->subDays($grace + 1)],
        };

        $rows = Membership::query()->whereBetween('ends_on', [$from->toDateString(), $to->toDateString()])
            ->when($state === self::DUE, fn ($q) => $q->where('state', Holding::ACTIVE))
            ->when($branch !== null, fn ($q) => $q->where('sold_branch_id', $branch))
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
                'asked_at' => $r?->created_at, 'link_open' => $link?->isOpen() ?? false, 'renewal_state' => $r?->state,
            ];
        })->values()->all();
    }
}
