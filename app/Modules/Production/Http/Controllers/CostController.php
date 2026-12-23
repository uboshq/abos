<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PlainNumber;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Services\CostRollup;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ আগাম খরচের দুই পাতা ([[CostRollup]]; প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬):
 *   - এক BOM-এর খরচ — প্রতিটা কাঁচামাল (বানানো হলে তার নিচের স্তরসহ), ধাপের শ্রম-মেশিন, এক এককের মোট।
 *   - দাম বদলালে — কয়েকটা কাঁচামালের নতুন দর দিলে কোন পণ্যের খরচ কত বদলায়, পরিকল্পিত আদেশে মোট কত।
 * ⓘ দুটোই টাকার পাতা — `production.view` আর `inventory.cost.view` দুটোই লাগে (রুটে)। কিছু লেখে না, তাই GET।
 */
class CostController extends Controller
{
    /** ⓘ এক পাতায় সর্বোচ্চ এতগুলো নতুন দর — বেশি হলে পাতা ভারী, আর প্রশ্নটা আসলে দামের তালিকা বদলানো */
    public const MAX_PRICES = 8;

    public function __construct(private readonly MenuBuilder $menu, private readonly CostRollup $rollup) {}

    public function bom(Request $request, Bom $bom): View
    {
        $on = $this->day($request->query('on'));

        return view('production::cost.bom', [
            'menu' => $this->menu->forUser($request->user()),
            'bom' => $bom,
            'on' => $on,
            'roll' => $roll = $this->rollup->roll($bom, [], $on->toDateString()),
            // ⓘ একক প্রতি খরচ — পাতা `inventory.cost.view`-এর দরজার ভেতরে (রুট); নামটা বিক্রয়-সারির `unit_cost`-এর থেকে আলাদা
            'perUnit' => (string) $roll['unit_cost'],
            // ⓘ মালের মোট আলাদা নামে — পাতায় চাবিটা থিমের নামের বানানে মেলে ([[EveryScreenObeysTheThemeTest]])
            'materialCost' => (string) $roll['material'],
        ]);
    }

    public function whatIf(Request $request): View
    {
        $data = $request->validate([
            'product' => ['nullable', 'array', 'max:'.self::MAX_PRICES],
            'product.*' => ['nullable', 'integer'],
            'price' => ['nullable', 'array', 'max:'.self::MAX_PRICES],
            'price.*' => ['nullable', 'numeric', PlainNumber::RULE, 'min:0', 'max:999999999'],
        ]);

        // ⓘ কেবল যে মাল কোনো BOM-এ কাঁচামাল — বাকি পণ্যের দর বদলালে কিছুই বদলায় না
        $inputs = Product::query()->whereIn('id', BomLine::query()->where('kind', BomLine::INPUT)->select('product_id'))
            ->orderBy('code')->get();
        $prices = [];
        foreach (($data['product'] ?? []) as $i => $productId) {
            $price = $data['price'][$i] ?? null;
            if ($productId !== null && $price !== null && $price !== '' && $inputs->contains('id', (int) $productId)) {
                $prices[(int) $productId] = (string) $price;
            }
        }

        $now = [];
        foreach ($inputs->whereIn('id', array_keys($prices)) as $p) {
            $now[(int) $p->id] = $this->rollup->priceOf($p);
        }

        return view('production::cost.what-if', [
            'menu' => $this->menu->forUser($request->user()),
            'inputs' => $inputs,
            'prices' => $prices,
            'current' => $now,
            'rows' => $this->rollup->whatIf($prices),
            'slots' => max(3, min(self::MAX_PRICES, count($prices) + 1)),
        ]);
    }

    private function day(mixed $on): CarbonImmutable
    {
        try {
            return is_string($on) && $on !== '' ? CarbonImmutable::parse($on)->startOfDay() : CarbonImmutable::today();
        } catch (\Throwable) {
            return CarbonImmutable::today();
        }
    }
}
