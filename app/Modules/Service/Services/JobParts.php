<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\Actor;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Models\QuoteLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্রাহক "হ্যাঁ" বললে কোটেশনের যন্ত্রাংশ শাখার গুদামে ধরে রাখা (১৮ ডিসেম্বর ২০২৬, সার্ভিসের আন্তর্জাতিক ফাঁক ৩ —
 *   ServiceTitan / SAP Service-এর "parts reservation")।
 *
 * ⓘ ধরা মানে `reserved` — মাল তাকেই থাকে, কেবল কাউন্টার আর অন্য কাজ সেটা আর পায় না। যা নেই তা ঘাটতি: কাজ তখন
 *   "যন্ত্রাংশের অপেক্ষা"-য় যায়, মেরামতে নয়। ⓘ বিল (কাউন্টার নিজে ধরে), ওয়ারেন্টির যন্ত্রাংশ বের করা, বাতিল আর নতুন
 *   কোটেশন — সবখানে আগে ছাড়া হয় ([[release()]]), তাই একই মাল দুইবার ধরা থাকে না।
 */
final class JobParts
{
    public const SOURCE = 'service_job';

    public function __construct(private readonly StockService $stock, private readonly SettingsService $settings) {}

    public function on(): bool
    {
        return (bool) $this->settings->get('service.parts.reserve', true);
    }

    /**
     * ⓘ কাজের শাখার প্রধান গুদাম; না থাকলে সেখানকার একমাত্র চালু গুদাম। অনুমান নয় — একাধিক আর কোনোটা প্রধান নয় হলে `null`।
     */
    public function warehouseFor(JobCard $job, ?\App\Modules\Service\Models\FieldVisit $atVisit = null): ?Warehouse
    {
        // ⭐ ফাঁক ৭৯ — মাঠের কাজ: ভ্যানওয়ালা টেকনিশিয়ানের খোলা সাইট-ভিজিট থাকলে যন্ত্রাংশ তাঁর ভ্যান থেকে
        $van = $this->vanFor($job, $atVisit);
        if ($van !== null) {
            return $van;
        }

        // ⓘ শাখার নিজের গুদাম না থাকলে কোম্পানির শাখাহীন গুদাম
        foreach (array_unique([$job->branch_id, null]) as $branch) {
            $rows = Warehouse::query()->withoutGlobalScopes()
                ->where('company_id', $job->company_id)
                ->where('is_active', true)
                ->when($branch === null, fn ($q) => $q->whereNull('branch_id'), fn ($q) => $q->where('branch_id', $branch))
                ->orderByDesc('is_default')->orderBy('id')->limit(2)->get();
            if ($rows->isNotEmpty()) {
                break;
            }
        }

        $first = $rows->first();
        if ($first === null) {
            return null;
        }

        return ($first->is_default || $rows->count() === 1) ? $first : null;
    }

    /** ⭐ ফাঁক ৭৯ — কাজের সবচেয়ে নতুন খোলা/শেষ সাইট-ভিজিটের টেকনিশিয়ানের চালু ভ্যান; নেই তো null */
    /**
     * ⛔ abos-64 (৭৯ খ/গ) — ভ্যান কেবল খোলা ভিজিটে; শেষ হওয়া ভিজিটে কেবল তখন, যখন বিল হচ্ছে সেই ভিজিটেই, বাসায় ($atVisit, ফাঁক ৭৭)।
     *   দোকানে এনে সারানো হলে মাল শাখার গুদাম থেকে। নিষ্ক্রিয় টেকনিশিয়ানের ভ্যান নয়।
     */
    /**
     * ⓘ রিভিউ (abos-64): বাসায় বিলের গুদাম — চালু, কাজের শাখার বা শাখাহীন; ভ্যান হলে কেবল এই ভিজিটের টেকনিশিয়ানের ভ্যান
     *
     * @return \Illuminate\Support\Collection<int, Warehouse>
     */
    public function collectWarehouses(JobCard $job, \App\Modules\Service\Models\FieldVisit $visit): \Illuminate\Support\Collection
    {
        $vans = \App\Modules\Service\Models\Technician::query()->withoutGlobalScopes()->where('company_id', $job->company_id)
            ->whereNotNull('van_warehouse_id')->pluck('van_warehouse_id')->map(fn ($id): int => (int) $id)->all();
        $mine = $this->vanFor($job, $visit)?->id;

        return Warehouse::query()->withoutGlobalScopes()->where('company_id', $job->company_id)->where('is_active', true)
            ->where(fn ($q) => $q->where('branch_id', $job->branch_id)->orWhereNull('branch_id')->when($mine !== null, fn ($q) => $q->orWhere('id', $mine)))
            ->orderBy('id')->get()
            ->filter(fn (Warehouse $w): bool => ! in_array((int) $w->id, $vans, true) || (int) $w->id === (int) $mine)->values();
    }

