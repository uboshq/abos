<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\BomStep;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\CostRollup;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ আগাম খরচ আর দাম বদলালে কী হয় — প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬ ([[CostRollup]])।
 *
 * গঠন: আধা-তৈরি S = ২ × R (ক্রয়মূল্য ১০) + ৩০ মিনিট ৬০/ঘণ্টায় = ২০ + ৩০ = ৫০।
 *       তৈরি T = ৩ × S + ১ × R2 (৫) = ১৫৫; সহ-পণ্য ২০% → মূল পণ্যের একক খরচ ১২৪।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - নিচের স্তরের BOM না ধরে আধা-তৈরি মালকে ক্রয়মূল্যে ধরলে, বা ধাপের শ্রম-মেশিন বাদ দিলে — স্তরের দাবি লাল।
 * - সহ-পণ্যের ভাগ না কাটলে — ১২৪ না হয়ে ১৫৫।
 * - দাম বদলের ছাপ নিচ থেকে উপরে না উঠলে, বা ছাড়া আদেশকে পরিকল্পিতের মতো গুনলে — what-if দাবি লাল।
 * - ঘুরপাকে (ক → খ → ক) অসীম ডাক — ঘুরপাকের দাবি লাল বা ঝুলে যায়।
 */
final class TheCostRollupAddsEveryLevelAndShowsAPriceChangeTest extends TestCase
{
    use RefreshDatabase;

