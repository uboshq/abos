<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Core\Engines\Approval\DocumentApproval;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\FinancialYear;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\BatchService;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Restaurant\Models\Production;
use App\Modules\Restaurant\Models\ProductionLine;
use App\Modules\Restaurant\Models\Recipe;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * হাঁড়ির রান্না — উপকরণ বেরোয়, তৈরি খাবার ঢোকে।
 *
 * ── দুইটা কাজ, আর দুইটাই বিদ্যমান পথে ────────────────────────────────
 * বেরোনোটা `RecipeService::consume()` দিয়ে — সে-ই জানে অপচয় ধরে কতটা
 * লাগে, আর সে নিজেও `StockService`-এর উপরেই বসে।
 *
 * ঢোকানোটা `StockService::move()` + `CostLayerService::receive()` দিয়ে —
 * ঠিক যেভাবে কেনা মাল ঢোকে।
 *
 * এখানে নতুন কোনো স্টকের অঙ্ক নেই, আর সেটাই মূল কথা: রান্না করা খাবার
 * গুদামে ঢোকার পর সে আর দশটা পণ্যের মতোই — একই FIFO, একই ব্যাচ, একই
 * মুভমেন্ট। বিক্রির সময় তার জন্য আলাদা কোনো নিয়ম লাগে না।
 *
 * ── তৈরি খাবারের দর কোথা থেকে ───────────────────────────────────────
 * উপকরণে যত টাকা গেল, ÷ যত প্লেট হলো। নতুন করে কিছু হিসাব করা হয় না —
 * উপকরণগুলো বেরোনোর সময় FIFO স্তর যা বলেছে, সেটাই।
 *
 * রেসিপিতে দর বসালে ৭ আগস্ট ২০২৬-এর ভুলটাই ফিরত: মাল ঢুকত এক দামে,
 * বেরোত আরেক দামে।
 */
