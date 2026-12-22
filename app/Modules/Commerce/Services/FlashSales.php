<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\Money;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Commerce\Models\FlashSale;
use App\Modules\Commerce\Models\FlashSaleLine;
use App\Modules\Commerce\Models\FlashSaleUse;
use App\Modules\Commerce\Models\Storefront;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ D5চ (24 Dec 2026) — ফ্ল্যাশ সেল।
 *
 * ── ⛔ নিয়ম ─────────────────────────────────────────────────────
 * - ছাড় তাই সই লাগে (মালিক: যেকোনো ছাড়ে সই; কোম্পানির সুইচে চালু/বন্ধ) — [[submit()]] সইয়ের ইঞ্জিনে পাঠায়;
 *   ছক বন্ধ থাকলে সরাসরি চালু। শেষ সইয়ে [[applySigned()]]।
 * - দাম তাকেই বসে ([[ShopShelf]]): সই হওয়া, সময়ের ভেতরে, একক বাকি — তখন তাকের দাম আর সেলের দামের কমটা।
 *   অর্ডারে সেই দামই বিক্রয় আদেশের সারিতে যায় ([[OnlineOrders::place()]]) — আলাদা ছাড়ের সারি নেই।
 * - মোট সীমা আর ক্রেতাপিছু সীমা অর্ডার বসার লেনদেনে, সেলের সারিতে তালা দিয়ে ([[claim()]]) — একসাথে দুই ক্রেতা শেষ এককটা পান না।
 * - অর্ডার বাতিলে একক ফেরে ([[release()]]), একবারই।
 * - সই হওয়া সেল আর বদলায় না; থামানো যায় ([[stop()]])।
 */
final class FlashSales
{
    public const MODULE = 'commerce';

    public const ACTION = 'flash_sale';

    public function __construct(
        private readonly ApprovalEngine $approvals,
        private readonly ShopShelf $shelf,
    ) {}

    /**
     * ⓘ এই মুহূর্তে চালু সেলের সারি, পণ্য ধরে — একাধিক থাকলে কম দামেরটা।
     *
     * @param  list<int>  $productIds
     * @return array<int, FlashSaleLine>
     */
    public static function liveLines(Storefront $shop, array $productIds, ?DateTimeInterface $at = null): array
    {
        if ($productIds === []) {
            return [];
        }

        $at ??= now();
        $out = [];

        $lines = FlashSaleLine::query()->with('sale')
            ->whereIn('product_id', $productIds)
            ->whereHas('sale', fn ($q) => $q->where('storefront_id', $shop->id)->where('status', FlashSale::APPROVED)
                ->where('starts_at', '<=', $at)->where('ends_at', '>=', $at))
            ->orderBy('price')->orderBy('id')->get();

        foreach ($lines as $line) {
            $left = $line->left();

            if (isset($out[(int) $line->product_id]) || ($left !== null && bccomp($left, '0', 4) <= 0)) {
                continue;
            }

            $out[(int) $line->product_id] = $line;
        }

        return $out;
    }

