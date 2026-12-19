<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Engines\Prepaid\Holding;
use App\Models\User;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\FamilyMember;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipBenefitUse;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সদস্যপদের সুবিধা বিলে, আর স্থগিত (পরিকল্পনা §৭-১০; ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ আগে পরিকল্পনায় `benefits` (ছাড় %, ফ্রি সেশন) আর `freeze_max_days` ঘর ছিল, কিন্তু বিলে কিছুই লাগত না, স্থগিতও ছিল না।
 *
 * সুবিধা — চেকআউটে প্রতিটা সেবার লাইনে (আগাম থেকে না দিলে), গ্রাহকের নিজের বা পরিবারের প্রধানের চালু সদস্যপদ থেকে:
 *   - ফ্রি সেশন: পরিকল্পনার `free` = সেবা => এই মেয়াদে কয়টা; বাকি থাকলে লাইন ০ টাকা। গোনা হয় [[MembershipBenefitUse]] থেকে,
 *     বাতিল বা মোছা বিলের সারি বাদে — ধরে রাখা বিল ফেলে দিলে সেশন ফেরে।
 *   - ছাড়: পরিকল্পনার `discount_percent` — লাইনের দাম থেকে, পয়সায় গোল। ⓘ দামেই কমে (কাউন্টারের হাতের ছাড় নয়, তাই ছাড়ের
 *     সই চায় না) — এটা বিক্রি করা সদস্যপদের শর্ত; লাইনের বর্ণনায় আর সারিতে লেখা থাকে।
 *   ⓘ সদস্যপদের আয় দিনে দিনে আসে (accrual) — ফ্রি সেশনে আলাদা দায় কাটে না।
 *
 * স্থগিত — পরিকল্পনার `freeze_max_days` পর্যন্ত (মোট, এক সদস্যপদে); মেয়াদ তত দিন পিছোয়। স্থগিত থাকাকালে আয় জমে না (ইঞ্জিন কেবল
 *   চালু সদস্যপদে accrue করে), সুবিধাও নয়; দিন শেষ হলে সকালের ঘড়ি ([[thaw()]]) আবার চালু করে, আগে খুললে বাকি দিন ফেরে।
 */
final class MembershipBenefits
{
    public const FROZEN = 'frozen';

    /** গ্রাহকের (বা তাঁর পরিবারের প্রধানের) আজকের চালু সদস্যপদ — স্থগিত নয় */
    public function current(int $customerId, CarbonImmutable $today): ?Membership
    {
        $owners = FamilyMember::query()->where('member_customer_id', $customerId)->where('may_use', true)
            ->pluck('head_customer_id')->map(fn ($id) => (int) $id)->push($customerId)->unique()->values()->all();
        $day = $today->toDateString();

        return Membership::query()->whereIn('customer_id', $owners)->where('state', Holding::ACTIVE)
            ->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)
            ->orderByRaw('customer_id = ? desc', [$customerId])->orderBy('id')->first();
    }

    /**
     * এই সেবার লাইনের দাম সদস্যের হিসাবে।
     *
     * @return array{rate: string, kind: ?string, membership_id: ?int, off: string, percent: ?string}
     */
    public function priceFor(AppointmentLine $line, int $customerId, CarbonImmutable $today): array
    {
        return $this->priceOf((int) $line->service_id, (string) $line->price, $customerId, $today, (int) $line->id);
    }

    /**
     * ⓘ বুকিং ছাড়া হাঁটা-অতিথির জন্যও (CO, ১৯ ডিসেম্বর ২০২৬) — `$freeInThisBill` = এই বিলে আগেই ফ্রি হওয়া এই সেবার সেশন।
     *
     * @return array{rate: string, kind: ?string, membership_id: ?int, off: string, percent: ?string}
     */
    public function priceOf(int $serviceId, string $price, int $customerId, CarbonImmutable $today, int $exceptLineId = 0, int $freeInThisBill = 0): array
    {
        $price = bcadd($price, '0', 4);
        $none = ['rate' => $price, 'kind' => null, 'membership_id' => null, 'off' => '0.0000', 'percent' => null];
        $membership = $this->current($customerId, $today);
        $plan = $membership === null ? null : MembershipPlan::query()->find($membership->plan_id);
        if ($membership === null || $plan === null || bccomp($price, '0', 4) <= 0) {
            return $none;
        }
        // ⭐ বিক্রির দিনের সুবিধা (snapshot) আগে — পরিকল্পনা পরে বদলালে পুরোনো সদস্যের মেয়াদে বদলায় না; পুরোনো সদস্যপদে snapshot নেই, তখন পরিকল্পনা
        $benefits = (array) ($membership->benefits ?? $plan->benefits ?? []);

        $free = (int) (((array) ($benefits['free'] ?? []))[(string) $serviceId] ?? 0);
        if ($free > 0 && $this->freeUsed((int) $membership->id, $serviceId, $exceptLineId) + $freeInThisBill < $free) {
            return ['rate' => '0.0000', 'kind' => MembershipBenefitUse::FREE, 'membership_id' => (int) $membership->id, 'off' => $price, 'percent' => null];
        }

        $percent = (string) ($benefits['discount_percent'] ?? '0');
        if (! is_numeric($percent) || bccomp($percent, '0', 4) <= 0 || bccomp($percent, '100', 4) > 0) {
            return $none;
        }
        $off = bcadd(bcadd(bcdiv(bcmul($price, $percent, 8), '100', 8), '0.005', 8), '0', 2);

        return ['rate' => bcsub($price, $off, 4), 'kind' => MembershipBenefitUse::DISCOUNT, 'membership_id' => (int) $membership->id,
            'off' => bcadd($off, '0', 4), 'percent' => bcadd($percent, '0', 2)];
    }

    /**
     * ⭐ সদস্যের পণ্যে ছাড় — সেবার ছাড়ের থেকে আলাদা হার (`product_discount_percent`; পরিকল্পনার পাতা, ২০ ডিসেম্বর ২০২৬)।
     *
     * @return array{rate: string, off: string, percent: ?string}
     */
    public function productPriceOf(string $price, int $customerId, CarbonImmutable $today): array
    {
        $price = bcadd($price, '0', 4);
        $none = ['rate' => $price, 'off' => '0.0000', 'percent' => null];
        $membership = $this->current($customerId, $today);
        if ($membership === null || bccomp($price, '0', 4) <= 0) {
            return $none;
        }
        $plan = MembershipPlan::query()->find($membership->plan_id);
        $percent = (string) (((array) ($membership->benefits ?? $plan?->benefits ?? []))['product_discount_percent'] ?? '0');
        if (! is_numeric($percent) || bccomp($percent, '0', 4) <= 0 || bccomp($percent, '100', 4) > 0) {
            return $none;
        }
        $off = bcadd(bcadd(bcdiv(bcmul($price, $percent, 8), '100', 8), '0.005', 8), '0', 2);

        return ['rate' => bcsub($price, $off, 4), 'off' => bcadd($off, '0', 4), 'percent' => bcadd($percent, '0', 2)];
    }

    /** বিল বসার পরে — কোন লাইনে কী সুবিধা গেল (একটা লাইনে একবারই; বিল আবার হলে নতুন বিলে) */
    public function record(int $lineId, array $price, int $invoiceId, int $serviceId): void
    {
        if ($price['kind'] === null) {
            return;
        }
        MembershipBenefitUse::query()->updateOrCreate(['appointment_line_id' => $lineId], [
            'membership_id' => $price['membership_id'], 'service_id' => $serviceId, 'sales_invoice_id' => $invoiceId,
            'kind' => $price['kind'], 'amount_off' => $price['off'], 'created_by' => auth()->id(),
        ]);
    }

    /** হাঁটা-অতিথির বিলে — টোকেন ধরে, বুকিং-লাইন ছাড়া */
    public function recordWalkIn(int $ticketId, array $price, int $invoiceId, int $serviceId): void
    {
        if ($price['kind'] === null) {
            return;
        }
        MembershipBenefitUse::query()->create([
            'membership_id' => $price['membership_id'], 'service_id' => $serviceId, 'appointment_line_id' => null, 'queue_ticket_id' => $ticketId,
            'sales_invoice_id' => $invoiceId, 'kind' => $price['kind'], 'amount_off' => $price['off'], 'created_by' => auth()->id(),
        ]);
    }

    /**
     * ⭐ এই মেয়াদে সেবা ধরে ফ্রি সেশন — মোট, গেছে, বাকি (গ্রাহকের পাতা; abos-64-এর ডেমো, CO ২০ ডিসেম্বর ২০২৬)।
     *   বিক্রির দিনের সুবিধা আগে, না থাকলে পরিকল্পনার।
     *
     * @return list<array{service_id: int, name: string, total: int, used: int, left: int}>
     */
    public function freeLeft(Membership $membership): array
    {
        $benefits = (array) ($membership->benefits ?? MembershipPlan::query()->find($membership->plan_id)?->benefits ?? []);
        $out = [];
        foreach ((array) ($benefits['free'] ?? []) as $serviceId => $total) {
            if ((int) $total <= 0) {
                continue;
            }
            $used = $this->freeUsed((int) $membership->id, (int) $serviceId);
            $out[] = ['service_id' => (int) $serviceId, 'name' => (string) (\App\Modules\Beauty\Models\Service::query()->find((int) $serviceId)?->name_en ?? '#'.$serviceId),
                'total' => (int) $total, 'used' => $used, 'left' => max(0, (int) $total - $used)];
        }

        return $out;
    }

    /** ফ্রি সেশন কয়টা গেল — বেঁচে থাকা বিলের (বাতিল বা মোছা নয়), এই লাইনটা বাদে (আবার বিল হলে নিজেকে গোনে না) */
    public function freeUsed(int $membershipId, int $serviceId, int $exceptLineId = 0): int
    {
        $alive = SalesInvoice::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNull('deleted_at')
            ->where('status', '!=', DocumentStatus::CANCELLED)->select('id');

        return MembershipBenefitUse::query()->where('membership_id', $membershipId)->where('service_id', $serviceId)
            ->where('kind', MembershipBenefitUse::FREE)
            // ⓘ হাঁটা-অতিথির সারিতে বুকিং-লাইন নেই (null) — সেগুলোও গোনা
            ->where(fn ($q) => $q->whereNull('appointment_line_id')->orWhere('appointment_line_id', '!=', $exceptLineId))
            ->whereIn('sales_invoice_id', $alive)->count();
    }

    /** ⭐ স্থগিত — আজ থেকে `$days` দিন; মেয়াদ তত দিন পিছোয় */
    public function freeze(Membership $membership, int $days, User $by, CarbonImmutable $today): Membership
    {
        return DB::transaction(function () use ($membership, $days, $by, $today): Membership {
            $m = Membership::query()->lockForUpdate()->findOrFail($membership->id);
            $max = (int) (MembershipPlan::query()->whereKey($m->plan_id)->value('freeze_max_days') ?? 0);
            $left = $max - (int) $m->freeze_days_used;
            $this->mustBe($by->can('beauty.membership.sell'), 'freeze_key');
            $this->mustBe($m->state === Holding::ACTIVE, 'freeze_not_active');
            $this->mustBe($max > 0 && $days >= 1 && $days <= $left, 'freeze_days_bad', ['left' => max(0, $left)]);

            $m->forceFill([
                'state' => self::FROZEN,
                'frozen_until' => $today->addDays($days - 1)->toDateString(),
                'freeze_days_used' => (int) $m->freeze_days_used + $days,
                'ends_on' => CarbonImmutable::parse($m->ends_on)->addDays($days)->toDateString(),
            ])->save();

            return $m;
        });
    }

    /** আগে খোলা — না-কাটা দিনগুলো ফেরে (মেয়াদও তত দিন এগোয়) */
    public function unfreeze(Membership $membership, User $by, CarbonImmutable $today): Membership
    {
        return DB::transaction(function () use ($membership, $by, $today): Membership {
            $m = Membership::query()->lockForUpdate()->findOrFail($membership->id);
            $this->mustBe($by->can('beauty.membership.sell'), 'freeze_key');
            $this->mustBe($m->state === self::FROZEN, 'not_frozen');
            $until = CarbonImmutable::parse($m->frozen_until);
            $unused = $until->gte($today) ? (int) $today->diffInDays($until) + 1 : 0;

            $m->forceFill([
                'state' => Holding::ACTIVE,
                'frozen_until' => null,
                'freeze_days_used' => max(0, (int) $m->freeze_days_used - $unused),
                'ends_on' => CarbonImmutable::parse($m->ends_on)->subDays($unused)->toDateString(),
            ])->save();

            return $m;
        });
    }

    /** ⭐ সকালের ঘড়ি — স্থগিতের দিন শেষ হলে আবার চালু ([[BeautyRenewals]]) */
    public function thaw(CarbonImmutable $today): int
    {
        $n = 0;
        // ⓘ সারি ধরে সেভ — অডিটে থাকে কে কবে চালু হল
        Membership::query()->where('state', self::FROZEN)->where('frozen_until', '<', $today->toDateString())->orderBy('id')->lazy(200)
            ->each(function (Membership $m) use (&$n): void {
                $m->forceFill(['state' => Holding::ACTIVE, 'frozen_until' => null])->save();
                $n++;
            });

        return $n;
    }

    /** @param array<string, mixed> $r */
    private function mustBe(bool $ok, string $key, array $r = []): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['membership' => __('beauty::prepaid.'.$key, $r)]);
        }
    }
}