    public function vanFor(JobCard $job, ?\App\Modules\Service\Models\FieldVisit $atVisit = null): ?Warehouse
    {
        $visit = $atVisit !== null && (int) $atVisit->job_card_id === (int) $job->id
            && in_array($atVisit->state, [...\App\Modules\Service\Models\FieldVisit::OPEN, \App\Modules\Service\Models\FieldVisit::DONE], true)
            ? $atVisit
            : \App\Modules\Service\Models\FieldVisit::query()->withoutGlobalScopes()->where('company_id', $job->company_id)
                ->where('job_card_id', $job->id)->whereIn('state', \App\Modules\Service\Models\FieldVisit::OPEN)
                ->orderByDesc('scheduled_at')->orderByDesc('id')->first();
        $vanId = $visit === null ? null : \App\Modules\Service\Models\Technician::query()->withoutGlobalScopes()
            ->whereKey((int) $visit->technician_id)->where('is_active', true)->value('van_warehouse_id');

        return $vanId === null ? null : Warehouse::query()->withoutGlobalScopes()->where('company_id', $job->company_id)
            ->where('is_active', true)->find((int) $vanId);
    }

    /**
     * ⭐ ধরা — যতটা আছে ততটা; বাকিটা ঘাটতির তালিকায় ফেরে (পণ্যের নাম আর কত কম)।
     * ⛔ লক করা কার্ড নিয়েই ডাকতে হবে। আগের ধরা আগে ছাড়া হয়, তাই দুইবার ডাকলেও দ্বিগুণ ধরা হয় না।
     *
     * @return list<array{name: string, short: string}>
     */
    public function reserve(JobCard $job): array
    {
        $this->release($job);
        if (! $this->on() || $job->isWarrantyLike()) {
            return [];
        }

        $parts = $this->partsOf($job);
        if ($parts === []) {
            return [];
        }

        $warehouse = $this->warehouseFor($job);
        $short = [];
        foreach ($parts as $productId => $qty) {
            $product = Product::query()->find($productId);
            if ($product === null || $product->isService()) {
                continue;
            }
            // ⛔ পড়া আর ধরা এক লেনদেনে, তালাসহ — নইলে দুই কাজ একই শেষ মাল দুইবার ধরত (TwoJobsKeptTheLastPartTest)
            $take = $warehouse === null ? '0' : DB::transaction(function () use ($product, $warehouse, $qty, $job): string {
                $have = $this->stock->lockedAvailableQty($product, $warehouse);
                $take = bccomp($have, $qty, 4) >= 0 ? $qty : (bccomp($have, '0', 4) > 0 ? $have : '0');
                if (bccomp($take, '0', 4) > 0) {
                    $this->stock->move(
                        product: $product, warehouse: $warehouse, sourceType: self::SOURCE, sourceId: (int) $job->id,
                        reserved: $take, date: now(), documentNo: $job->document_no,
                    );
                }

                return $take;
            });
            if (bccomp($take, '0', 4) > 0 && $job->parts_released_at !== null) {
                // ⭐ ফাঁক ১২৮ — আবার ধরা হলো: "তাকে ফেরানো" চিহ্ন মোছে
                JobCard::query()->whereKey($job->id)->update(['parts_released_at' => null]);
                $job->parts_released_at = null;
            }
            $missing = bcsub($qty, $take, 4);
            if (bccomp($missing, '0', 4) > 0) {
                $short[] = ['name' => (string) $product->name(), 'short' => Money::quantity($missing)];
            }
        }

        // ⭐ সার্ভিসের ফাঁক ২২ — মজুদে কম: ডেস্ক আর কেনাকাটার লোক তখনই জানুক ([[tellShort()]])
        if ($short !== []) {
            $this->tellShort($job, $short);
        }

        return $short;
    }

