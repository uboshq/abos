<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Retention;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Retention\Nudge;
use App\Core\Engines\Retention\RetentionEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Beauty\Models\RetentionOffer;
use App\Modules\Beauty\Support\OtherModules;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Models\PromotionCoupon;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটি — গ্রাহক ধরে রাখার ইঞ্জিনের দুই অফার ([[RetentionEngine::OFFER]], [[RetentionEngine::WINBACK]]; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * - জন্মদিন/বিবাহবার্ষিকী: দিনের `days_before` দিন আগে; বছরে একবার (চাবি = উপলক্ষ + গ্রাহক + সেই দিনের বছর)।
 * - ফেরানো: হারানো তালিকা (৬০/৯০/১২০) থেকে বাছাই করে, বা নিজে-চলা (বাছা দাগ আর তার পরের); ⛔ একজনকে ৯০ দিনে একবারের বেশি নয় —
 *   পাঠানোর আগে গ্রাহকের সারিতে তালা ধরে দেখা ([[finish()]]), তাই দুই ঘড়ি বা দুই ক্লিক একসাথে এলেও একটাই।
 * - ছাড়: সবসময় গ্রাহকে বাঁধা এক-বারের কুপন, সেটিংয়ের কুপন-অফার থেকে ([[CouponDesk::issue()]] — বিলে কুপন-ইঞ্জিনই খাটায়);
 *   শতাংশের ছাড় হলে সেটা অফারেরই সুবিধা (PERCENT), লেখায় সেই শতাংশ। ⛔ শুধু-শতাংশের লেখা আর নেই (Tab2-এর review ৭ক, CO ১৯ ডিসেম্বর
 *   ২০২৬) — Promotion বন্ধ বা কুপন-অফার নেই হলে ছাড়ের অফার যায় না ('skipped'); শুভেচ্ছা আলাদা ধরনে (GREETING), নিজের সেটিংয়ে।
 * - 'skipped' বছরের চাবি খরচ করে না ([[BeautyRetentionSource::record()]]) — উপলক্ষের দিন না পেরোনো পর্যন্ত রোজ আবার চেষ্টা।
 * - "ফিরেছেন": অফার পাঠানোর পরে মেয়াদের ভেতরে করা চালু বুকিং ([[results()]]) — খাতায় লেখা নয়, বুকিং থেকে পড়া।
 * ⛔ সব সেটিং ডিফল্ট বন্ধ; বিজ্ঞাপন, তাই SMS-সম্মতি ছাড়া কাউকে নয় (ইঞ্জিন দেখে); SMS কেবল আউটবক্স দিয়ে।
 */
final class BeautyOffers
{
    /** একজনকে ফেরানোর অফার এত দিনে একবার */
    public const WINBACK_COOLDOWN_DAYS = 90;

    public const GREET = 'greet';

    public const LAPSED = 'winback';

    /** দুই ধরনের সেটিং — `beauty.offer.<group>.<name>` */
    public const SETTINGS = ['on', 'coupon', 'valid_days'];

    public function __construct(private readonly SettingsService $settings) {}

    public function on(string $kind): bool
    {
        $group = $this->group($kind);

        return $group !== null && (bool) $this->settings->get('beauty.offer.'.$group.'.on', false) && $this->hasSomethingToGive($group);
    }

    /** ⓘ ছাড় ছাড়া "অফার" নয় — আর ছাড় মানে কুপন: Promotion চালু আর সেটিংয়ের কুপন-অফার চালু */
    public function hasSomethingToGive(string $group): bool
    {
        return $this->couponOffer($group) !== null;
    }

    /** @return list<Nudge> */
    public function birthdays(CarbonImmutable $now, int $limit): array
    {
        $ahead = max(0, min(30, (int) $this->settings->get('beauty.offer.greet.days_before', 3)));
        $out = [];
        // ⓘ আজ থেকে `days_before` দিন সামনে পর্যন্ত — প্রথম দিন না গেলে ('skipped') পরের দিনগুলোয় আবার, উপলক্ষ পেরোনো পর্যন্ত
        for ($i = $ahead; $i >= 0 && count($out) < $limit; $i--) {
            foreach ($this->occasionsOn($now->startOfDay()->addDays($i), $limit) as $n) {
                $out[$n->key] = $n;
            }
        }

        return array_slice(array_values($out), 0, $limit);
    }

    /** @return list<Nudge> */
    private function occasionsOn(CarbonImmutable $day, int $limit): array
    {
        $guests = fn ($q) => $q->selectRaw('1')->from('bw_appointments as a')->whereColumn('a.customer_id', 'customers.id')
            ->where('a.company_id', CompanyContext::id())->where('a.state', BookingFlow::COMPLETED);
        $out = [];

        foreach (YearlyDay::where(Customer::query()->where('company_id', CompanyContext::id())->whereNotNull('birth_date'), 'birth_date', $day)
            ->whereExists($guests)
            ->orderBy('id')->limit($limit)->get(['id', 'phone']) as $c) {
            $out[] = $this->nudge(RetentionEngine::OFFER, RetentionOffer::BIRTHDAY, (int) $c->id, $c->phone, $day);
        }

        $married = YearlyDay::where(DB::table('bw_customer_profiles as p')->join('customers', 'customers.id', '=', 'p.customer_id')
            ->where('p.company_id', CompanyContext::id())->where('customers.company_id', CompanyContext::id())->whereNotNull('p.anniversary_on'), 'p.anniversary_on', $day)
            ->whereExists($guests)
            ->orderBy('customers.id')->limit($limit)->get(['customers.id', 'customers.phone']);
        foreach ($married as $c) {
            $out[] = $this->nudge(RetentionEngine::OFFER, RetentionOffer::ANNIVERSARY, (int) $c->id, $c->phone, $day);
        }

        return array_slice($out, 0, $limit);
    }

    /**
     * নিজে-চলা ফেরানো — বাছা দাগ (ডিফল্ট ৯০ দিন) আর তার পরের দাগের সবাই, যাঁরা ৯০ দিনে অফার পাননি।
     *
     * @return list<Nudge>
     */
    public function lapsedAutomatically(CarbonImmutable $now, int $limit): array
    {
        $band = (int) $this->settings->get('beauty.offer.winback.band', 90);
        $bands = array_values(array_filter(LapsedGuests::BANDS, fn (int $b): bool => $b >= $band)) ?: [LapsedGuests::BANDS[count(LapsedGuests::BANDS) - 1]];
        $ids = [];
        foreach ($bands as $b) {
            $ids = [...$ids, ...app(LapsedGuests::class)->query($b, $now->startOfDay())
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bw_retention_offers as o')->where('o.company_id', CompanyContext::id())
                    ->whereColumn('o.customer_id', 'customers.id')->where('o.kind', RetentionEngine::WINBACK)
                    ->where('o.created_at', '>=', $now->subDays(self::WINBACK_COOLDOWN_DAYS)))
                ->limit($limit)->pluck('customers.id')->map(fn ($id) => (int) $id)->all()];
            if (count($ids) >= $limit) {
                break;
            }
        }

        return $this->lapsedNudges(array_slice($ids, 0, $limit), $now);
    }

    /**
     * তালিকা থেকে বাছা গ্রাহকদের ফেরানোর অফার — চাবি দিনে একবার; ৯০ দিনের পাহারা [[finish()]]-এ।
     *
     * @param  list<int>  $customerIds
     * @return list<Nudge>
     */
    public function lapsedNudges(array $customerIds, CarbonImmutable $now): array
    {
        $out = [];
        foreach (Customer::query()->where('company_id', CompanyContext::id())->whereKey($customerIds)->orderBy('id')->get(['id', 'phone']) as $c) {
            $out[] = $this->nudge(RetentionEngine::WINBACK, RetentionOffer::LAPSED, (int) $c->id, $c->phone, $now->startOfDay());
        }

        return $out;
    }

    /**
     * পাঠানোর আগে — ঠান্ডা-সময় (ফেরানো), তারপর কুপন আর শেষ লেখা। null = এবার নয়।
     */
    public function finish(Nudge $nudge): ?Nudge
    {
        $group = $this->group($nudge->kind);
        if ($group === null) {
            return $nudge;
        }

        $today = CarbonImmutable::today();
        if ($nudge->kind === RetentionEngine::WINBACK) {
            // ⓘ গ্রাহকের সারিতে তালা — একই মুহূর্তের দ্বিতীয় পাঠানো প্রথমটার সারি দেখে
            Customer::query()->whereKey($nudge->customerId)->lockForUpdate()->value('id');
            $recent = RetentionOffer::query()->where('customer_id', $nudge->customerId)->where('kind', RetentionEngine::WINBACK)
                ->where('created_at', '>=', CarbonImmutable::now()->subDays(self::WINBACK_COOLDOWN_DAYS))->exists();
            if ($recent) {
                return null;
            }
        }

        $occasionDay = CarbonImmutable::parse((string) $nudge->meta['day']);
        $validDays = max(1, min(365, (int) $this->settings->get('beauty.offer.'.$group.'.valid_days', $group === self::GREET ? 14 : 30)));
        $validTo = ($nudge->kind === RetentionEngine::OFFER ? $occasionDay : $today)->addDays($validDays);
        $coupon = $this->coupon($group, $nudge->customerId, $today, $validTo);
        if ($coupon === null) {
            return null;
        }
        $percent = $this->percentOf((int) $coupon->promotion_id);
        // ⓘ কুপন অফারের মেয়াদে কাটা হলে লেখায় সেই শেষ দিন — "১৫ পর্যন্ত" বলে ১০-এ বন্ধ নয়
        if ($coupon?->valid_to !== null && $coupon->valid_to->toDateString() < $validTo->toDateString()) {
            $validTo = CarbonImmutable::parse($coupon->valid_to->toDateString());
        }

        $words = [
            'shop' => (string) Company::query()->find(CompanyContext::id())?->name(),
            'percent' => $percent, 'code' => $coupon?->code, 'until' => $validTo->format('d/m/Y'),
        ];
        $body = __('beauty::retention.offer.'.$nudge->meta['occasion'], $words)
            .($percent > 0 ? ' '.__('beauty::retention.offer.percent', $words) : '')
            .' '.__('beauty::retention.offer.code', $words)
            .' '.__('beauty::retention.offer.until', $words);

        return new Nudge($nudge->kind, $nudge->key, $nudge->customerId, $nudge->phone, $body, true, [
            ...$nudge->meta, 'percent' => $percent, 'coupon_id' => $coupon->id, 'valid_from' => $today->toDateString(), 'valid_to' => $validTo->toDateString(),
        ]);
    }

    /** পাঠানো অফারের সারি — তাগিদের চাবিতে একবারই */
    public function record(Nudge $nudge, ?int $smsId): void
    {
        RetentionOffer::query()->create([
            'kind' => $nudge->kind, 'occasion' => (string) $nudge->meta['occasion'], 'nudge_key' => $nudge->key, 'customer_id' => $nudge->customerId,
            'percent' => (int) ($nudge->meta['percent'] ?? 0), 'coupon_id' => $nudge->meta['coupon_id'] ?? null,
            'valid_from' => (string) $nudge->meta['valid_from'], 'valid_to' => (string) $nudge->meta['valid_to'],
            'sms_outbox_id' => $smsId, 'created_by' => auth()->id(),
        ]);
    }

    /**
     * অফারের ফল — পাঠানো সময়ের ভেতরে: কতজন পেলেন, কতজন মেয়াদের ভেতরে বুক করলেন ("ফিরেছেন"), কুপন কতবার খাটল।
     *
     * @return array{rows: list<array<string, mixed>>, by: array<string, array{sent: int, returned: int, used: int, rate: string}>}
     */
    public function results(CarbonImmutable $from, CarbonImmutable $to, ?string $occasion = null): array
    {
        $company = CompanyContext::id();
        // ⓘ প্রথম চালু বুকিং অফারের পরে (মেয়াদের শেষ দিনের পরের দিন পর্যন্ত খোঁজা); "মেয়াদের ভেতরে" কি না দেখা হয় নিচে, বুকিংয়ের
        //   শাখার ক্যালেন্ডারে (Tab2-এর review ৭গ) — সার্ভারের অঞ্চলের তারিখে নয়
        $first = fn ($q) => $q->from('bw_appointments as b')->where('b.company_id', $company)
            ->whereColumn('b.customer_id', 'o.customer_id')->whereColumn('b.created_at', '>', 'o.created_at')
            ->whereRaw('b.created_at < DATE_ADD(o.valid_to, INTERVAL 2 DAY)')
            ->whereNotIn('b.state', [BookingFlow::CANCELLED, BookingFlow::RESCHEDULED]);
        $returned = fn ($q) => $first($q->selectRaw('MIN(b.created_at)'));
        $returnedBranch = fn ($q) => $first($q->select('b.branch_id'))->orderBy('b.created_at')->orderBy('b.id')->limit(1);

        $rows = DB::table('bw_retention_offers as o')->where('o.company_id', $company)
            ->whereBetween('o.created_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($occasion !== null, fn ($q) => $q->where('o.occasion', $occasion))
            ->select(['o.id', 'o.public_id', 'o.kind', 'o.occasion', 'o.customer_id', 'o.percent', 'o.coupon_id', 'o.valid_to', 'o.created_at'])
            ->selectSub($returned, 'returned_at')->selectSub($returnedBranch, 'returned_branch')
            ->orderByDesc('o.created_at')->orderByDesc('o.id')->limit(2000)->get();

        $used = [];
        $couponIds = $rows->pluck('coupon_id')->filter()->map(fn ($id) => (int) $id)->all();
        if ($couponIds !== [] && OtherModules::on('promotion')) {
            $used = PromotionCoupon::query()->whereKey($couponIds)->pluck('used_count', 'id')->map(fn ($n) => (int) $n)->all();
        }

        $customers = Customer::query()->whereKey($rows->pluck('customer_id')->unique()->all())->get()->keyBy('id');
        $by = [];
        $out = [];
        foreach ($rows as $r) {
            $c = $customers->get((int) $r->customer_id);
            $wasUsed = $r->coupon_id !== null && ($used[(int) $r->coupon_id] ?? 0) > 0;
            if ($r->returned_at !== null
                && BranchClock::dateOf($r->returned_branch, CarbonImmutable::parse((string) $r->returned_at)) > CarbonImmutable::parse((string) $r->valid_to)->toDateString()) {
                $r->returned_at = null;
            }
            $out[] = [
                'public_id' => (string) $r->public_id, 'occasion' => (string) $r->occasion,
                'customer' => $c?->nameWithPoint() ?? '—', 'customer_key' => $c?->public_id,
                'sent_at' => CarbonImmutable::parse((string) $r->created_at), 'valid_to' => CarbonImmutable::parse((string) $r->valid_to),
                'percent' => (int) $r->percent, 'coupon' => $r->coupon_id !== null, 'coupon_used' => $wasUsed,
                'returned_at' => $r->returned_at !== null ? CarbonImmutable::parse((string) $r->returned_at) : null,
            ];
            $by[$r->occasion] ??= ['sent' => 0, 'returned' => 0, 'used' => 0, 'rate' => '0.0'];
            $by[$r->occasion]['sent']++;
            $by[$r->occasion]['returned'] += $r->returned_at !== null ? 1 : 0;
            $by[$r->occasion]['used'] += $wasUsed ? 1 : 0;
        }
        foreach ($by as $k => $v) {
            $by[$k]['rate'] = bcdiv(bcmul((string) $v['returned'], '100', 4), (string) max(1, $v['sent']), 1);
        }

        return ['rows' => $out, 'by' => $by];
    }

    private function nudge(string $kind, string $occasion, int $customerId, ?string $phone, CarbonImmutable $day): Nudge
    {
        $key = $kind === RetentionEngine::OFFER
            ? 'offer:'.$occasion.':'.$customerId.':'.$day->year
            : 'winback:'.$customerId.':'.$day->toDateString();

        // ⓘ লেখা [[finish()]]-এ — কুপনের কোড তখনই জানা যায়
        return new Nudge($kind, $key, $customerId, $phone, '', true, ['occasion' => $occasion, 'day' => $day->toDateString()]);
    }

    private function group(string $kind): ?string
    {
        return match ($kind) {
            RetentionEngine::OFFER => self::GREET,
            RetentionEngine::WINBACK => self::LAPSED,
            default => null,
        };
    }

    /** কুপন-অফারের শতাংশ সুবিধা (থাকলে) — লেখায় আর তালিকায় দেখানোর জন্য; টাকার ছাড় হলে ০ */
    private function percentOf(int $promotionId): int
    {
        $amount = PromotionBenefit::query()->where('promotion_id', $promotionId)->where('kind', BenefitKind::PERCENT->value)->value('amount');

        return $amount === null ? 0 : max(0, min(100, (int) $amount));
    }

    /** কুপন-অফার (Promotion মডিউল চালু, কোড মিলল, ধরন কুপন, চালু) — না হলে null */
    private function couponOffer(string $group): ?Promotion
    {
        $code = trim((string) $this->settings->get('beauty.offer.'.$group.'.coupon', ''));
        if ($code === '' || ! OtherModules::on('promotion')) {
            return null;
        }

        return Promotion::query()->where('code', $code)->where('type', PromotionType::COUPON->value)
            ->where('status', PromotionStatus::ACTIVE->value)->first();
    }

    /** গ্রাহকের নিজের এক-বারের কুপন, অফারের মেয়াদের ভেতরে কাটা; না হলে null (তখন অফার যায় না) */
    private function coupon(string $group, int $customerId, CarbonImmutable $from, CarbonImmutable $to): ?PromotionCoupon
    {
        $offer = $this->couponOffer($group);
        if ($offer === null) {
            return null;
        }

        $start = $offer->starts_on !== null && $offer->starts_on->toDateString() > $from->toDateString() ? $offer->starts_on->toDateString() : $from->toDateString();
        $end = $offer->ends_on !== null && $offer->ends_on->toDateString() < $to->toDateString() ? $offer->ends_on->toDateString() : $to->toDateString();
        if ($end < $start) {
            return null;
        }

        try {
            return app(OfferCoupons::class)->issue($offer, $customerId, $start, $end);
        } catch (ValidationException $e) {
            report($e);

            return null;
        }
    }
}
