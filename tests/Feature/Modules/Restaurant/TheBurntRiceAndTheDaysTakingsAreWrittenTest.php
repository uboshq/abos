<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Models\RecipeLine;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\Wastage;
use App\Modules\Restaurant\Services\RestaurantOrders;
use App\Modules\Restaurant\Services\WastageBook;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ রেস্টুরেন্টের অপচয় আর পেমেন্ট (মালিক, ১৭ ডিসেম্বর ২০২৬; [[WastageBook]], [[PaymentController]])।
 *
 * ⓘ যা ধরে: অপচয়ে মজুদ কমে, নম্বর বসে, খরচ মাপা হয়, মোছা যায় না; অর্ডারে-রাঁধা পদ ফেললে তার উপকরণ নামে;
 *   মজুদের বেশি ফেলা যায় না; অন্য ধরনের কারণের কোড চলে না; পেমেন্টের পাতা দিনের বিল আর কাউন্টারে অপেক্ষা দেখায়,
 *   নিজে কোনো টাকা লেখে না; পাতাগুলো খোলে, দেখার লোক অপচয় লিখতে পারেন না।
 */
final class TheBurntRiceAndTheDaysTakingsAreWrittenTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private Warehouse $store;

    private ReasonCode $reason;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('restaurant.enabled', true);

        $this->store = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->reason = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->where('is_active', true)->firstOrFail();
    }

    public function test_wastage_takes_stock_down_and_cannot_be_deleted(): void
    {
        $item = $this->stocked('2');
        $before = app(StockService::class)->floorQty($item, $this->store);

        $row = app(WastageBook::class)->record(['product_id' => $item->id, 'qty' => '1', 'cause' => 'spoiled', 'reason_code_id' => $this->reason->id,
            'warehouse_id' => $this->store->id, 'note' => 'fridge off'], $this->owner);

        $this->assertSame('WST-'.str_pad((string) $row->id, 6, '0', STR_PAD_LEFT), $row->waste_no);
        $this->assertSame(0, bccomp(bcsub($before, '1', 4), app(StockService::class)->floorQty($item, $this->store), 4), '⛔ অপচয়ে মজুদ কমল না।');
        $this->assertGreaterThanOrEqual(0, bccomp((string) $row->cost, '0', 4));
        $this->assertFalse($row->by_recipe);

        $this->expectException(\LogicException::class);
        $row->delete();
    }

    public function test_a_cooked_to_order_dish_takes_out_its_ingredients(): void
    {
        $ingredient = $this->stocked('3');
        $dish = Product::query()->whereKeyNot($ingredient->id)->orderBy('id')->firstOrFail();
        $recipe = Recipe::query()->create(['company_id' => $this->company->id, 'product_id' => $dish->id, 'kind' => Recipe::TO_ORDER, 'yield_qty' => '2', 'is_active' => true]);
        RecipeLine::query()->create(['company_id' => $this->company->id, 'recipe_id' => $recipe->id, 'product_id' => $ingredient->id, 'qty' => '1', 'sort' => 0]);
        $before = app(StockService::class)->floorQty($ingredient, $this->store);

        $row = app(WastageBook::class)->record(['product_id' => $dish->id, 'qty' => '2', 'cause' => 'overcooked', 'reason_code_id' => $this->reason->id,
            'warehouse_id' => $this->store->id], $this->owner);

        $this->assertTrue($row->by_recipe);
        // দুই প্লেট ÷ ফলন দুই × এক = এক
        $this->assertSame(0, bccomp(bcsub($before, '1', 4), app(StockService::class)->floorQty($ingredient, $this->store), 4), '⛔ পদের উপকরণ নামল না।');
    }

    public function test_more_than_the_stock_or_a_wrong_reason_is_refused(): void
    {
        $item = $this->stocked('1');
        $have = app(StockService::class)->floorQty($item, $this->store);

        try {
            app(WastageBook::class)->record(['product_id' => $item->id, 'qty' => bcadd($have, '5', 4), 'cause' => 'dropped', 'reason_code_id' => $this->reason->id, 'warehouse_id' => $this->store->id], $this->owner);
            $this->fail('⛔ মজুদের বেশি ফেলা গেল।');
        } catch (ValidationException) {
            $this->assertSame(0, Wastage::query()->count(), 'ভুল হলে কিছুই লেখা থাকে না।');
        }

        $other = ReasonCode::query()->where('context', '!=', ReasonCode::STOCK_ADJUSTMENT)->first();
        if ($other !== null) {
            $this->post(route('restaurant.wastage.store'), ['product' => $item->code, 'qty' => 1, 'cause' => 'dropped', 'reason_code_id' => $other->id])
                ->assertSessionHasErrors('reason_code_id');
        }
    }

    public function test_the_payments_page_reads_the_days_bills(): void
    {
        $dish = Product::query()->orderBy('id')->firstOrFail();
        $dish->forceFill(['sale_price' => '500'])->save();
        $orders = app(RestaurantOrders::class);
        $order = $orders->open(['kind' => RestOrder::TAKEAWAY, 'guest_name' => 'Tuli'], $this->owner);
        $orders->addLine($order, $dish, '1', 1, null, $this->owner);
        $invoice = $orders->bill($order->fresh(), $this->owner);

        $this->get(route('restaurant.payment.index'))->assertOk()
            ->assertSee('data-payment-row="'.$order->order_no.'"', false)
            ->assertSee($invoice->document_no)
            ->assertSee('data-sum-waiting>1<', false);
    }

    public function test_the_pages_open_and_a_viewer_cannot_write_off(): void
    {
        $item = $this->stocked('1');
        $this->get(route('restaurant.wastage.index'))->assertOk()->assertSee('data-wastage-new', false);
        $this->post(route('restaurant.wastage.store'), ['product' => $item->code.' · '.$item->name(), 'qty' => 1, 'cause' => 'expired', 'reason_code_id' => $this->reason->id])
            ->assertRedirect(route('restaurant.wastage.index'));
        $this->assertSame(1, Wastage::query()->count());
        $this->get(route('restaurant.wastage.index'))->assertSee('data-wastage-cause="expired"', false);

        $viewer = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $viewer->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, function () use ($viewer): void {
            $role = \Spatie\Permission\Models\Role::create(['name' => 'rest-w-'.\Illuminate\Support\Str::random(5), 'guard_name' => 'web']);
            $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('restaurant.view', 'web'));
            $viewer->assignRole($role);
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($viewer->fresh())->get(route('restaurant.wastage.index'))->assertOk()->assertDontSee('data-wastage-new', false);
        $this->actingAs($viewer->fresh())->get(route('restaurant.payment.index'))->assertOk();
        $this->actingAs($viewer->fresh())->post(route('restaurant.wastage.store'), ['product' => $item->code, 'qty' => 1, 'cause' => 'expired', 'reason_code_id' => $this->reason->id])
            ->assertForbidden();
    }

    /** ⓘ ডেমোতে মজুদ আছে এমন একটা পণ্য — অন্তত `$atLeast` */
    private function stocked(string $atLeast): Product
    {
        $stock = app(StockService::class);
        foreach (Product::query()->orderBy('id')->limit(300)->get() as $p) {
            if (bccomp($stock->floorQty($p, $this->store), $atLeast, 4) >= 0) {
                return $p;
            }
        }
        // ⓘ ডেমোতে না থাকলে নিজেই মাল আর দর বসায় — এড়িয়ে যাওয়া নয় (fc20)
        $p = Product::query()->orderBy('id')->firstOrFail();
        $qty = bcadd($atLeast, '5', 4);
        $stock->move(product: $p, warehouse: $this->store, sourceType: 'test.opening', sourceId: $p->id, floor: $qty);
        app(\App\Modules\Inventory\Services\CostLayerService::class)->receive(
            product: $p, qty: $qty, unitCost: '60.00', sourceType: 'test.opening', sourceId: $p->id,
        );

        return $p;
    }
}
