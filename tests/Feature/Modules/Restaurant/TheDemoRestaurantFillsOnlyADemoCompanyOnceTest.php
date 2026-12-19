<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Restaurant\Demo\RestaurantDemoSeeder;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\KitchenTicket;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\MenuCardItem;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\TableBooking;
use App\Modules\Restaurant\Models\Wastage;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The sample restaurant ([[RestaurantDemoSeeder]], `restaurant:demo`; CO 19 Dec 2026): only with --demo in a demo company that runs
 * the Restaurant; 12 tables in 2 areas, 2 cards x 15 dishes, 5 recipes, 8 orders of all three kinds with 2 paid at the counter
 * (bill confirmed, order closed), 3 bookings, 2 wastage rows - and a second run adds nothing.
 */
final class TheDemoRestaurantFillsOnlyADemoCompanyOnceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        config(['abos.demo_companies' => ['TDEPOT']]);
    }

    public function test_it_refuses_without_the_flag_outside_a_demo_company_and_while_the_restaurant_is_off(): void
    {
        $this->artisan('restaurant:demo', ['company' => 'TDEPOT', '--user' => $this->owner->id])->assertExitCode(1);
        $this->artisan('restaurant:demo', ['company' => 'FMART', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(1);
        $this->artisan('restaurant:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(1);
        $this->assertSame(0, DiningTable::query()->count());
        $this->assertSame(0, RestOrder::query()->count());
    }

    /** The Star Line demo run stopped at the first paid bill: the company had no cash customer (CO, 19 Dec 2026). */
    public function test_a_company_without_a_cash_customer_gets_one_and_the_paid_bills_go_to_it(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('restaurant.enabled', true);
        $settings->set('sales.walkin_customer_id', 0);
        $before = Customer::query()->count();

        $this->artisan('restaurant:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);

        $walkIn = Customer::query()->find((int) $settings->get('sales.walkin_customer_id', 0));
        $this->assertNotNull($walkIn, 'the cash customer is set');
        $bills = RestOrder::query()->where('note', 'like', 'demo:%')->where('status', RestOrder::PAID)->pluck('sales_invoice_id')->all();
        $this->assertCount(2, $bills);
        $paid = SalesInvoice::query()->whereIn('id', $bills)->pluck('customer_id')->unique()->values()->all();
        $this->assertSame([(int) $walkIn->id], array_map('intval', $paid), 'the counter bills went to the cash customer');
        $this->assertLessThanOrEqual($before + 1, Customer::query()->count(), 'one cash customer at most - an old one by name is kept');
    }

    public function test_one_run_fills_every_restaurant_screen_through_the_real_paths_and_a_second_run_adds_nothing(): void
    {
        app(SettingsService::class)->set('restaurant.enabled', true);
        $this->artisan('restaurant:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);

        $this->assertSame(12, DiningTable::query()->count());
        $this->assertEqualsCanonicalizing(['Hall', 'Roof'], DiningTable::query()->distinct()->pluck('area')->all());
        $this->assertEqualsCanonicalizing(['ALLDAY', 'ONLINE'], MenuCard::query()->pluck('code')->all());
        foreach (MenuCard::query()->get() as $card) {
            $this->assertSame(15, MenuCardItem::query()->where('menu_card_id', $card->id)->count(), $card->code);
        }
        $this->assertSame(5, Recipe::query()->where('kind', Recipe::TO_ORDER)->has('lines')->count());

        $orders = RestOrder::query()->where('note', 'like', 'demo:%')->get();
        $this->assertCount(8, $orders);
        $this->assertEqualsCanonicalizing([RestOrder::DINE_IN, RestOrder::TAKEAWAY, RestOrder::DELIVERY], $orders->pluck('kind')->unique()->values()->all());
        $paid = $orders->where('status', RestOrder::PAID);
        $this->assertCount(2, $paid, 'two orders billed and paid at the counter');
        foreach ($paid as $order) {
            $invoice = SalesInvoice::query()->findOrFail($order->sales_invoice_id);
            $this->assertSame(DocumentStatus::CONFIRMED, $invoice->status, 'the cashier took the money - the bill is in the books');
            $this->assertNull($invoice->parked_at);
        }
        $this->assertGreaterThan(0, KitchenTicket::query()->count(), 'fired orders are on the kitchen board');
        $this->assertTrue((bool) DiningTable::query()->where('code', 'H1')->value('needs_cleaning'), 'the paid table waits for "Cleaned"');
        $this->assertSame(3, TableBooking::query()->where('status', TableBooking::BOOKED)->count());
        $this->assertSame(2, Wastage::query()->where('note', 'like', 'demo:%')->count());

        // every screen has rows now
        foreach (['restaurant.table.index', 'restaurant.card.index', 'restaurant.order.index', 'restaurant.recipe.index', 'restaurant.wastage.index'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $counts = [RestOrder::query()->count(), DiningTable::query()->count(), MenuCardItem::query()->count(), TableBooking::query()->count(),
            Wastage::query()->count(), SalesInvoice::query()->count()];
        $this->artisan('restaurant:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);
        $this->assertSame($counts, [RestOrder::query()->count(), DiningTable::query()->count(), MenuCardItem::query()->count(), TableBooking::query()->count(),
            Wastage::query()->count(), SalesInvoice::query()->count()], 'a second run adds nothing');
        $this->assertNotNull(app(SettingsService::class)->get(RestaurantDemoSeeder::MARK));

        // even without the mark (a run stopped half way), every step finds what is there and goes on from it
        app(SettingsService::class)->set(RestaurantDemoSeeder::MARK, '');
        $this->artisan('restaurant:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);
        $this->assertSame($counts, [RestOrder::query()->count(), DiningTable::query()->count(), MenuCardItem::query()->count(), TableBooking::query()->count(),
            Wastage::query()->count(), SalesInvoice::query()->count()], 'step by step, nothing twice');
    }

    public function test_the_mark_is_not_a_box_on_the_settings_page(): void
    {
        $this->get(route('system_admin.settings'))->assertOk()->assertDontSee('settings[restaurant.demo_seeded_at]', false);
    }
}
