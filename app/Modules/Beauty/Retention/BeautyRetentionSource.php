<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Retention;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Retention\Contracts\RetentionSource;
use App\Core\Engines\Retention\Nudge;
use App\Core\Engines\Retention\RetentionEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\RetentionSend;
use App\Modules\Beauty\Models\Review;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ⭐ বিউটি B4 — গ্রাহক ধরে রাখার ইঞ্জিনের উৎস ([[RetentionEngine]]; module.php 'bindings')।
 *
 * - মতামত: বিল হওয়ার `beauty.retention.review_hours` ঘণ্টা পরে (৭ দিনের ভেতরে), প্রতি বুকিংয়ে একবার; লিংক টোকেন-দরজার পেছনে।
 * - আবার বুকিং: সেবার `rebook_days` পেরোলে, সেই সেবার শেষ ভিজিটের পরে আর কোনো বুকিং না থাকলে; ৩০ দিন পরে আর তাগিদ নয়।
 * - শুভেচ্ছা: জন্মদিন (গ্রাহকের birth_date) আর বিবাহবার্ষিকী (bw_customer_profiles.anniversary_on), বছরে একবার; কেবল বিউটির অতিথি।
 * ⓘ আবার বুকিং আর শুভেচ্ছা দিনের ১০টা থেকে ২০টার মধ্যে — রাতে কাউকে বিজ্ঞাপন নয়।
 * ⛔ সব ধরন ডিফল্ট বন্ধ ([[on()]]) — মালিক চালু না করলে গ্রাহককে কিছু যায় না।
 */
final class BeautyRetentionSource implements RetentionSource
{
    public const SETTING = [
        RetentionEngine::REVIEW => 'beauty.retention.review',
        RetentionEngine::REBOOK => 'beauty.retention.rebook',
        RetentionEngine::GREETING => 'beauty.retention.greet',
    ];

    /** মতামত চাওয়ার শেষ সীমা — এর বেশি পুরোনো ভিজিটে আর চাওয়া নয় */
    private const REVIEW_WITHIN_DAYS = 7;

