<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Services\Connect\CodesNotMapped;
use App\Modules\SalesIntel\Services\Connect\EntryPayload;
use App\Modules\SalesIntel\Services\Connect\WaitingEntries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function store(Request $request): JsonResponse
    {
        $kind = (string) $request->input('kind');
        $key = $this->need($request, in_array($kind, Entry::KINDS, true) ? $kind : '—');

        // ⛔ লেখক আগে যাচাই — চাবির মানুষ এই কোম্পানিতে না থাকলে অপেক্ষাতেও কিছু রাখা হয় না
        WaitingEntries::writer($key);

        try {
            $data = $this->payload->resolve($request->all(), WaitingEntries::source($key), $key->distributor_id, $key);
        } catch (CodesNotMapped $why) {
            $row = $this->waiting->hold($key, $request->all(), $why, $request->header('Idempotency-Key'));

            return response()->json(['message' => __('sales_intel::connect.waiting_for_codes'), 'data' => [
                'id' => $row->public_id, 'status' => 'waiting',
                'waiting' => array_map(fn (array $m) => ['kind' => $m['kind'], 'code' => $m['code']], $why->missing),
            ]], 202);
        }
        $entry = $this->waiting->land($key, $data);
        $request->attributes->set('si_entry_id', $entry->id);

        return response()->json(['data' => [
            'id' => $entry->public_id, 'status' => $entry->status, 'net_amount' => (string) $entry->net_amount,
        ]], 201);
    }

    private function need(Request $request, string $scope): ApiKey
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('si_api_key');
        abort_unless($key->may($scope), 403, __('sales_intel::connect.scope_missing', ['scope' => $scope]));

        return $key;
    }
}
