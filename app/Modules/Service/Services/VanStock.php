<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Inventory\Services\StockTransferService;
use App\Modules\Inventory\Services\WarehouseService;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\VanLevel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৯ — টেকনিশিয়ানের ভ্যানের মজুদ (ServiceTitan/Zoho FSM-এর "truck stock"), ১৯ ডিসেম্বর ২০২৬।
 *
 * ⓘ ভ্যান = Inventory-র একটা সাধারণ গুদাম, টেকনিশিয়ানের শাখায় ([[WarehouseService::create()]]) — মজুদ, খরচ, গণনা, দেয়াল সব
 *   আগের মতোই। ⓘ মাল ঢোকে নিয়মিত স্থানান্তরে (শাখার প্রধান গুদাম → ভ্যান, [[StockTransferService]]): পাঠানো আর বুঝে নেওয়া
 *   Inventory-র পর্দায়, তাদের চাবিতে।
 * ⓘ মাঠে লাগানো যন্ত্রাংশ ভ্যান থেকেই বাদ: যে কাজে ভ্যানওয়ালা টেকনিশিয়ানের খোলা/শেষ সাইট-ভিজিট আছে, তার যন্ত্রাংশ ধরা হয়
 *   ভ্যানে, আর বিলের গুদামও সেটাই আগে বাছা থাকে ([[JobParts::warehouseFor()]])।
 * ⓘ আবার ভরার তালিকা = প্রতিটা ভরার মাত্রা − ভ্যানে এখন যা আছে (হাতে, ধরা বাদে নয়: ধরা মালও ভ্যানেই আছে); ঘাটতিগুলো দিয়ে একটা
 *   স্থানান্তরের খসড়া।
 */
final class VanStock
{
    public function __construct(
        private readonly WarehouseService $warehouses,
        private readonly StockTransferService $transfers,
        private readonly StockService $stock,
    ) {}

    /** ⓘ ভ্যানের গুদাম খোলা — একবারই; টেকনিশিয়ানের শাখায় (শাখাহীন টেকনিশিয়ানে নয়) */
    public function open(Technician $technician): Warehouse
    {
        return DB::transaction(function () use ($technician): Warehouse {
            /** @var Technician $locked */
            $locked = Technician::acrossBranches()->lockForUpdate()->findOrFail($technician->id);
            $this->mustBe($locked->van_warehouse_id === null, 'van', 'van_already');
            $this->mustBe($locked->branch_id !== null, 'van', 'van_needs_branch');
            // ⛔ শাখার প্রধান গুদাম আগে — নইলে ভ্যানটাই "প্রথম গুদাম" হয়ে প্রধান হয়ে যেত ([[WarehouseService::create()]])
            $this->mustBe(Warehouse::query()->where('branch_id', $locked->branch_id)->where('is_active', true)->where('is_default', true)->exists(),
                'van', 'van_no_main');
            $name = $locked->name();
            $van = $this->warehouses->create([
                'branch_id' => $locked->branch_id,
                'code' => 'VAN-'.$locked->id,
                'name_en' => mb_substr('Van — '.$name, 0, 150),
                'name_bn' => mb_substr('ভ্যান — '.$name, 0, 150),
            ]);
            $locked->forceFill(['van_warehouse_id' => $van->id])->save();

            return $van;
        });
    }

    /** ⓘ ভরার মাত্রা — শূন্য দিলে সারিটা উঠে যায় */
    public function level(Technician $technician, int $productId, string $par): void
    {
        $product = Product::query()->find($productId);
        $this->mustBe($product !== null && ! $product->isService(), 'product_id', 'van_product');
        $par = bcadd($par, '0', 4);
        $this->mustBe(bccomp($par, '0', 4) >= 0, 'par_qty', 'van_par');

        if (bccomp($par, '0', 4) === 0) {
            VanLevel::query()->where('technician_id', $technician->id)->where('product_id', $productId)->get()->each->delete();

            return;
        }
        VanLevel::query()->updateOrCreate(['technician_id' => $technician->id, 'product_id' => $productId], ['par_qty' => $par]);
    }