    /** আবার বুকিংয়ের তাগিদ সেবার দিন পেরোনোর পরে এত দিন পর্যন্ত */
    private const REBOOK_GRACE_DAYS = 30;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly CustomerProfiles $profiles,
        private readonly BeautyOffers $offers,
    ) {}

    public function on(string $kind): bool
    {
        if (in_array($kind, [RetentionEngine::OFFER, RetentionEngine::WINBACK], true)) {
            return $this->offers->on($kind);
        }

        return isset(self::SETTING[$kind]) && (bool) $this->settings->get(self::SETTING[$kind], false);
    }

    public function candidates(string $kind, CarbonImmutable $now, int $limit): array
    {
        return match ($kind) {
            RetentionEngine::REVIEW => $this->reviews($now, $limit),
            RetentionEngine::REBOOK => $this->daytime($now) ? $this->rebooks($now, $limit) : [],
            RetentionEngine::GREETING => $this->daytime($now) ? $this->greetings($now, $limit) : [],
            RetentionEngine::OFFER => $this->daytime($now) ? $this->offers->birthdays($now, $limit) : [],
            RetentionEngine::WINBACK => $this->daytime($now) ? $this->offers->lapsedAutomatically($now, $limit) : [],
            default => [],
        };
    }

    public function mayPromote(int $customerId): bool
    {
        return $this->profiles->may($customerId, 'sms');
    }

    public function done(string $key): bool
    {
        return RetentionSend::query()->where('nudge_key', $key)->exists();
    }

    public function finish(Nudge $nudge): ?Nudge
    {
        // ⛔ মতামতের মতো সেবার খবরে বিজ্ঞাপনের সম্মতি লাগে না, কিন্তু গ্রাহক SMS বন্ধ করে থাকলে কিছুই নয় (CO, ১৯ ডিসেম্বর ২০২৬)
        if ($this->profiles->optedOut($nudge->customerId, 'sms')) {
            return null;
        }
        // ⭐ বিজ্ঞাপনের ভিড় নয় — দুটো বিজ্ঞাপনী SMS-এর মাঝে কমপক্ষে N দিন (সেটিং, ০ = সীমা নেই); মতামত চাওয়া বিজ্ঞাপন নয়, ছাড়
        if ($nudge->promotional && $this->promotedWithin($nudge->customerId)) {
            return null;
        }

        $final = $this->offers->finish($nudge);

        // ⭐ বিজ্ঞাপনের শেষে বন্ধের পথ — কেবল উত্তর আসার পথ চালু থাকলে, নইলে "STOP লিখুন" ফাঁকা কথা ([[\App\Modules\Beauty\Services\Digital\StopReplies]])
        if ($final !== null && $final->promotional && (bool) $this->settings->get('beauty.two_way', false)) {
            $final = new Nudge($final->kind, $final->key, $final->customerId, $final->phone,
                rtrim($final->body).' '.__('beauty::retention.stop_line'), true, $final->meta);
        }

        return $final;
    }

    /** ⓘ বিজ্ঞাপনী ধরনগুলো — যেগুলো সম্মতি চায় ([[Nudge::$promotional]]); মতামত চাওয়া সেবার খবর */
    public const PROMO_KINDS = [RetentionEngine::REBOOK, RetentionEngine::GREETING, RetentionEngine::OFFER, RetentionEngine::WINBACK, RetentionEngine::LAPSED];

    /** এই অতিথি সীমার দিনের ভেতরে কোনো বিজ্ঞাপনী SMS পেয়েছেন কি — সীমা ০ হলে কখনো না */
    private function promotedWithin(int $customerId): bool
    {
        $days = max(0, (int) $this->settings->get('beauty.retention.promo_gap_days', 0));

        return $days > 0 && RetentionSend::query()->where('customer_id', $customerId)->where('outcome', 'sent')
            ->whereIn('kind', self::PROMO_KINDS)->where('created_at', '>=', now()->subDays($days))->exists();
    }

    public function record(Nudge $nudge, string $outcome, ?int $smsId): void
    {
        // ⓘ অফারে 'skipped' (কুপন দেওয়া গেল না, SMS বন্ধ …) বছরের চাবি খরচ করে না — দিনের চাবিতে লেখা, পরে আবার চেষ্টা (Tab2-এর review ৭খ)
        if ($outcome === 'skipped' && in_array($nudge->kind, [RetentionEngine::OFFER, RetentionEngine::WINBACK], true)) {
            RetentionSend::query()->firstOrCreate(['nudge_key' => mb_substr($nudge->key.':skip:'.CarbonImmutable::today()->toDateString(), 0, 120)], [
                'kind' => $nudge->kind, 'customer_id' => $nudge->customerId, 'outcome' => $outcome, 'created_by' => auth()->id(),
            ]);

            return;
        }

        RetentionSend::query()->create([
            'kind' => $nudge->kind, 'nudge_key' => $nudge->key, 'customer_id' => $nudge->customerId,
            'outcome' => $outcome, 'sms_outbox_id' => $smsId, 'created_by' => auth()->id(),
        ]);

        if ($outcome === 'sent' && in_array($nudge->kind, [RetentionEngine::OFFER, RetentionEngine::WINBACK], true)) {
            $this->offers->record($nudge, $smsId);
        }
        if ($outcome === 'sent' && $nudge->kind === RetentionEngine::REVIEW) {
            Review::query()->create([
                'branch_id' => (int) $nudge->meta['branch_id'], 'customer_id' => $nudge->customerId,
                'appointment_id' => (int) $nudge->meta['appointment_id'], 'token_hash' => hash('sha256', (string) $nudge->meta['token']),
                'asked_at' => now(),
            ]);
        }
    }

    /**
     * হারানো গ্রাহককে এক ক্লিকে ডাকা — তালিকার পর্দা থেকে ([[LapsedGuests]]); চাবি দিনে একবার।
     *
     * @param  list<int>  $customerIds
     * @return list<Nudge>
     */
    public function lapsedNudges(array $customerIds, string $body, CarbonImmutable $today): array
    {
        $out = [];
        foreach (Customer::query()->whereKey($customerIds)->get(['id', 'phone']) as $c) {
            $out[] = new Nudge(RetentionEngine::LAPSED, 'lapsed:'.$c->id.':'.$today->toDateString(), (int) $c->id, $c->phone, $body, true);
        }

        return $out;
    }

    /** @return list<Nudge> */
    private function reviews(CarbonImmutable $now, int $limit): array
    {
        $hours = max(0, (int) $this->settings->get('beauty.retention.review_hours', 3));
        $rows = DB::table('bw_appointments as a')
            ->join((new \App\Modules\Sales\Models\SalesInvoice)->getTable().' as si', 'si.id', '=', 'a.sales_invoice_id') // ⓘ নাম মডেলের $table থেকে (sal_invoices) — আগে ভুল নাম ছিল (abos-64 ধরলেন)
            ->leftJoin('customers as c', 'c.id', '=', 'a.customer_id')
            ->where('a.company_id', CompanyContext::id())
            ->where('a.state', BookingFlow::COMPLETED)->whereNotNull('a.customer_id')
            ->whereBetween('si.created_at', [$now->subDays(self::REVIEW_WITHIN_DAYS), $now->subHours($hours)])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bw_reviews as r')->whereColumn('r.appointment_id', 'a.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bw_retention_sends as s')->where('s.company_id', CompanyContext::id())
                ->whereRaw("s.nudge_key = CONCAT('review:', a.id)"))
            ->orderBy('a.id')->limit($limit)
            ->get(['a.id', 'a.branch_id', 'a.customer_id', 'c.phone']);

        $shop = $this->shop();
        $out = [];
        foreach ($rows as $r) {
            $token = Str::random(40);
            $out[] = new Nudge(RetentionEngine::REVIEW, 'review:'.$r->id, (int) $r->customer_id, $r->phone,
                __('beauty::retention.sms.review', ['shop' => $shop, 'link' => route('beauty.public.review', $token)]), false,
                ['appointment_id' => (int) $r->id, 'branch_id' => (int) $r->branch_id, 'token' => $token]);
        }

        return $out;
    }

    /** @return list<Nudge> */
    private function rebooks(CarbonImmutable $now, int $limit): array
    {
        $today = $now->startOfDay();
        $last = DB::table('bw_appointment_lines as l')
            ->join('bw_appointments as a', 'a.id', '=', 'l.appointment_id')
            ->join('bw_services as sv', 'sv.id', '=', 'l.service_id')
            ->where('a.company_id', CompanyContext::id())->where('a.state', BookingFlow::COMPLETED)->whereNotNull('a.customer_id')
            ->whereNotNull('sv.rebook_days')->where('sv.rebook_days', '>', 0)
            ->groupBy('a.customer_id', 'l.service_id', 'sv.rebook_days', 'sv.name_en')
            ->orderBy('a.customer_id')->orderBy('l.service_id')
            ->select(['a.customer_id', 'l.service_id', 'sv.rebook_days', 'sv.name_en', DB::raw('MAX(a.starts_at) as last_at')])
            // ⓘ ভাগে ভাগে সবাই (abos-64-এর review ৫) — আগে প্রথম কয়েকশো জোড়ার পরে কেউ তাগিদ পেতেন না; থামা কেবল এই দফার সীমা ভরলে
            ->lazy(500);

        $shop = $this->shop();
        $out = [];
        foreach ($last as $r) {
            $lastAt = CarbonImmutable::parse((string) $r->last_at);
            $due = $lastAt->startOfDay()->addDays((int) $r->rebook_days);
            if ($due->greaterThan($today) || $due->addDays(self::REBOOK_GRACE_DAYS)->lessThan($today)) {
                continue;
            }
            $key = 'rebook:'.$r->customer_id.':'.$r->service_id.':'.$lastAt->toDateString();
            // ⓘ তার পরে আর কোনো বুকিং (সামনের বা হয়ে-যাওয়া) থাকলে তাগিদ নয়
            $later = DB::table('bw_appointments')->where('company_id', CompanyContext::id())->where('customer_id', $r->customer_id)
                ->where('starts_at', '>', $r->last_at)
                ->whereNotIn('state', [BookingFlow::CANCELLED, BookingFlow::NO_SHOW, BookingFlow::RESCHEDULED])->exists();
            if ($later || $this->done($key)) {
                continue;
            }
            $out[] = new Nudge(RetentionEngine::REBOOK, $key, (int) $r->customer_id, $this->phoneOf((int) $r->customer_id),
                __('beauty::retention.sms.rebook', ['shop' => $shop, 'service' => (string) $r->name_en]), true);
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /** @return list<Nudge> */
    private function greetings(CarbonImmutable $now, int $limit): array
    {
        $guests = fn ($q) => $q->selectRaw('1')->from('bw_appointments as a')->whereColumn('a.customer_id', 'customers.id')
            ->where('a.state', BookingFlow::COMPLETED);
        $shop = $this->shop();
        $out = [];

        foreach (YearlyDay::where(Customer::query()->where('company_id', CompanyContext::id())->whereNotNull('birth_date'), 'birth_date', $now)
            ->whereExists($guests)
            ->orderBy('id')->limit($limit)->get(['id', 'phone']) as $c) {
            $out[] = new Nudge(RetentionEngine::GREETING, 'birthday:'.$c->id.':'.$now->year, (int) $c->id, $c->phone,
                __('beauty::retention.sms.birthday', ['shop' => $shop]), true);
        }

        $married = YearlyDay::where(DB::table('bw_customer_profiles as p')->join('customers', 'customers.id', '=', 'p.customer_id')
            ->where('p.company_id', CompanyContext::id())->whereNotNull('p.anniversary_on'), 'p.anniversary_on', $now)
            ->whereExists($guests)
            ->orderBy('customers.id')->limit($limit)->get(['customers.id', 'customers.phone']);
        foreach ($married as $c) {
            $out[] = new Nudge(RetentionEngine::GREETING, 'anniversary:'.$c->id.':'.$now->year, (int) $c->id, $c->phone,
                __('beauty::retention.sms.anniversary', ['shop' => $shop]), true);
        }

        return array_slice($out, 0, $limit);
    }

    private function daytime(CarbonImmutable $now): bool
    {
        return $now->hour >= 10 && $now->hour < 20;
    }

    private function phoneOf(int $customerId): ?string
    {
        return Customer::query()->whereKey($customerId)->value('phone');
    }

    private function shop(): string
    {
        return (string) Company::query()->find(CompanyContext::id())?->name();
    }
}