    /**
     * ⭐ ফাঁক ৮৩ (১৯ ডিসেম্বর ২০২৬) — কাজ থেকেই বিশেষ অর্ডার: ঘাটতির যন্ত্রাংশে ক্রয়-চাহিদার খসড়া (Purchase-এর সাধারণ চাহিদা —
     *   অনুমোদন, সই, অর্ডার, মাল আসা সব সেখানকার নিয়মে)। ⓘ ঘাটতি = দরকার − এই কাজে ধরা − গুদামে খালি।
     *   ⛔ একটা খোলা চাহিদা থাকতে আরেকটা নয়; মেরামতের আগের ধাপগুলোতেই।
     */
    public function specialOrder(JobCard $job, ?string $note = null): \App\Modules\Purchase\Models\PurchaseRequisition
    {
        return DB::transaction(function () use ($job, $note) {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if (! in_array($locked->status, [JobCard::DIAGNOSING, JobCard::AWAITING_CONSENT, JobCard::AWAITING_PARTS, JobCard::IN_REPAIR], true)) {
                throw ValidationException::withMessages(['special_order' => __('service::validation.special_order_stage')]);
            }
            if ($locked->special_order_id !== null) {
                $open = \App\Modules\Purchase\Models\PurchaseRequisition::query()->find($locked->special_order_id);
                // ⓘ খোলা = বাতিল নয়, আর মাল এখনো আসেনি (কোন ধাপে দেওয়া হোক — abos-64)
                if ($open !== null && $open->status !== DocumentStatus::CANCELLED && $locked->special_order_arrived_at === null && $this->missing($locked) !== []) {
                    throw ValidationException::withMessages(['special_order' => __('service::validation.special_order_open', ['no' => $open->document_no])]);
                }
            }
            $lines = [];
            foreach ($this->missing($locked) as $productId => $qty) {
                // ⭐ ফাঁক ১৪২ — বাছা দর থাকলে আনুমানিক দর আর সরবরাহকারীর নাম চাহিদায়
                $chosen = \App\Modules\Service\Models\PartQuote::query()->with('supplier')->where('job_card_id', $locked->id)
                    ->where('product_id', $productId)->where('chosen', true)->first();
                $lines[] = ['product_id' => $productId, 'qty' => $qty, 'estimated_rate' => $chosen?->rate,
                    'narration' => mb_substr($locked->document_no.($chosen?->supplier ? ' · '.$chosen->supplier->name() : ''), 0, 250)];
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['special_order' => __('service::validation.special_order_nothing')]);
            }
            // ⓘ চাহিদা কাজের শাখায় — হেডারে অন্য/সব শাখা বাছা থাকলেও (abos-64)
            $pr = \App\Core\Support\CompanyContext::inBranch($locked->branch_id === null ? null : (int) $locked->branch_id,
                fn () => app(\App\Modules\Purchase\Services\PurchaseRequisitionService::class)->create([
                    'needed_by' => now()->addDays(3)->toDateString(),
                    'purpose' => mb_substr(__('service::field.special_order_purpose', ['no' => $locked->document_no, 'device' => $locked->deviceName()]), 0, 250),
                    'narration' => $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 300),
                ], $lines));
            $locked->forceFill(['special_order_id' => $pr->id, 'special_order_arrived_at' => null])->save();
            JobEvent::query()->create([
                'job_card_id' => $locked->id, 'from_state' => $locked->status, 'to_state' => $locked->status,
                'note' => mb_substr(__('service::message.special_order_made', ['no' => $pr->document_no]), 0, 300),
                'technician_id' => $locked->technician_id, 'user_id' => Actor::userId(), 'happened_at' => now(),
            ]);

            return $pr;
        });
    }

    /**
     * ⭐ ফাঁক ৮৩ — বিশেষ অর্ডারে যন্ত্রাংশের অপেক্ষায় থাকা কাজ: সব মাল এখন পাওয়া গেলে ধরে, মেরামতে নেয়, গ্রাহককে SMS।
     *   ⓘ আগে কেবল গোনা (ধরা নয়) — না এলে কিছুই লেখা হয় না, ঘাটতির খবরও আবার যায় না। কনসোল থেকে ([[ServicePartsArrived]])।
     */
    public function arrived(): int
    {
        $n = 0;
        $ids = JobCard::query()->withoutGlobalScope('user-branch')
            ->whereIn('status', JobCard::OPEN_STATES)->whereNotNull('special_order_id')->whereNull('special_order_arrived_at')
            ->orderBy('id')->pluck('id');
        foreach ($ids as $id) {
            $job = JobCard::query()->find($id);
            if ($job === null || $this->missing($job) !== []) {
                continue;
            }
            // ⓘ মাল এসেছে — যে ধাপেই থাকুক চিহ্ন বসে; কেবল যন্ত্রাংশের অপেক্ষায়, আটকানো নয় এমন কাজ নিজে মেরামতে যায় (abos-64)
            if ($job->status !== JobCard::AWAITING_PARTS || $job->hold_since !== null) {
                $job->forceFill(['special_order_arrived_at' => now()])->save();

                continue;
            }
            $moved = DB::transaction(function () use ($id): bool {
                /** @var JobCard $locked */
                $locked = JobCard::query()->lockForUpdate()->findOrFail($id);
                if ($locked->status !== JobCard::AWAITING_PARTS || $locked->hold_since !== null || $this->reserve($locked) !== []) {
                    return false;
                }
                $locked->special_order_arrived_at = now();
                app(JobWorkflow::class)->enter($locked, JobCard::IN_REPAIR, __('service::message.special_order_arrived'));

                return true;
            });
            if ($moved) {
                app(JobWorkflow::class)->text($job->fresh(), 'service::sms.parts_arrived');
                $n++;
            }
        }

        return $n;
    }

    /**
     * ⓘ পণ্য → এখনো কত নেই (দরকার − এই কাজে ধরা − গুদামে খালি); সেবা-পণ্য বাদ।
     *
     * @return array<int, string>
     */
    private function missing(JobCard $job): array
    {
        $warehouse = $this->warehouseFor($job);
        $held = $this->held($job);
        $out = [];
        foreach ($this->partsOf($job) as $productId => $qty) {
            $product = Product::query()->find($productId);
            if ($product === null || $product->isService()) {
                continue;
            }
            $free = $warehouse === null ? '0' : $this->stock->availableQty($product, $warehouse);
            $short = bcsub(bcsub($qty, $held[$productId] ?? '0', 4), $free, 4);
            if (bccomp($short, '0', 4) > 0) {
                $out[$productId] = $short;
            }
        }

        return $out;
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ১২৮ — অলস ধরা: আটকে রাখা কাজ (আটকের দিন থেকে) বা যন্ত্রাংশের অপেক্ষার কাজ (ধাপের শুরু থেকে)
     *   `service.parts.reserve_days` দিনের বেশি পড়ে থাকলে তার ধরা মাল তাকে ফেরে, কাউন্টার আর অন্য কাজ পায়।
     *   ⓘ ০ = বন্ধ। কাজ আবার চললে (আটক ছাড়া, মেরামতে যাওয়া) [[reserve()]] আবার ধরে। কনসোল থেকে ([[ServicePartsIdle]])।
     */
    public function releaseIdle(): int
    {
        $days = (int) $this->settings->get('service.parts.reserve_days', 0);
        if ($days <= 0) {
            return 0;
        }
        $cutoff = now()->subDays($days);
        $ids = JobCard::query()->withoutGlobalScope('user-branch')
            ->whereIn('status', JobCard::OPEN_STATES)->whereNull('parts_released_at')
            ->where(fn ($q) => $q->where('hold_since', '<=', $cutoff)
                ->orWhere(fn ($w) => $w->where('status', JobCard::AWAITING_PARTS)->where('stage_since', '<=', $cutoff)))
            ->orderBy('id')->pluck('id');
        $n = 0;
        foreach ($ids as $id) {
            $done = DB::transaction(function () use ($id): bool {
                /** @var JobCard $locked */
                $locked = JobCard::query()->withoutGlobalScope('user-branch')->lockForUpdate()->findOrFail($id);
                if ($locked->parts_released_at !== null || $this->held($locked) === []) {
                    return false;
                }
                $this->release($locked);
                $locked->forceFill(['parts_released_at' => now()])->save();
                $locked->auditAction('parts_released', __('service::message.parts_released_idle'));

                return true;
            });
            $n += $done ? 1 : 0;
        }

        return $n;
    }

    /** ⓘ এই কাজের নামে যতটা এখনো ধরা, ততটাই ফেরে; কিছু না থাকলে কিছুই লেখা হয় না */
    public function release(JobCard $job): void
    {
        /*
         * ⛔ sv26c: বন্ধ কাজের ধরা মাল "ছাড়ুন" চাপার পরও [[held()]] ধরা দেখাত। held() দেয়াল ছাড়া পড়ে (কাজের নিজের সারি, যে শাখা/গুদামেই
         *   হোক), আর StockService::releaseReservedBy() পড়ে চলতি মানুষের দেয়াল/কোম্পানির ভেতরে — দুটো আলাদা সারি দেখত। এখন ছাড়াও
         *   held()-এর একই সারি থেকে: কাজের কোম্পানির, পণ্য-গুদাম ধরে যা এখনো ধরা, ঠিক ততটা ছাড়া (তালা দিয়ে, এক লেনদেনে)।
         */
        DB::transaction(function () use ($job): void {
            $rows = StockMovement::query()->withoutGlobalScopes()
                ->where('company_id', $job->company_id)->where('source_type', self::SOURCE)->where('source_id', $job->id)
                ->lockForUpdate()->get(['product_id', 'warehouse_id', 'reserved_change'])
                ->groupBy(fn ($m) => $m->product_id.'|'.$m->warehouse_id);
            foreach ($rows as $group) {
                $still = (string) $group->reduce(fn (string $s, $m) => bcadd($s, (string) $m->reserved_change, 4), '0');
                if (bccomp($still, '0', 4) <= 0) {
                    continue;
                }
                $product = Product::query()->withoutGlobalScopes()->find((int) $group->first()->product_id);
                $warehouse = Warehouse::query()->withoutGlobalScopes()->find((int) $group->first()->warehouse_id);
                if ($product === null || $warehouse === null) {
                    continue;
                }
                $this->stock->move(product: $product, warehouse: $warehouse, sourceType: self::SOURCE, sourceId: (int) $job->id,
                    reserved: bcmul($still, '-1', 4), date: now(), documentNo: $job->document_no);
            }
        });
    }

    /**
     * ⓘ কাজের পাতার জন্য — পণ্য ধরে এখন কত ধরা আছে।
     *
     * @return array<int, string>
     */
    public function held(JobCard $job): array
    {
        return StockMovement::query()->withoutGlobalScopes()
            ->where('source_type', self::SOURCE)->where('source_id', $job->id)
            ->groupBy('product_id')
            ->selectRaw('product_id, COALESCE(SUM(reserved_change), 0) as still')
            ->get()
            ->filter(fn ($r): bool => bccomp((string) $r->still, '0', 4) > 0)
            ->mapWithKeys(fn ($r): array => [(int) $r->product_id => (string) $r->still])
            ->all();
    }

    /**
     * ⓘ ধরা মাল দরকারের চেয়ে বেশি কি না (পণ্য ধরে) — কেবল তখনই ছেড়ে আবার ধরা হয় ([[JobBilling::recordUse()]])।
     *   ⛔ abos-64: সমান হলে বা এখনো ঘাটতিতে (দরকার > ধরা) কিছুই নয় — নইলে প্রতি সংরক্ষণে মজুদের খাতায় অকারণ সারি,
     *   আর ঘাটতির খবর আবার যেত।
     *
     * @param  array<int, string>  $held
     */
    public function holdsMoreThanNeeded(JobCard $job, array $held): bool
    {
        $need = $this->partsOf($job);
        foreach ($held as $id => $qty) {
            if (bccomp((string) $qty, $need[$id] ?? '0', 4) > 0) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> পণ্য → মোট পরিমাণ (একই পণ্য দুই সারিতে থাকলে যোগ) */
    public function partsOf(JobCard $job): array
    {
        $parts = [];
        QuoteLine::query()->where('job_card_id', $job->id)->where('kind', QuoteLine::PART)->whereNotNull('product_id')->get()
            ->each(function (QuoteLine $l) use (&$parts): void {
                $id = (int) $l->product_id;
                // ⭐ ফাঁক ৩৬ — যতটা সত্যিই লাগল ([[QuoteLine::billedQty()]]); লেখা না থাকলে কোটেশনের পুরোটা
                $parts[$id] = bcadd($parts[$id] ?? '0', $l->billedQty(), 4);
            });

        return array_filter($parts, fn (string $q): bool => bccomp($q, '0', 4) > 0);
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ২২ (১৯ ডিসেম্বর ২০২৬) — কাজের যন্ত্রাংশ মজুদে কম পড়লে খবর: কাজ ভাগ করেন যাঁরা (`service.job.assign`) আর
     *   কেনার চাহিদা খোলেন যাঁরা (`purchase.requisition.create`) — কী, কত কম, কোন কাজে; চাহিদার পাতার লিংক।
     *   ⛔ আগে কেবল কাজের ইতিহাসে লেখা থাকত — কেউ চাহিদার পাতা না খুললে কেনা হত না, যন্ত্র পড়ে থাকত।
     *   ⓘ একই কাজে একই ঘাটতির খবর একবারই (key)।
     *
     * @param  list<array{name: string, short: string}>  $short
     */
    private function tellShort(JobCard $job, array $short): void
    {
        $list = implode(', ', array_map(fn (array $p): string => $p['name'].' × '.$p['short'], $short));
        $title = __('service::notify.parts_short', ['no' => $job->document_no, 'list' => $list]);
        $url = \Illuminate\Support\Facades\Route::has('service.parts.index') ? route('service.parts.index') : null;
        $notify = app(\App\Core\Services\NotificationService::class);

        \App\Models\User::query()->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey(\App\Core\Support\CompanyContext::id()))
            ->get()->filter(fn (\App\Models\User $u): bool => $u->can('service.job.assign') || $u->can('purchase.requisition.create'))
            ->each(fn (\App\Models\User $u) => $notify->send($u, 'service.parts_short', $title, null, $url,
                priority: 'high', key: 'svc-short:'.$job->id.':'.md5($list), about: $job));
    }
}
