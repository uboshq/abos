<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Models\RecipeLine;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Services\MarketList;
use App\Modules\Restaurant\Services\RestaurantOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বাজারের তালিকা — ক্রয়ের রেস্টুরেন্ট ভাগ (মালিক, ২২ ডিসেম্বর ২০২৬; [[MarketList]], [[MarketListController]])।
 *
 * ⓘ যা ধরে: গত সাত দিনে সাত প্লেট বিক্রি, প্লেটে দুই একক উপকরণ → দিনে দুই লাগে; মজুদে যা আছে বাদ দিয়ে কিনতে হবে;
 *   আজকের বিল গোনে না (কাল সকালের বাজার আগের পুরো দিনগুলো ধরে); রেসিপি না থাকলে তালিকা খালি; পাতা খোলে, কিছু লেখে না।
 */
final class TheBazarListAddsUpTomorrowsShoppingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('restaurant.enabled', true);
    }

    public function test_no_recipe_means_an_empty_list_and_the_page_says_so(): void
    {
        Recipe::query()->delete();

        $this->assertSame([], app(MarketList::class)->forTomorrow()['rows']);
        $this->get(route('restaurant.market.index'))->assertOk()->assertSee('data-market-empty', false);
    }

    public function test_seven_plates_in_seven_days_at_two_units_a_plate_need_two_a_day(): void
    {
        Recipe::query()->delete();
        [$dish, $ingredient] = Product::query()->orderBy('id')->limit(2)->get()->all();
        $dish->forceFill(['sale_price' => '300'])->save();
        $recipe = Recipe::query()->create(['company_id' => $this->company->id, 'product_id' => $dish->id, 'kind' => Recipe::TO_ORDER, 'yield_qty' => '1', 'is_active' => true]);
        RecipeLine::query()->create(['company_id' => $this->company->id, 'recipe_id' => $recipe->id, 'product_id' => $ingredient->id, 'qty' => '2', 'sort' => 0]);

        $before = app(MarketList::class)->forTomorrow(7, 1);
        $this->assertSame([], array_values(array_filter($before['rows'], fn (array $r): bool => $r['product']->id === $ingredient->id)), 'বিক্রি নেই তো কেনাও নেই।');

        $orders = app(RestaurantOrders::class);
        $order = $orders->open(['kind' => RestOrder::TAKEAWAY, 'guest_name' => 'Rumi'], $this->owner);
        $orders->addLine($order, $dish, '7', 1, null, $this->owner);
        $invoice = $orders->bill($order->fresh(), $this->owner);

        // ⓘ আজকের বিল গোনে না
        $invoice->forceFill(['status' => DocumentStatus::CONFIRMED, 'trx_date' => today()->toDateString()])->saveQuietly();
        $this->assertSame([], array_values(array_filter(app(MarketList::class)->forTomorrow(7, 1)['rows'], fn (array $r): bool => $r['product']->id === $ingredient->id)), '⛔ আজকের বিল ঢুকে গেল।');

        $invoice->forceFill(['trx_date' => today()->subDay()->toDateString()])->saveQuietly();
        $list = app(MarketList::class)->forTomorrow(7, 1);
        $row = collect($list['rows'])->first(fn (array $r): bool => $r['product']->id === $ingredient->id);
        $this->assertNotNull($row, '⛔ উপকরণটা তালিকায় এল না।');
        $this->assertSame(0, bccomp($row['per_day'], '2', 3), '৭ প্লেট ÷ ৭ দিন × ২ = দিনে ২');

        // ⓘ মজুদ শাখার গুদামগুলোর — বাজার শাখা ধরে ([[MarketList]])
        $warehouses = \App\Modules\Inventory\Models\Warehouse::query()->where('branch_id', CompanyContext::branchId())->get();
        $have = $warehouses->isEmpty() ? app(StockService::class)->availableQty($ingredient)
            : $warehouses->reduce(fn (string $sum, $w) => bcadd($sum, app(StockService::class)->availableQty($ingredient, $w), 6), '0');
        $expected = bccomp('2', $have, 3) > 0 ? bcsub('2', $have, 3) : '0';
        $this->assertSame(0, bccomp($row['to_buy'], $expected, 3), '⛔ মজুদ বাদ দিয়ে কেনার হিসাব ভুল।');

        $three = collect(app(MarketList::class)->forTomorrow(7, 3)['rows'])->first(fn (array $r): bool => $r['product']->id === $ingredient->id);
        $expected3 = bccomp('6', $have, 3) > 0 ? bcsub('6', $have, 3) : '0';
        $this->assertSame(0, bccomp($three['to_buy'], $expected3, 3), 'তিন দিনের বাজার = তিন গুণ লাগা, মজুদ বাদ।');

        $count = \App\Modules\Purchase\Models\PurchaseBill::query()->count();
        $this->get(route('restaurant.market.index'))->assertOk()
            ->assertSee('data-rest-market', false)
            ->assertSee($ingredient->name())
            ->assertSee('data-market-total', false);
        $this->assertSame($count, \App\Modules\Purchase\Models\PurchaseBill::query()->count(), 'পাতা দেখে কিছু লেখা হয় না।');
    }
}
