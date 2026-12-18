<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\BranchSettings;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Services\CounterFeatures;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ স্টকে নেই (অ্যাপোলোর OOS, মালিক ১৮ ডিসেম্বর ২০২৬) — খোঁজায় না মিললে মজুদ-শূন্য পণ্য আর অন্য শাখার মজুদ
 *   ([[PosController::outOfStock()]]), আর কাউন্টারের সুবিধার সুইচ ([[CounterFeatures]])।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - মজুদ-আছে পণ্যকেও ফেরত দিলে — "মজুদ আছে, আসে না" লাল।
 * - এই গুদামের মজুদকে "অন্য শাখায়" গুনলে, বা অন্য গুদাম না গুনলে — অন্য শাখার পরীক্ষা লাল।
 * - `oos` সুইচ না দেখলে — সুইচ বন্ধের পরীক্ষা লাল।
 * - ফার্মেসি-ধরন ছাড়াই ওষুধের সুইচ চালু দেখালে — ফার্মেসির পরীক্ষা লাল।
 */
final class TheCounterTellsWhatIsOutOfStockTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Warehouse $here;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('sales.screen_pos', true);
        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();
    }

    /** একটা মজুদ-আছে পণ্য — তার সব মজুদ অন্য গুদামে সরিয়ে দিয়ে এখানে শূন্য করা হয় */
    private function emptiedHere(): array
    {
        $id = (int) collect($this->get(route('sales.pos.index'))->assertOk()->viewData('products'))->first()->id;
        $product = Product::query()->findOrFail($id);

        $other = Warehouse::acrossWarehouses()->whereKeyNot($this->here->id)->first();
        if ($other === null) {
            $other = $this->here->replicate(['is_default']);
            $other->forceFill(['code' => 'OOS-T', 'name_en' => 'Other store', 'is_default' => false])->save();
        }

        DB::table('inv_stock_movements')->where('product_id', $product->id)->where('warehouse_id', $this->here->id)
            ->update(['warehouse_id' => $other->id]);

        return [$product, $other];
    }

    public function test_an_emptied_product_is_found_with_the_stock_of_other_branches(): void
    {
        [$product] = $this->emptiedHere();

        $rows = $this->getJson(route('sales.pos.out_of_stock', ['q' => $product->code]))->assertOk()->json();

        $row = collect($rows)->firstWhere('id', $product->id);
        $this->assertNotNull($row, 'ⓘ এখানে শূন্য পণ্যটা খোঁজায় আসে');
        $this->assertNotEmpty($row['elsewhere'], 'ⓘ অন্য গুদামের মজুদ দেখায়');
        $this->assertGreaterThan(0, (float) $row['elsewhere'][0]['qty']);
    }

    public function test_a_product_in_stock_here_is_not_listed(): void
    {
        $id = (int) collect($this->get(route('sales.pos.index'))->viewData('products'))->first()->id;
        $code = (string) Product::query()->findOrFail($id)->code;

        $rows = $this->getJson(route('sales.pos.out_of_stock', ['q' => $code]))->assertOk()->json();

        $this->assertNull(collect($rows)->firstWhere('id', $id));
    }

    public function test_the_switch_off_answers_nothing(): void
    {
        [$product] = $this->emptiedHere();
        $branch = (int) $this->company->defaultBranch()?->id;
        app(BranchSettings::class)->set(CounterFeatures::key('oos'), $branch, false);

        $this->getJson(route('sales.pos.out_of_stock', ['q' => $product->code]))->assertOk()->assertExactJson([]);
    }

    public function test_medicine_buttons_stay_hidden_without_the_pharmacy_kind(): void
    {
        $features = $this->get(route('sales.pos.index'))->assertOk()->viewData('features');

        foreach (CounterFeatures::ALL as $feature) {
            $this->assertTrue($features[$feature], "ⓘ {$feature} ডিফল্টে চালু");
        }
        foreach (CounterFeatures::PHARMACY as $feature) {
            $this->assertFalse($features[$feature], "⛔ ফার্মেসি-ধরন ছাড়া {$feature} বন্ধ");
        }
    }

    /**
     * ⭐ নমুনা-v2 s7 "মজুদ: সব শাখা" — ছাঁকনি থেকে (`all=1`) এলে শূন্য-এখানে পণ্য আসে কেবল নাগালের কোনো শাখায় থাকলে।
     */
    public function test_every_branch_mode_lists_only_what_some_reachable_branch_holds(): void
    {
        [$product] = $this->emptiedHere();

        $rows = $this->getJson(route('sales.pos.out_of_stock', ['q' => $product->code, 'all' => 1]))->assertOk()->json();
        $row = collect($rows)->firstWhere('id', $product->id);
        $this->assertNotNull($row, '⛔ "সব শাখা"-য় অন্য গুদামে থাকা পণ্য এল না');
        $this->assertNotEmpty($row['elsewhere']);

        // ⓘ সব মজুদ মুছে দিলে — কোথাও নেই, তাই "সব শাখা"-র উত্তরে আসে না (সাধারণ OOS-এ আগের মতো আসে)
        DB::table('inv_stock_movements')->where('product_id', $product->id)->delete();
        $this->assertNull(collect($this->getJson(route('sales.pos.out_of_stock', ['q' => $product->code, 'all' => 1]))->json())->firstWhere('id', $product->id),
            '⛔ কোথাও মজুদ নেই, তবু "সব শাখা"-য় এল');
        $this->assertNotNull(collect($this->getJson(route('sales.pos.out_of_stock', ['q' => $product->code]))->json())->firstWhere('id', $product->id),
            '⛔ সাধারণ OOS বদলে গেছে');
    }

    /**
     * ⭐ নমুনা-v2 s7 "অন্য" — কিস্তি: চালু EMI প্ল্যান আর দাম প্ল্যানের ন্যূনতমের ওপরে; অফার: আজকের খোলা অফার না থাকলে কেউ "অফারে" নয়।
     */
    public function test_the_catalogue_says_which_products_have_emi_and_which_are_on_offer(): void
    {
        $products = collect($this->get(route('sales.pos.index'))->assertOk()->viewData('products'));
        $this->assertNotEmpty($products);
        $this->assertFalse($products->contains(fn ($p) => $p->emi), '⛔ কোনো EMI প্ল্যান নেই, তবু "কিস্তিতে পাওয়া যায়"');
        $this->assertFalse($products->contains(fn ($p) => $p->offer), '⛔ কোনো অফার নেই, তবু "অফারে আছে"');

        $method = \App\Modules\MasterData\Models\PaymentMethod::query()->where('is_active', true)->firstOrFail();
        $cheapest = $products->min(fn ($p) => (float) $p->rate);
        \App\Modules\MasterData\Models\EmiPlan::query()->create([
            'company_id' => $this->company->id, 'payment_method_id' => $method->id, 'months' => 6,
            'merchant_rate' => '3', 'min_amount' => (string) ($cheapest + 1), 'is_active' => true,
        ]);

        $products = collect($this->get(route('sales.pos.index'))->assertOk()->viewData('products'));
        foreach ($products as $p) {
            $this->assertSame(bccomp((string) $p->rate, (string) ($cheapest + 1), 4) >= 0, $p->emi, "⛔ {$p->code}: কিস্তির দাগ প্ল্যানের ন্যূনতম মানে না");
        }
    }
}