    private int $warehouse;

    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');
        $this->unit = (int) Unit::query()->where('code', 'PCS')->value('id');
    }

    private function product(string $code, string $price = '0'): Product
    {
        return Product::query()->create(['code' => $code, 'name_en' => $code, 'unit_id' => $this->unit, 'is_active' => true, 'track_batch' => false, 'purchase_price' => $price]);
    }

    private function bom(Product $out, string $code): Bom
    {
        return Bom::query()->create(['product_id' => $out->id, 'code' => $code, 'version' => 1, 'yield_qty' => '1', 'is_active' => true]);
    }

    private function line(Bom $bom, Product $p, string $qty, string $kind = BomLine::INPUT, string $share = '0'): void
    {
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $p->id, 'kind' => $kind, 'qty' => $qty, 'scrap_percent' => '0', 'cost_share' => $share]);
    }

    /** @return array{0: Bom, 1: Bom, 2: Product} [T, S, R] */
    private function twoLevels(): array
    {
        [$r, $r2, $s, $t, $bp] = [$this->product('CR-R', '10'), $this->product('CR-R2', '5'), $this->product('CR-S'), $this->product('CR-T'), $this->product('CR-BP')];
        $center = WorkCenter::query()->create(['company_id' => CompanyContext::id(), 'code' => 'CR-WC', 'name_en' => 'CR-WC', 'kind' => 'machine', 'labour_rate' => '40', 'machine_rate' => '20', 'is_active' => true,
            'shifts' => 1, 'shift_hours' => '8', 'units' => 1, 'efficiency' => '100', 'off_days' => '5']);

        $sb = $this->bom($s, 'CR-S');
        $this->line($sb, $r, '2');
        BomStep::query()->create(['bom_id' => $sb->id, 'work_center_id' => $center->id, 'name' => 'Press', 'minutes' => '30', 'setup_minutes' => '0', 'sort' => 1]);

        $tb = $this->bom($t, 'CR-T');
        $this->line($tb, $s, '3');
        $this->line($tb, $r2, '1');
        $this->line($tb, $bp, '1', BomLine::BY_PRODUCT, '20');

        return [$tb, $sb, $r];
    }

    public function test_the_rollup_adds_the_sub_assembly_its_steps_and_the_co_product_share(): void
    {
        [$tb, $sb] = $this->twoLevels();
        $rollup = app(CostRollup::class);

        $s = $rollup->roll($sb);
        $this->assertSame(0, bccomp('20', (string) $s['material'], 4));
        $this->assertSame(0, bccomp('30', (string) $s['conversion'], 4), '⛔ ধাপের শ্রম-মেশিন খরচে নেই');
        $this->assertSame(0, bccomp('50', (string) $s['unit_cost'], 4));

        $t = $rollup->roll($tb);
        $this->assertSame(0, bccomp('155', (string) $t['total'], 4), '⛔ আধা-তৈরি মাল তার নিজের BOM-এ গোনা হয়নি');
        $this->assertSame(0, bccomp('124', (string) $t['unit_cost'], 4), '⛔ সহ-পণ্যের ২০% কাটা হয়নি');
        $sources = collect($rollup->flatten($t))->mapWithKeys(fn (array $l) => [$l['product']->code => [$l['level'], $l['source']]])->all();
        $this->assertSame(['CR-S' => [0, 'made'], 'CR-R' => [1, 'purchase'], 'CR-R2' => [0, 'purchase']], $sources);

        $this->get(route('production.bom.cost', $tb))->assertOk()
            ->assertSee('data-cost-unit="124.00"', false)
            ->assertSee('data-cost-row="CR-R" data-cost-level="1"', false);
        $this->get(route('production.bom.show', $tb))->assertOk()->assertSee('data-cost-link', false);
    }

    public function test_a_price_change_climbs_every_level_and_counts_planned_orders_only(): void
    {
        [$tb, , $r] = $this->twoLevels();
        $orders = app(ProductionOrders::class);
        $orders->plan(['bom_id' => $tb->id, 'warehouse_id' => $this->warehouse, 'planned_qty' => '5']);
        $orders->release($orders->plan(['bom_id' => $tb->id, 'warehouse_id' => $this->warehouse, 'planned_qty' => '7']));

        $rows = collect(app(CostRollup::class)->whatIf([(int) $r->id => '12']))->keyBy(fn (array $row) => $row['bom']->code);
        $this->assertSame(['CR-S', 'CR-T'], $rows->keys()->sort()->values()->all());
        $this->assertSame(0, bccomp('4', (string) $rows['CR-S']['diff'], 4));
        // S: ২৪ + ৩০ = ৫৪; T: (৩ × ৫৪ + ৫) × ৮০% = ১৩৩.৬
        $this->assertSame(0, bccomp('9.6', (string) $rows['CR-T']['diff'], 4), '⛔ দামের ছাপ নিচের স্তর থেকে উপরে উঠল না');
        $this->assertSame(1, $rows['CR-T']['planned_orders']);
        $this->assertSame(0, bccomp('48', (string) $rows['CR-T']['planned_impact'], 2), '⛔ ছাড়া আদেশও পরিকল্পিতের মতো গোনা হলো');
        $this->assertSame(1, $rows['CR-T']['frozen_orders']);

        $this->get(route('production.cost.whatif', ['product' => [$r->id], 'price' => ['12']]))->assertOk()
            ->assertSee('data-whatif-row="CR-T" data-whatif-diff="9.60"', false)
            ->assertSee('data-whatif-total="48.00"', false); // S-এর কোনো আদেশ নেই; T-এর পরিকল্পিত ৫ × ৯.৬ = ৪৮
    }

    public function test_a_loop_is_priced_once_and_the_money_pages_ask_for_the_cost_key(): void
    {
        [$a, $b] = [$this->product('CR-LA', '3'), $this->product('CR-LB', '4')];
        $ab = $this->bom($a, 'CR-LA');
        $this->line($ab, $b, '1');
        $bb = $this->bom($b, 'CR-LB');
        $this->line($bb, $a, '1');

        $roll = app(CostRollup::class)->roll($ab);
        // A → B (বানানো) → A (ঘুরপাক: ক্রয়মূল্য ৩)
        $this->assertSame(0, bccomp('3', (string) $roll['unit_cost'], 4));
        $this->assertTrue(collect(app(CostRollup::class)->flatten($roll))->contains(fn (array $l) => $l['loop']), '⛔ ঘুরপাকের চিহ্ন নেই');

        foreach (['production.bom.cost', 'production.cost.whatif'] as $name) {
            $this->assertContains('can:inventory.cost.view', Route::getRoutes()->getByName($name)->gatherMiddleware(), "⛔ {$name} খরচের চাবি চায় না");
        }
    }
}
