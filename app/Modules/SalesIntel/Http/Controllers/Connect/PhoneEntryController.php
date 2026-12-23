<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\Support\PhoneInput;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductUnit;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\Connect\EntryPayload;
use App\Modules\SalesIntel\Services\EntryCalculator;
use App\Modules\SalesIntel\Services\EntryRules;
use App\Modules\SalesIntel\Services\EntryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ ফোনে SR-এর এন্ট্রি — নমুনা v4-এর পর্দা ২২ (মালিক, ৫ ডিসেম্বর ২০২৬: "সমস্ত অ্যাপ্রুভাল দিয়ে দেওয়া হয়েছে")।
 *
 * ⓘ ওয়েবের একই সেবা আর একই চাবি: লেখা `sales_intel.entry.create`; টাকা সার্ভারেই হিসাব ([[EntryPayload]] → [[EntryService]])।
 * ⓘ ফোন নেট না পেলে জমা রাখে, নেট এলে পাঠায় — একই কাজ একই `Idempotency-Key` (দরজায় বাধ্যতামূলক, [[RemembersAPhoneWrite]]),
 *   তাই দুবার পৌঁছালেও এন্ট্রি একটাই।
 * ⛔ নিজের এন্ট্রিই দেখে ও বদলায় (`created_by`); জমার পরে বদল নয় ([[Entry::isEditable()]])। প্রাইমারি অফিসের — ফোনে নয়।
 */
final class PhoneEntryController implements HasMiddleware
{
    /** ফোনে যেগুলো লেখা যায় — প্রাইমারি অফিস/ওয়েবের (নমুনা v4, পর্দা ২২-এর নিয়ম ৩) */
    public const PHONE_KINDS = ['secondary', 'delivery', 'return', 'collection'];

    public function __construct(
        private readonly EntryPayload $payload,
        private readonly EntryService $entries,
        private readonly EntryRules $rules,
    ) {}