    /**
     * খসড়া রাখা বা বদলানো — কেবল খসড়া বা ফেরানো সেল।
     *
     * @param  array{name: string, starts_at: string, ends_at: string}  $data
     * @param  list<array{product_id: int, price: string, units_cap: ?string, per_buyer: ?string}>  $lines
     */
    public function save(Storefront $shop, ?FlashSale $sale, array $data, array $lines): FlashSale
    {
        if ($sale !== null && ! in_array($sale->status, [FlashSale::DRAFT, FlashSale::REJECTED], true)) {
            throw ValidationException::withMessages(['name' => __('commerce::flash.refuse.locked')]);
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('commerce::flash.refuse.no_lines')]);
        }

        // ⛔ সেলের দাম তাকের এখনকার দামের কম হতে হবে — নইলে এটা ছাড় নয়, দাম বাড়ানো
        $products = \App\Modules\Inventory\Models\Product::query()->whereIn('id', array_column($lines, 'product_id'))->get();
        $shelf = $this->shelf->linesFor($shop, $products->all());

        foreach ($lines as $l) {
            $base = $shelf[$l['product_id']]->price ?? null;

            if ($base === null || bccomp((string) $l['price'], '0', 4) <= 0 || bccomp((string) $l['price'], $base, 4) >= 0) {
                throw ValidationException::withMessages(['lines' => __('commerce::flash.refuse.price', [
                    'product' => $products->firstWhere('id', $l['product_id'])?->name_en ?? '#'.$l['product_id'],
                    'base' => $base === null ? '—' : Money::format($base, 2),
                ])]);
            }
        }

        return DB::transaction(function () use ($shop, $sale, $data, $lines): FlashSale {
            $sale ??= new FlashSale(['company_id' => CompanyContext::id(), 'storefront_id' => $shop->id, 'created_by' => auth()->id()]);
            $sale->fill(['name' => $data['name'], 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'status' => FlashSale::DRAFT, 'approval_id' => null]);
            $sale->save();

            $sale->lines()->delete();

            foreach ($lines as $l) {
                $sale->lines()->create(['product_id' => $l['product_id'], 'price' => $l['price'], 'units_cap' => $l['units_cap'] ?: null, 'per_buyer' => $l['per_buyer'] ?: null]);
            }

            return $sale->fresh(['lines']) ?? $sale;
        });
    }

    /** ⭐ চালুর জন্য পাঠানো — সইয়ের ছক থাকলে অপেক্ষা, না থাকলে সরাসরি সই হওয়া */
    public function submit(FlashSale $sale): FlashSale
    {
        return DB::transaction(function () use ($sale): FlashSale {
            $fresh = FlashSale::query()->with('lines')->lockForUpdate()->findOrFail($sale->id);

            if (! in_array($fresh->status, [FlashSale::DRAFT, FlashSale::REJECTED], true) || $fresh->ends_at->isPast()) {
                throw ValidationException::withMessages(['name' => __('commerce::flash.refuse.locked')]);
            }

            $amount = $this->discountValue($fresh);

            if ($this->approvals->requires(self::MODULE, self::ACTION, $amount, class_basename(FlashSale::class))) {
                $fresh->forceFill(['status' => FlashSale::PENDING])->save();
                $approval = $this->approvals->request(document: $fresh, module: self::MODULE, action: self::ACTION, amount: $amount,
                    reason: $fresh->name, userId: auth()->id());

                if ($approval !== null) {
                    $fresh->forceFill(['approval_id' => $approval->id])->save();

                    return $fresh;
                }
            }

            $fresh->forceFill(['status' => FlashSale::APPROVED])->save();
            $fresh->auditAction('flash_sale_approved', $fresh->name);

            return $fresh;
        });
    }

    public function applySigned(Approval $approval): void
    {
        $sale = FlashSale::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)->whereKey($approval->approvable_id)->first();

        if ($sale === null || $sale->status !== FlashSale::PENDING) {
            return;
        }

        if ($approval->status === Approval::REJECTED) {
            $sale->forceFill(['status' => FlashSale::REJECTED])->save();

            return;
        }

        if ($approval->status === Approval::APPROVED) {
            $sale->forceFill(['status' => FlashSale::APPROVED])->save();
            $approval->markUsed();
        }
    }

    public function stop(FlashSale $sale): void
    {
        DB::transaction(function () use ($sale): void {
            $fresh = FlashSale::query()->lockForUpdate()->findOrFail($sale->id);

            if (! in_array($fresh->status, [FlashSale::APPROVED, FlashSale::PENDING, FlashSale::DRAFT], true)) {
                throw ValidationException::withMessages(['name' => __('commerce::flash.refuse.locked')]);
            }

            $fresh->forceFill(['status' => FlashSale::STOPPED])->save();
            $fresh->auditAction('flash_sale_stopped', $fresh->name);
        });
    }

    /**
     * ⭐ অর্ডার বসার লেনদেনের ভেতরে — সারিতে তালা, এখনো চালু কি না, মোট আর ক্রেতাপিছু সীমা, তারপর গোনা।
     * ⛔ ডাকতে হবে লেনদেনের ভেতরে; না মিললে পুরো অর্ডার ফেরে।
     */
    public function claim(int $lineId, int $customerId, string $qty, int $orderId): void
    {
        $line = FlashSaleLine::query()->with('sale')->lockForUpdate()->findOrFail($lineId);
        $sale = $line->sale;
        $refuse = fn () => ValidationException::withMessages(['lines' => __('commerce::flash.refuse.gone', ['product' => $line->product?->name_en ?? '#'.$line->product_id])]);

        if ($sale === null || $sale->status !== FlashSale::APPROVED || now()->lt($sale->starts_at) || now()->gt($sale->ends_at)) {
            throw $refuse();
        }

        if ($line->units_cap !== null && bccomp(bcadd((string) $line->units_sold, $qty, 4), (string) $line->units_cap, 4) > 0) {
            throw $refuse();
        }

        if ($line->per_buyer !== null) {
            $had = (string) FlashSaleUse::query()->where('flash_sale_line_id', $line->id)->where('customer_id', $customerId)->whereNull('released_at')
                ->selectRaw('COALESCE(SUM(qty), 0) as s')->value('s');

            if (bccomp(bcadd($had, $qty, 4), (string) $line->per_buyer, 4) > 0) {
                throw ValidationException::withMessages(['lines' => __('commerce::flash.refuse.per_buyer', ['max' => Money::quantity($line->per_buyer, 4)])]);
            }
        }

        $line->units_sold = bcadd((string) $line->units_sold, $qty, 4);
        $line->save();

        FlashSaleUse::query()->create(['flash_sale_line_id' => $line->id, 'online_order_id' => $orderId, 'customer_id' => $customerId, 'qty' => $qty]);
    }

    /** ⭐ অর্ডার বাতিলে সেলের একক ফেরত — একবারই; ডাকতে হবে লেনদেনের ভেতরে */
    public function release(int $orderId): void
    {
        $uses = FlashSaleUse::query()->where('online_order_id', $orderId)->whereNull('released_at')->lockForUpdate()->get();

        foreach ($uses as $use) {
            $line = FlashSaleLine::query()->lockForUpdate()->find($use->flash_sale_line_id);

            if ($line !== null) {
                $left = bcsub((string) $line->units_sold, (string) $use->qty, 4);
                $line->units_sold = bccomp($left, '0', 4) > 0 ? $left : '0';
                $line->save();
            }

            $use->forceFill(['released_at' => now()])->save();
        }
    }

    /** ⓘ সইয়ের অঙ্ক — প্রতি এককে কত কম, সীমা থাকলে সীমা দিয়ে গুণ (না থাকলে এক একক) */
    private function discountValue(FlashSale $sale): string
    {
        $products = \App\Modules\Inventory\Models\Product::query()->whereIn('id', $sale->lines->pluck('product_id'))->get();
        $shop = Storefront::acrossBranches()->findOrFail($sale->storefront_id);
        $shelf = $this->shelf->linesFor($shop, $products->all());
        $sum = '0';

        foreach ($sale->lines as $l) {
            $base = $shelf[(int) $l->product_id]->price ?? (string) $l->price;
            $off = bcsub($base, (string) $l->price, 4);
            $sum = bcadd($sum, bcmul(bccomp($off, '0', 4) > 0 ? $off : '0', (string) ($l->units_cap ?? '1'), 4), 4);
        }

        return $sum;
    }
}
