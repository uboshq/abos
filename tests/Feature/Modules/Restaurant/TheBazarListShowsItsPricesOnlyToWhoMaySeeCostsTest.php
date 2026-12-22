<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Models\RecipeLine;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Services\RestaurantOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⛔ বাজারের তালিকার কেনা দাম কেবল `inventory.cost.view`-এ (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬; [[MarketListController]])।
 *
 * ⓘ পাতাটা খোলে `restaurant.view`-এ — ওয়েটার আর রান্নাঘরেরও চাবি। কী আর কতটা কিনতে হবে সবাই দেখেন; পণ্যের কেনা দাম আর
 *   খরচের যোগফল সারা সফটওয়্যারের মতো এখানেও কেবল খরচ দেখার চাবিওয়ালার।
 */
final class TheBazarListShowsItsPricesOnlyToWhoMaySeeCostsTest extends TestCase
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

    public function test_the_kitchen_sees_what_to_buy_and_not_what_it_cost(): void
    {
        Recipe::query()->delete();
        [$dish, $ingredient] = Product::query()->orderBy('id')->limit(2)->get()->all();
        $dish->forceFill(['sale_price' => '300'])->save();
        $ingredient->forceFill(['purchase_price' => '987.65'])->save();
        $recipe = Recipe::query()->create(['company_id' => $this->company->id, 'product_id' => $dish->id, 'kind' => Recipe::TO_ORDER, 'yield_qty' => '1', 'is_active' => true]);
        RecipeLine::query()->create(['company_id' => $this->company->id, 'recipe_id' => $recipe->id, 'product_id' => $ingredient->id, 'qty' => '50000', 'sort' => 0]);

        $orders = app(RestaurantOrders::class);
        $order = $orders->open(['kind' => RestOrder::TAKEAWAY, 'guest_name' => 'Rumi'], $this->owner);
        $orders->addLine($order, $dish, '7', 1, null, $this->owner);
        $orders->bill($order->fresh(), $this->owner)
            ->forceFill(['status' => DocumentStatus::CONFIRMED, 'trx_date' => today()->subDay()->toDateString()])->saveQuietly();

        $rate = Money::format('987.65', 2);

        // ⓘ মালিকের খরচ দেখার চাবি আছে — দাম আর যোগফল দেখেন
        $this->get(route('restaurant.market.index'))->assertOk()
            ->assertSee($ingredient->name())->assertSee($rate)->assertSee('data-market-total', false);

        $cook = User::factory()->create(['current_company_id' => $this->company->id]);
        $cook->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('restaurant.view', 'web');
        $cook->givePermissionTo('restaurant.view');
        $this->assertFalse($cook->can('inventory.cost.view'));

        $this->actingAs($cook)->get(route('restaurant.market.index'))->assertOk()
            ->assertSee($ingredient->name())
            ->assertDontSee($rate)
            ->assertDontSee('data-market-total', false);
    }
}