    /** ⛔ প্রতিটা দরজায় লেখার চাবি — ওয়েবের এন্ট্রির একই (ভিতরের abort_unless দ্বিতীয় পাহারা হিসেবে থাকে) */
    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.entry.create')];
    }

    /** পর্দা খোলার সব তথ্য একবারে — আমি কে, কোন পথ খোলা, ডিস্ট্রিবিউটর, রুট, দোকান, পণ্য আর দর */
    public function setup(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('sales_intel.entry.create'), 403);

        $me = TeamMember::query()->where('user_id', $request->user()->id)->where('is_active', true)->first();
        $products = Product::query()->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn', 'sale_price', 'purchase_price']);
        $cartons = ProductUnit::query()->whereIn('product_id', $products->pluck('id'))->where('factor', '>', 1)
            ->get(['product_id', 'factor'])->groupBy('product_id')->map(fn ($u) => (string) $u->max('factor'));

        return response()->json(['data' => [
            'me' => $me === null ? null : ['id' => $me->id, 'code' => $me->code, 'name' => $me->name, 'position' => $me->position],
            'kinds' => collect(self::PHONE_KINDS)->mapWithKeys(fn (string $k) => [$k => [
                'label' => __('sales_intel::message.entry_kind.'.$k),
                'modes' => $this->rules->modesFor($k),
            ]])->all(),
            'methods' => collect(EntryService::METHODS)->mapWithKeys(fn (string $m) => [$m => __('sales_intel::message.method.'.$m)])->all(),
            'reasons' => collect(EntryCalculator::REASONS)->mapWithKeys(fn (string $r) => [$r => __('sales_intel::message.reason.'.$r)])->all(),
            'distributors' => Distributor::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])->values(),
            'routes' => SalesRoute::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'distributor_id'])->values(),
            'outlets' => Outlet::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'distributor_id'])->values(),
            'products' => $products->map(fn (Product $p) => [
                'id' => $p->id, 'code' => $p->code, 'name' => $p->name_bn ?: $p->name_en,
                'rate' => (string) $p->sale_price, 'carton' => $cartons->get($p->id, '1'),
            ])->values(),
        ]]);
    }

    /** আমার এন্ট্রি — অবস্থা ধরে (পর্দা ১৮-এর একই ট্যাব) */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('sales_intel.entry.create'), 403);
        $status = PhoneInput::text($request, 'status', '');

        $rows = Entry::query()->where('created_by', $request->user()->id)
            ->when(in_array($status, Entry::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->with('distributor:id,code,name')
            ->orderByDesc('entry_date')->orderByDesc('id')->paginate(100)->withQueryString();

        // ⓘ ফোন প্রথম পাতা পড়ে (সর্বশেষ ১০০টা); পুরনোগুলো `?page=` দিয়ে — `meta`-তে কত পাতা
        return response()->json([
            'data' => collect($rows->items())->map(fn (Entry $e) => $this->row($e))->values(),
            'meta' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $entry = $this->mine($request, $id)->load(['lines', 'distributor:id,code,name']);

        return response()->json(['data' => $this->row($entry) + [
            'lines' => $entry->lines->map(fn ($l) => [
                'product_id' => $l->product_id, 'qty' => (string) $l->qty, 'qty_returned' => (string) $l->qty_returned,
                'qty_free' => (string) $l->qty_free, 'qty_reached' => $l->qty_reached === null ? null : (string) $l->qty_reached,
                'reason' => $l->reason, 'rate' => (string) $l->rate, 'amount' => (string) $l->amount,
            ])->values(),
        ]]);
    }

    /** নতুন এন্ট্রি — `submit: true` হলে সাথে সাথে জমা */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('sales_intel.entry.create'), 403);
        abort_unless(in_array($request->input('kind'), self::PHONE_KINDS, true), 422, __('sales_intel::connect.kind_not_on_phone'));

        return $this->keep($request, null, 201);
    }

    /** খসড়া বা সংশোধনে ফেরত এন্ট্রি বদলানো */
    public function update(Request $request, string $id): JsonResponse
    {
        $entry = $this->mine($request, $id);
        $request->merge(['kind' => $entry->kind]);

        return $this->keep($request, $entry, 200);
    }

    public function submit(Request $request, string $id): JsonResponse
    {
        $entry = $this->entries->submit($this->mine($request, $id), $request->user());

        return response()->json(['data' => $this->row($entry)]);
    }

    private function keep(Request $request, ?Entry $entry, int $status): JsonResponse
    {
        $data = $this->payload->resolve($request->all(), 'sr');

        // ⓘ SR না বললে আমি নিজে — ফোনের মানুষটা দলের SR হলে
        $data['sr_member_id'] ??= TeamMember::query()->where('user_id', $request->user()->id)->where('position', 'sr')->value('id');

        $saved = $this->entries->save($data, $request->user(), $entry);

        if ($request->boolean('submit')) {
            $saved = $this->entries->submit($saved, $request->user());
        }

        return response()->json(['data' => $this->row($saved)], $status);
    }

    private function mine(Request $request, string $id): Entry
    {
        abort_unless($request->user()?->can('sales_intel.entry.create'), 403);

        $entry = Entry::query()->where('public_id', $id)->first();
        abort_if($entry === null || (int) $entry->getAttribute('created_by') !== (int) $request->user()->id, 404);

        return $entry;
    }

    /** @return array<string, mixed> */
    private function row(Entry $e): array
    {
        return [
            'id' => $e->public_id,
            'kind' => $e->kind,
            'mode' => $e->mode,
            'entry_date' => $e->entry_date->toDateString(),
            'distributor' => $e->distributor === null ? null : ['id' => $e->distributor->id, 'code' => $e->distributor->code, 'name' => $e->distributor->name],
            'status' => $e->status,
            'net_amount' => (string) $e->net_amount,
            'reference' => $e->reference,
            'decision_note' => $e->getAttribute('decision_note'),
            'editable' => $e->isEditable(),
        ];
    }
}
