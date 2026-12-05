<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Services\Connect\EntryPayload;
use App\Modules\SalesIntel\Services\EntryService;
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
 */
final class ExternalApiController
{
    public function __construct(
        private readonly EntryPayload $payload,
        private readonly EntryService $entries,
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

        $source = match (true) {
            $key->kind === 'abos' => 'abos',
            $key->distributor_id !== null => 'distributor',
            default => 'office',
        };
        // ⛔ চাবি যিনি বানিয়েছেন, এই কোম্পানির মানুষ হিসেবেই — অন্য কোম্পানির মানুষ নাম ধরে আসে না
        $by = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->findOrFail((int) $key->getAttribute('created_by'));

        $data = $this->payload->resolve($request->all(), $source, $key->distributor_id);
        $entry = $this->entries->submit($this->entries->save($data, $by), $by);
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