    /**
     * ⭐ আবার ভরার তালিকা — মাত্রা, ভ্যানে আছে, কম (কম শূন্যের বেশি হলেই তালিকায় "ভরতে হবে")।
     *
     * @return list<array{product: Product, par: string, have: string, short: string}>
     */
    public function refillList(Technician $technician): array
    {
        $van = $technician->van;
        $rows = [];
        foreach (VanLevel::query()->with('product')->where('technician_id', $technician->id)->orderBy('id')->get() as $level) {
            if ($level->product === null) {
                continue;
            }
            $have = $van === null ? '0' : bcadd($this->stock->statesFor($level->product, $van)['on_hand'], '0', 4);
            $short = bcsub((string) $level->par_qty, $have, 4);
            $rows[] = ['product' => $level->product, 'par' => bcadd((string) $level->par_qty, '0', 4), 'have' => $have,
                'short' => bccomp($short, '0', 4) > 0 ? $short : '0.0000'];
        }

        return $rows;
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ২০৩ — ভ্যানে যা আছে (খাতায়), গোনার জন্য: মজুদ আছে এমন সব পণ্য আর যার মাত্রা ঠিক করা, ২০০টা পর্যন্ত।
     *
     * @return list<array{product: Product, book: string}>
     */
    public function countSheet(Technician $technician): array
    {
        $van = $technician->van;
        if ($van === null) {
            return [];
        }
        $ids = collect(array_keys($this->stock->statesForAll($van)))
            ->merge(VanLevel::query()->where('technician_id', $technician->id)->pluck('product_id'))->map(fn ($id) => (int) $id)->unique()->take(200);
        $rows = [];
        foreach (Product::query()->whereKey($ids->all())->orderBy('name_en')->get() as $product) {
            if ($product->isService()) {
                continue;
            }
            $rows[] = ['product' => $product, 'book' => bcadd($this->stock->statesFor($product, $van)['on_hand'], '0', 4)];
        }

        return $rows;
    }

    /**
     * ⭐ ফাঁক ২০৩ — ভ্যানের গোনা মজুদের গণনার কাগজে ([[\App\Modules\Inventory\Services\StockCountService::record()]]) — খসড়া;
     *   পার্থক্য খাতায় বসে কেবল মজুদের নিজের অনুমোদনে। ফাঁকা ঘর = গোনা হয়নি, বাদ।
     *
     * @param  array<int|string, mixed>  $counted  পণ্য → গোনা সংখ্যা
     */
    public function count(Technician $technician, array $counted): \App\Modules\Inventory\Models\StockCount
    {
        $van = $technician->van;
        if ($van === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['counted' => __('service::field.van_none')]);
        }
        $allowed = array_map(fn (array $r): int => (int) $r['product']->id, $this->countSheet($technician));
        $lines = [];
        foreach ($counted as $productId => $qty) {
            if ($qty === null || trim((string) $qty) === '' || ! in_array((int) $productId, $allowed, true)) {
                continue;
            }
            $lines[] = ['product_id' => (int) $productId, 'counted_qty' => (string) $qty];
        }
        if ($lines === []) {
            throw \Illuminate\Validation\ValidationException::withMessages(['counted' => __('service::validation.van_count_empty')]);
        }

        return app(\App\Modules\Inventory\Services\StockCountService::class)->record([
            'warehouse_id' => $van->id, 'count_date' => \Illuminate\Support\Carbon::today()->toDateString(),
            'narration' => mb_substr((string) __('service::message.van_count_narration', ['name' => (string) $technician->name()]), 0, 250),
        ], $lines);
    }

    /** ⭐ ঘাটতিগুলো দিয়ে শাখার প্রধান গুদাম → ভ্যান স্থানান্তরের খসড়া (পাঠানো/বুঝে নেওয়া Inventory-তে) */
    public function refill(Technician $technician): StockTransfer
    {
        $van = $technician->van;
        $this->mustBe($van !== null && $van->is_active, 'van', 'van_missing');
        $from = Warehouse::query()->where('is_active', true)->where('branch_id', $technician->branch_id)->where('is_default', true)
            ->whereKeyNot($van->id)->first();
        $this->mustBe($from !== null, 'van', 'van_no_main');

        $lines = array_values(array_map(fn (array $r): array => ['product_id' => $r['product']->id, 'qty' => $r['short']],
            array_filter($this->refillList($technician), fn (array $r): bool => bccomp($r['short'], '0', 4) > 0)));
        $this->mustBe($lines !== [], 'van', 'van_full');

        return $this->transfers->create([
            'from_warehouse_id' => $from->id,
            'to_warehouse_id' => $van->id,
            'trx_date' => now()->toDateString(),
            'narration' => mb_substr(__('service::field.van_refill_narration', ['name' => $technician->name()]), 0, 500),
        ], $lines);
    }

    /** @param  array<string, mixed>  $extra */
    private function mustBe(bool $ok, string $field, string $key, array $extra = []): void
    {
        if (! $ok) {
            throw ValidationException::withMessages([$field => __('service::validation.'.$key, $extra)]);
        }
    }
}