final class ProductionService
{
    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly RecipeService $recipes,
        private readonly StockService $stock,
        private readonly CostLayerService $costs,
        private readonly DocumentApproval $approvals,
    ) {}

    /**
     * খসড়া রান্নার কাগজ — এখনো কিছুই নড়ে না।
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Production
    {
        return DB::transaction(function () use ($data) {
            $recipe = Recipe::query()->with('lines.product')->findOrFail($data['recipe_id']);

            $this->assertCookable($recipe);

            $date = Carbon::parse($data['trx_date'] ?? now());

            return Production::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => $data['branch_id'] ?? CompanyContext::branchId(),
                'financial_year_id' => $this->yearFor($date)?->id,
                'document_no' => $this->numbers->next(Production::NUMBER_SERIES),
                'recipe_id' => $recipe->id,
                'product_id' => $recipe->product_id,
                'warehouse_id' => $data['warehouse_id'] ?? $this->defaultWarehouse()?->id,
                'trx_date' => $date->toDateString(),
                'expiry_date' => $data['expiry_date'] ?? null,
                'qty' => $data['qty'],
                'status' => DocumentStatus::DRAFT,
                'narration' => $data['narration'] ?? null,
                'created_by' => auth()->id(),
            ]);
        });
    }

    /**
     * নিশ্চিত — এখানেই উপকরণ কমে আর খাবার ঢোকে।
     *
     * ── কেন গোটাটা একটা লেনদেনে ──────────────────────────────────────
     * উপকরণ বেরিয়ে গেছে অথচ তৈরি খাবার ঢোকেনি — এই অবস্থাটা কোনো
     * বাস্তব ঘটনার সাথে মেলে না। গুদামে তখন চাল নেই, বিরিয়ানিও নেই,
     * আর কেউ বলতে পারবে না মালটা কোথায় গেল।
     */
    public function confirm(Production $production): Production
    {
        if ($production->status !== DocumentStatus::DRAFT) {
            throw ValidationException::withMessages([
                'status' => __('inventory::validation.production_not_draft'),
            ]);
        }

        /*
         * ⭐ অনুমোদন — মালিকের সিদ্ধান্ত, ১৮ সেপ্টেম্বর ২০২৬।
         *
         * মালিকের কথা: *"এখন সব জায়গায় এপ্রুভাল দিয়ে টেস্ট কর, পরে যে
         * যে জায়গায় লাগবে না তাও উঠিয়ে দিব"*।
         *
         * ⚠️ সারিটা কারো আজকের কাজ থামায় না: ছক না বসানো পর্যন্ত
         * `assertClear()` চুপচাপ ফিরে যায়, আর কাজ আগের মতোই চলে।
         */
        $this->approvals->assertClear(
            document: $production,
            module: 'restaurant',
            action: 'production',
            field: 'status',
            reason: $production->narration,
        );

        return DB::transaction(function () use ($production) {
            /*
             * ⛔ সারি আটকে "খসড়া" কি না আবার দেখা — চূড়ান্ত অডিট ⛔১৩, ৩০ সেপ্টেম্বর ২০২৬ — [[StockTransferService]]-এর সেই একই সারাই।
             * দুইবার চাপ দিলে দুইটা অনুরোধই খসড়া দেখত: উপকরণ দুইবার কাটা যেত, রান্না দুইবার গুদামে ঢুকত।
             */
            if ((string) Production::acrossBranches()->whereKey($production->id)->lockForUpdate()->value('status') !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => __('inventory::validation.production_not_draft'),
                ]);
            }

            $recipe = $production->recipe()->with('lines.product')->firstOrFail();

            $this->assertCookable($recipe);

            $warehouse = $production->warehouse ?? $this->defaultWarehouse();

            if ($warehouse === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => __('inventory::validation.production_needs_warehouse'),
                ]);
            }

            $this->assertEveryIngredientCounts($recipe, $production);
            $this->assertEnoughIngredients($recipe, $production, $warehouse);

            /*
             * উপকরণ বেরোয় — পরিমাণ `RecipeService` ঠিক করে (অপচয় ধরে),
             * আর দর FIFO স্তর থেকে টানা হয়।
             *
             * দুইটা আলাদা ডাক, কারণ পরিমাণ নাড়ানো আর দর টানা এই
             * প্রকল্পে দুইটা আলাদা খাতা — বিক্রির পথেও তাই।
             */
            $taken = $this->recipes->consume(
                recipe: $recipe,
                servings: (string) $production->qty,
                warehouse: $warehouse,
                sourceType: Production::STOCK_SOURCE,
                sourceId: $production->id,
                date: $production->trx_date,
                documentNo: $production->document_no,
            );

            $total = '0';
            $sort = 0;

            foreach ($taken as $need) {
                /*
                 * ⭐ খরচ লট ধরে — যে লট থেকে উপকরণ বেরোল, সেই লটের স্তর থেকে (Inventory অডিট ম৭, ৫ অক্টোবর ২০২৬)।
                 * ⛔ আগে পুরোটা একবারে, লট না দেখে, পুরনো স্তর আগে: লট A-র চাল গেল, খালি হল লট B-র স্তর।
                 */
                $drawn = ['cost' => '0'];

                foreach ($need['lots'] ?? [[null, $need['qty']]] as [$batchId, $qty]) {
                    $part = $this->costs->issue(
                        product: $need['product'],
                        qty: $qty,
                        sourceType: Production::STOCK_SOURCE,
                        sourceId: $production->id,
                        documentNo: $production->document_no,
                        date: $production->trx_date,
                        batch: $batchId === null ? null : \App\Modules\Inventory\Models\Batch::query()->find($batchId),
                    );

                    $drawn['cost'] = bcadd($drawn['cost'], $part['cost'], 4);
                }

                ProductionLine::query()->create([
                    'production_id' => $production->id,
                    'product_id' => $need['product']->id,
                    'qty' => $need['qty'],
                    'cost' => $drawn['cost'],
                    'sort' => $sort++,
                ]);

                $total = bcadd($total, $drawn['cost'], 4);
            }

            $production->forceFill([
                'cost_total' => $total,
                'status' => DocumentStatus::CONFIRMED,
            ])->save();

            /*
             * তৈরি খাবার গুদামে ঢোকে — ঠিক কেনা মালের মতো।
             *
             * পরিমাণ `move()`-এ, দর `receive()`-এ। এর পর ওই খাবার আর
             * দশটা পণ্যের মতোই: বিক্রিতে তার নিজের FIFO স্তরই টানা
             * হবে, আর রেসিপির কোনো ভূমিকা থাকবে না।
             */
            /*
             * ⛔ লট ছাড়া খাবার গুদামে ওঠে না — মালিকের নিয়ম, ২৩ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ লট নম্বরটা **কাগজটাই**, হাতে লেখা কিছু নয়। ⚠️ রাঁধুনিকে
             * লিখতে দিলে প্রতিদিন কিছু একটা বানানো হত, আর দুইদিনের
             * রান্না একই নম্বরে পড়ত — আর বিষক্রিয়ার দিন ওই দুইদিন
             * আলাদা করাই হত প্রথম কাজ।
             *
             * ⓘ নম্বরটা কাগজ ধরে হওয়ায় সুতোটা দুই দিকেই টানা যায়:
             * লট থেকে কোন রান্না, রান্না থেকে কোন রেসিপি, আর রেসিপি
             * থেকে কোন উপকরণের লট।
             */
            $lot = $production->product->track_batch
                ? app(BatchService::class)->receive(
                    product: $production->product,
                    batchNo: (string) $production->document_no,
                    expiry: $production->expiry_date?->toDateString(),
                )
                : null;

            $this->stock->move(
                product: $production->product,
                warehouse: $warehouse,
                sourceType: Production::STOCK_SOURCE,
                sourceId: $production->id,
                floor: (string) $production->qty,
                date: $production->trx_date,
                documentNo: $production->document_no,
                batch: $lot,
            );

            /*
             * ⭐ ভাঙা পয়সা হারায় না — পুরো-ERP অডিট, মজুদ ছ৮ (মালিকের "সব খোলা ভুল", ১০ অক্টোবর ২০২৬;
             * [[NoPaisaIsLostWhenFoodIsCookedTest]])।
             * ⛔ আগে একটাই স্তর, দর = মোট ÷ প্লেট, চার ঘরে কাটা: ১০০ টাকার উপকরণে ১২ প্লেট → ৮.৩৩৩৩ × ১২ = ৯৯.৯৯৯৬; উপকরণের
             * স্তর থেকে ১০০ বেরোল, খাবারের স্তরে ঢুকল ৯৯.৯৯৯৬ — মজুদের মূল্য প্রতিটা রান্নায় একটু করে খাতা থেকে সরে যেত।
             * ⓘ এখন বাকিটা শেষ প্লেটের দরে: ১১ প্লেট ৮.৩৩৩৩-এ, ১টা ৮.৩৩৩৭-এ — মোট ঠিক ১০০। প্লেট পূর্ণ সংখ্যা না হলে (কেজি)
             * আগের মতো একটা স্তর; চার ঘরের দরে ভগ্নাংশ পরিমাণের গুণফল এমনিতেই চার ঘরে মেলে না।
             */
            $qty = (string) $production->qty;
            $unit = $production->unitCost();
            $left = bcsub((string) $production->cost_total, bcmul($unit, $qty, 4), 4);
            $whole = bccomp($qty, bcadd($qty, '0', 0), 4) === 0;
            $parts = bccomp($left, '0', 4) > 0 && $whole && bccomp($qty, '1', 4) > 0
                ? [[bcsub($qty, '1', 4), $unit], ['1', bcadd($unit, $left, 4)]]
                : [[$qty, $unit]];

            foreach ($parts as [$partQty, $partCost]) {
                $this->costs->receive(
                    product: $production->product,
                    qty: $partQty,
                    unitCost: $partCost,
                    sourceType: Production::STOCK_SOURCE,
                    sourceId: $production->id,
                    documentNo: $production->document_no,
                    date: $production->trx_date,
                    // ⭐ তৈরি খাবারের স্তরও তার লটে — অডিট ম৭; ⛔ আগে লটহীন, আর লট ধরে বিক্রিতে "লটের স্তর নেই"
                    batch: $lot,
                );
            }

            return $production->fresh(['lines.product', 'product', 'recipe']);
        });
    }

    /**
     * রেসিপিটা সত্যিই রান্না করা যায় কি না।
     *
     * উপকরণহীন রেসিপি দিয়ে রান্না করলে কাগজে বিরিয়ানি ঢুকত আর গুদাম
     * থেকে কিছুই বেরোত না — অর্থাৎ শূন্য থেকে মাল তৈরি হত।
     */
    private function assertCookable(Recipe $recipe): void
    {
        if ($recipe->lines->isEmpty()) {
            throw ValidationException::withMessages([
                'recipe_id' => __('inventory::validation.production_recipe_empty', [
                    'product' => $recipe->product?->name() ?? '',
                ]),
            ]);
        }

        if (bccomp((string) $recipe->yield_qty, '0', 4) <= 0) {
            throw ValidationException::withMessages([
                'recipe_id' => __('inventory::validation.production_recipe_no_yield'),
            ]);
        }
    }

    /**
     * গুদামে সব উপকরণ আছে কি না — কমানোর আগেই।
     *
     * ── কেন বার্তাটা খাবারের ভাষায় ──────────────────────────────────
     * `StockService` নিজেও বাধা দিত, কিন্তু বলত "চাল কম"। রাঁধুনি চাল
     * বেচছেন না, বিরিয়ানি রাঁধছেন — তাঁর কাজের প্রশ্ন "আজ কয় প্লেট
     * করা যাবে", আর উত্তরটা সেই ভাষাতেই আসা উচিত।
     */
    /**
     * Every ingredient the recipe really uses must come out as at least 0.0001 for this cooking.
     *
     * Stock moves at 4 decimals. A tiny cooking (0.0001 servings of a 0.0001 line) needs 0.00000001: at 6 decimals
     * needsFor() drops it, so the food would enter the store with that ingredient never taken; between 4 and 6
     * decimals the cost layer refuses with a RuntimeException, a 500 on the confirm button. Either way it is the
     * cook's quantity that is wrong, so the cooking is refused with its reason and nothing moves.
     * A line written as 0 on purpose ("fix later") is still skipped, as needsFor() does.
     */
    private function assertEveryIngredientCounts(Recipe $recipe, Production $production): void
    {
        foreach ($recipe->lines as $line) {
            if (bccomp($line->grossQty(), '0', 6) <= 0) {
                continue;
            }

            if (bccomp(bcmul($recipe->perUnit($line), (string) $production->qty, 6), '0', 4) <= 0) {
                throw ValidationException::withMessages([
                    'qty' => __('inventory::validation.production_too_small', [
                        'product' => $production->product?->name() ?? '',
                        'ingredient' => $line->product?->name() ?? '',
                    ]),
                ]);
            }
        }
    }

    private function assertEnoughIngredients(
        Recipe $recipe,
        Production $production,
        Warehouse $warehouse,
    ): void {
        foreach ($this->recipes->needsFor($recipe, (string) $production->qty) as $need) {
            $available = $this->stock->availableQty($need['product'], $warehouse);

            if (bccomp($available, $need['qty'], 4) < 0) {
                throw ValidationException::withMessages([
                    'qty' => __('inventory::validation.production_not_enough', [
                        'product' => $production->product?->name() ?? '',
                        'ingredient' => $need['product']->name(),
                        'available' => rtrim(rtrim($available, '0'), '.'),
                    ]),
                ]);
            }
        }
    }

    private function defaultWarehouse(): ?Warehouse
    {
        return Warehouse::query()->where('is_default', true)->active()->first();
    }

    private function yearFor(Carbon $date): ?FinancialYear
    {
        return FinancialYear::query()
            ->where('starts_on', '<=', $date->toDateString())
            ->where('ends_on', '>=', $date->toDateString())
            ->first();
    }
}
