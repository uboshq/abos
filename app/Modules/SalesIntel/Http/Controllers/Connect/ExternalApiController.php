<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\Support\PhoneInput;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiCall;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\WaitingEntry;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\Connect\CodeBook;
use App\Modules\SalesIntel\Services\Connect\CodesNotMapped;
use App\Modules\SalesIntel\Services\Connect\EntryPayload;
use App\Modules\SalesIntel\Services\Connect\StockCounts;
use App\Modules\SalesIntel\Services\Connect\WaitingEntries;
use App\Modules\SalesIntel\Services\EntryService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বাইরের API — `/api/v1/sales-intel/ext/…` (নমুনা v4-এর পর্দা ১৯; মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * পড়া (`read`): পণ্য, ডিস্ট্রিবিউটর, দোকান — কোড ধরে, কারণ বাইরের সফটওয়্যার আমাদের id জানে না।
 * পাঠানো (ধরনের নামের চাবি): একটা এন্ট্রি; এসেই "জমা" — যন্ত্রের খসড়া শেষ করার কেউ নেই, তাই সরাসরি যাচাইয়ের অপেক্ষায়
 *   (AM-এর দৈনিক যাচাই বা অনুমোদনের ছক)। ⛔ নিজে পাশ নয় — ওয়েব আর ফোনের একই পথ ([[EntryService]])।
 * ⓘ একই পাঠানো দুবার নয় — `Idempotency-Key` বাধ্যতামূলক ([[RemembersAPhoneWrite]] `required`)।
 * ⓘ কোথা থেকে এল: ABOS-সংযোগের চাবি → `abos`; ডিস্ট্রিবিউটরের চাবি → `distributor`; বাকি (কোম্পানির ERP) → `office` (পরিকল্পনা §৪.১)।
 * ⓘ কার নামে লেখা: চাবি যিনি বানালেন — চাবির দায় তাঁর; ⛔ তাই তিনি নিজে এই এন্ট্রিতে সিদ্ধান্ত দেন না (অন্য কেউ দেন)।
 * ⭐ তাদের কোড আমাদের কোডে বা এই চাবির মেলানো তালিকায় না পেলে — 202: পুরো এন্ট্রি অপেক্ষায়, কোন কোডগুলো মেলাতে হবে সেই তালিকাসহ
 *    ([[WaitingEntries]]; নমুনা v6, মালিক ৭ ডিসেম্বর ২০২৬)। কোড মেলালে নিজে ঢোকে।
 */
final class ExternalApiController
{
    public function __construct(
        private readonly EntryPayload $payload,
        private readonly WaitingEntries $waiting,
        private readonly EntryService $entries,
        private readonly StockCounts $stock,
        private readonly CodeBook $codes,
    ) {}

    public function products(Request $request): JsonResponse
    {
        $this->need($request, 'read');

        return response()->json(['data' => Product::query()->orderBy('code')->get(['code', 'name_en', 'name_bn', 'sale_price', 'purchase_price'])
            ->map(fn (Product $p) => ['code' => $p->code, 'name' => $p->name_en ?: $p->name_bn, 'name_bn' => $p->name_bn,
                'shop_rate' => (string) $p->sale_price, 'distributor_rate' => (string) $p->purchase_price])->values()]);
    }

    public function distributors(Request $request): JsonResponse
    {
        $key = $this->need($request, 'read');

        return response()->json(['data' => Distributor::query()->where('is_active', true)
            ->when($key->distributor_id !== null, fn ($q) => $q->whereKey($key->distributor_id))
            ->orderBy('code')->get(['code', 'name', 'phone'])->values()]);
    }

    public function outlets(Request $request): JsonResponse
    {
        $key = $this->need($request, 'read');

        return response()->json(['data' => Outlet::query()->where('is_active', true)
            ->when($key->distributor_id !== null, fn ($q) => $q->where('distributor_id', $key->distributor_id))
            ->with('distributor:id,code')->orderBy('code')->get()
            ->map(fn (Outlet $o) => ['code' => $o->code, 'name' => $o->name, 'distributor' => $o->distributor?->code])->values()]);
    }

    /**
     * ⭐ SR-দের তালিকা (নমুনা v6-এর পর্দা ২৭, "GET SR"; মালিক ৭ ডিসেম্বর ২০২৬) — তাদের সফটওয়্যার আমাদের SR-কোড শিখে নেয়।
     * ⛔ ডিপোর চাবিতে কেবল সেই ডিপোর রুটের SR; ফোন নম্বর বাইরে যায় না (মানুষের নিজের তথ্য — কোড আর নামই যথেষ্ট)।
     */
    public function team(Request $request): JsonResponse
    {
        $key = $this->need($request, 'read');

        $routes = SalesRoute::query()->where('is_active', true)->whereNotNull('sr_member_id')
            ->when($key->distributor_id !== null, fn ($q) => $q->where('distributor_id', $key->distributor_id))
            ->orderBy('code')->get(['sr_member_id', 'code'])->groupBy('sr_member_id');

        return response()->json(['data' => TeamMember::query()->where('is_active', true)->where('position', 'sr')
            ->when($key->distributor_id !== null, fn ($q) => $q->whereIn('id', $routes->keys()))
            ->orderBy('code')->get(['id', 'code', 'name'])
            ->map(fn (TeamMember $m) => ['code' => $m->code, 'name' => $m->name,
                'routes' => ($routes->get($m->id) ?? collect())->pluck('code')->values()->all()])->values()]);
    }

    /**
     * ⭐ "আমার পাঠানোর ফল" (নমুনা v6-এর পর্দা ২৭) — এই চাবির প্রতিটা পাঠানো এখন কোথায়: ঢুকেছে (আর যাচাইয়ে কী হল),
     * অপেক্ষায় (কোন কোড বাকি), বাদ (কারণ), না ফেরানো (কারণ)।
     * ⓘ কেবল নিজের চাবির — অন্য চাবির কিছু দেখা যায় না। একই Idempotency-Key-এর ফল একটাই (শেষ ডাক)।
     * ⓘ সময়: `from`/`to` (Y-m-d), না দিলে শেষ ৭ দিন; ৩১ দিনের বেশি এক ডাকে নয়। `idempotency_key` দিলে কেবল সেটা।
     */
    public function results(Request $request): JsonResponse
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('si_api_key');
        $in = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);
        $to = isset($in['to']) ? CarbonImmutable::parse($in['to'])->endOfDay() : CarbonImmutable::now()->endOfDay();
        $from = isset($in['from']) ? CarbonImmutable::parse($in['from'])->startOfDay() : $to->subDays(6)->startOfDay();
        abort_if($from->greaterThan($to), 422, __('sales_intel::connect.results_range'));
        abort_if($from->diffInDays($to) > 31, 422, __('sales_intel::connect.results_range'));

        $calls = ApiCall::query()->where('api_key_id', $key->id)->where('method', 'POST')
            ->where('path', 'like', '%/ext/entries')
            ->whereBetween('created_at', [$from, $to])
            ->when(isset($in['idempotency_key']), fn ($q) => $q->where('idempotency_key', $in['idempotency_key']))
            ->orderByDesc('id')->limit(500)->get();

        // ⓘ একই Idempotency-Key-এর কয়েকটা ডাক — যে ডাকটা আসলে কাজ করেছে (প্রথম 201/202) সেটাই ফল; পরের ডাকগুলো তার উত্তরের
        //    পুনরাবৃত্তি, তাতে এন্ট্রির id লেখা থাকে না। কোনোটা না খাটলে শেষ ফেরানোটাই ফল।
        $calls = $calls->groupBy(fn (ApiCall $c) => $c->idempotency_key ?? 'call-'.$c->id)
            ->map(fn ($same) => $same->filter(fn (ApiCall $c) => in_array($c->status, [201, 202], true))->sortBy('id')->first() ?? $same->sortByDesc('id')->first())
            ->sortByDesc('id')->values();
        // ⓘ আসল ডাকটা সময়ের ঘরের আগে পড়লে এখানে কেবল পুনরাবৃত্তি — এন্ট্রির id আসল ডাক থেকে নেওয়া
        foreach ($calls->filter(fn (ApiCall $c) => $c->status === 201 && $c->entry_id === null && $c->idempotency_key !== null) as $replay) {
            $replay->entry_id = ApiCall::query()->where('api_key_id', $key->id)->where('idempotency_key', $replay->idempotency_key)
                ->whereNotNull('entry_id')->orderBy('id')->value('entry_id');
        }
        $entries = Entry::query()->whereIn('id', $calls->pluck('entry_id')->filter())->get(['id', 'public_id', 'status', 'net_amount'])->keyBy('id');
        $waiting = WaitingEntry::query()->where('api_key_id', $key->id)
            ->whereIn('idempotency_key', $calls->where('status', 202)->pluck('idempotency_key')->filter())
            ->with('entry:id,public_id,status,net_amount')->get()->keyBy('idempotency_key');

        $show = fn (?Entry $e): ?array => $e === null ? null
            : ['id' => $e->public_id, 'status' => $e->status, 'net_amount' => (string) $e->net_amount];

        return response()->json(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'data' => $calls->map(function (ApiCall $c) use ($entries, $waiting, $show): array {
            $row = ['idempotency_key' => $c->idempotency_key, 'sent_at' => $c->created_at->toIso8601String(), 'http_status' => $c->status];
            $held = $c->status === 202 && $c->idempotency_key !== null ? $waiting->get($c->idempotency_key) : null;

            return match (true) {
                $c->status === 200 => $row + ['result' => 'test'],
                $c->entry_id !== null => $row + ['result' => 'landed', 'entry' => $show($entries->get($c->entry_id))],
                $held instanceof WaitingEntry && $held->status === 'landed' => $row + ['result' => 'landed', 'entry' => $show($held->entry)],
                $held instanceof WaitingEntry && $held->status === 'dropped' => $row + ['result' => 'dropped', 'reason' => $held->drop_reason],
                $held instanceof WaitingEntry => $row + ['result' => 'waiting', 'waiting' => $held->missing],
                default => $row + ['result' => 'refused', 'reason' => $c->error],
            };
        })->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $kind = PhoneInput::posted($request, 'kind');
        $key = $this->need($request, in_array($kind, Entry::KINDS, true) ? $kind : '—');

        // ⛔ লেখক আগে যাচাই — চাবির মানুষ এই কোম্পানিতে না থাকলে অপেক্ষাতেও কিছু রাখা হয় না
        WaitingEntries::writer($key);

        if ($key->is_test) {
            return $this->rehearse($request, $key);
        }

        try {
            $data = $this->payload->resolve($request->all(), WaitingEntries::source($key), $key->distributor_id, $key);
        } catch (CodesNotMapped $why) {
            $row = $this->waiting->hold($key, $request->all(), $why, $request->header('Idempotency-Key'));

            return response()->json(['message' => __('sales_intel::connect.waiting_for_codes'), 'data' => [
                'id' => $row->public_id, 'status' => 'waiting',
                'waiting' => array_map(fn (array $m) => ['kind' => $m['kind'], 'code' => $m['code']], $why->missing),
            ]], 202);
        }
        // ⓘ তাদের Idempotency-Key ওয়েবহুকের "entry.landed"-এও যায় — অপেক্ষার পরে ঢোকার খবরের মতোই, যাতে তাদের সফটওয়্যার
        //    খবরটা নিজের পাঠানোর সাথে মেলাতে পারে (আগে সরাসরি ঢুকলে null যেত; Mac sidbg ১১ ডিসেম্বর ২০২৬)
        $entry = $this->waiting->land($key, $data, null, $request->header('Idempotency-Key'));
        $request->attributes->set('si_entry_id', $entry->id);

        return response()->json(['data' => [
            'id' => $entry->public_id, 'status' => $entry->status, 'net_amount' => (string) $entry->net_amount,
        ]], 201);
    }

    /**
     * ⭐ ডিপোর মজুদ — `POST /stock` (পরিকল্পনার গ-৫; নমুনা v6-এর পর্দা ২৭ "POST মজুদ")।
     *
     * ⓘ দিনশেষের ছবি: ডিপো, দিন, পণ্য ধরে পরিমাণ ([[StockCounts]])। একই দিনে আবার পাঠালে নতুনটা বসে — তাই একই পাঠানো দুবার এলেও
     *   ক্ষতি নেই; তবু `Idempotency-Key` এন্ট্রির মতোই বাধ্যতামূলক (একই উত্তর ফেরে)।
     * ⛔ মজুদ একটা ছবি, অপেক্ষায় রাখার মতো লেনদেন নয়: অচেনা কোড থাকলে পুরোটা ফেরে (422, কোন কোড), কোডগুলো মেলানোর তালিকায় ওঠে;
     *   মেলানোর পরের পাঠানো সোজা বসে।
     */
    public function stock(Request $request): JsonResponse
    {
        $key = $this->need($request, 'stock');

        DB::beginTransaction();
        $keep = false;
        try {
            try {
                $stock = $this->payload->resolveStock($request->all(), $key->distributor_id, $key);
            } catch (CodesNotMapped $why) {
                if (! $key->is_test) {
                    $this->codes->remember($key, $why->missing);
                    $keep = true;
                }

                return response()->json(['message' => __('sales_intel::connect.stock_codes'), 'test' => $key->is_test ?: null,
                    'errors' => ['codes' => array_map(fn (array $m) => ['kind' => $m['kind'], 'code' => $m['code']], $why->missing)]], $key->is_test ? 200 : 422);
            }
            $r = $this->stock->record($key, $stock);
            if ($key->is_test) {
                return response()->json(['message' => __('sales_intel::connect.test_ok'), 'test' => true,
                    'data' => ['status' => 'would_land', 'as_of' => $stock['as_of'], 'products' => $r['products']]], 200);
            }
            $keep = true;

            return response()->json(['data' => ['status' => 'landed', 'as_of' => $stock['as_of'], 'products' => $r['products'], 'removed' => $r['removed']]], 201);
        } finally {
            // ⓘ পরীক্ষার চাবিতে কিছুই থাকে না; আসলে ভুল (422-এর যাচাই) হলেও আধা-লেখা থাকে না
            $keep ? DB::commit() : DB::rollBack();
        }
    }

    /**
     * ⭐ পরীক্ষার চাবির পাঠানো (নমুনা v6-এর পর্দা ২৭; পরিকল্পনার গ-৯) — আসলের সব যাচাই একই পথে চলে (কোড, সীমা, দর, টাকার হিসাব),
     *   তারপর সব ফিরিয়ে নেওয়া (rollback): এন্ট্রি, অপেক্ষার সারি, কোডের তালিকা, খবর — কিছুই থাকে না, রিপোর্টে কিছু গোনা হয় না।
     * ⓘ উত্তর ২০০ আর `"test": true` — আসলের ২০১/২০২ থেকে আলাদা, যাতে তাদের সফটওয়্যার ভুলে পরীক্ষাকে আসল না ভাবে।
     */
    private function rehearse(Request $request, ApiKey $key): JsonResponse
    {
        DB::beginTransaction();
        try {
            try {
                $data = $this->payload->resolve($request->all(), WaitingEntries::source($key), $key->distributor_id, $key);
            } catch (CodesNotMapped $why) {
                return response()->json(['message' => __('sales_intel::connect.test_waiting'), 'test' => true, 'data' => [
                    'status' => 'waiting',
                    'waiting' => array_map(fn (array $m) => ['kind' => $m['kind'], 'code' => $m['code']], $why->missing),
                ]], 200);
            }
            // ⓘ কেবল রাখা (খসড়া), জমা নয় — জমা দিলে অনুমোদনের ছক যাচাইকারীদের খবর দিত; টাকার হিসাব রাখাতেই হয়
            $entry = $this->entries->save($data, WaitingEntries::writer($key));

            return response()->json(['message' => __('sales_intel::connect.test_ok'), 'test' => true, 'data' => [
                'status' => 'would_land', 'net_amount' => (string) $entry->net_amount,
            ]], 200);
        } finally {
            DB::rollBack();
        }
    }

    private function need(Request $request, string $scope): ApiKey
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('si_api_key');
        abort_unless($key->may($scope), 403, __('sales_intel::connect.scope_missing', ['scope' => $scope]));

        return $key;
    }
}
