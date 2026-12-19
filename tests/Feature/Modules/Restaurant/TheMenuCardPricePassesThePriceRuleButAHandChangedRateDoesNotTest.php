<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Contracts\BillPricedElsewhere;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\MenuCardItem;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\RestOrderLine;
use App\Modules\Restaurant\Services\RestaurantOrders;
use App\Modules\Sales\Models\PricingRule;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * CO, 19 Dec 2026: with the sales price rule on "block, below the standard price" (a new company's default, [[SalesDefaults]]),
 * a restaurant bill whose menu card sells a dish under the product's price never reached the counter - "Bill" refused and the
 * table stayed taken. Now the card's own price is vouched while the restaurant holds the bill ([[RestaurantPricedBills]]):
 * - the card price passes, and the line says why;
 * - a rate changed by hand on the order line (not the card's) still stops, as at the counter;
 * - the held bill is the restaurant's, so the counter keeps its lines and does not price it again.
 */
final class TheMenuCardPricePassesThePriceRuleButAHandChangedRateDoesNotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private DiningTable $table;

    private Product $dish;

    private MenuCard $card;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $settings = app(SettingsService::class);
        $settings->set('restaurant.enabled', true);
        // the strict rule a new company starts with: nothing below the standard price, no tolerance
        $settings->set(PricingRule::POLICY, PricingRule::BLOCK);
        $settings->set(PricingRule::BELOW, true);
        $settings->set(PricingRule::ABOVE, false);
        $settings->set(PricingRule::TOLERANCE, 0);

        $this->table = DiningTable::query()->create(['company_id' => $this->company->id, 'branch_id' => CompanyContext::branchId(),
            'code' => 'T9', 'area' => 'Hall', 'seats' => 4, 'shape' => 'square', 'is_active' => true]);
        $this->dish = Product::query()->orderBy('id')->firstOrFail();
        $this->dish->forceFill(['sale_price' => '300'])->save();
        Recipe::query()->create(['company_id' => $this->company->id, 'product_id' => $this->dish->id, 'kind' => Recipe::TO_ORDER,
            'yield_qty' => '1', 'is_active' => true]);
        $this->card = MenuCard::query()->create(['company_id' => $this->company->id, 'code' => 'HAPPY', 'name_en' => 'Happy hour', 'channel' => 'all', 'days' => '1234567', 'is_active' => true]);
        MenuCardItem::query()->create(['company_id' => $this->company->id, 'menu_card_id' => $this->card->id, 'product_id' => $this->dish->id, 'price' => '250', 'is_available' => true]);
    }

    public function test_the_card_price_reaches_the_counter_and_the_bill_is_the_restaurants(): void
    {
        $orders = app(RestaurantOrders::class);
        $order = $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id, 'covers' => 2, 'menu_card_id' => $this->card->id], $this->owner);
        $orders->addLine($order, $this->dish, '2', 1, null, $this->owner);

        $invoice = $orders->bill($order->fresh(), $this->owner);

        $line = $invoice->lines()->firstOrFail();
        $this->assertSame(0, bccomp((string) $line->rate, '250', 4), 'the card price is on the bill');
        $this->assertStringContainsString('HAPPY', (string) $line->narration, 'the line says the card priced it');
        $this->assertSame(RestOrder::BILLED, $order->fresh()->status);
        $this->assertSame('restaurant', app(BillPricedElsewhere::class)->owner((int) $invoice->id), 'the counter keeps the restaurant\'s lines');
        $this->assertNull(app(BillPricedElsewhere::class)->pricedLine((int) $this->dish->id, '250'), 'the voucher ends with the park call');
    }

    public function test_a_rate_changed_by_hand_on_the_order_still_stops(): void
    {
        $orders = app(RestaurantOrders::class);
        $order = $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id, 'covers' => 2, 'menu_card_id' => $this->card->id], $this->owner);
        $line = $orders->addLine($order, $this->dish, '1', 1, null, $this->owner);
        RestOrderLine::query()->whereKey($line->id)->update(['rate' => '200']);

        try {
            $orders->bill($order->fresh(), $this->owner);
            $this->fail('a hand-lowered rate passed the price rule');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }

        $this->assertSame(RestOrder::OPEN, $order->fresh()->status, 'the order stays open, nothing half-billed');
        $this->assertSame(0, SalesInvoice::query()->where('narration', 'like', $order->order_no.'%')->count());
    }
}
