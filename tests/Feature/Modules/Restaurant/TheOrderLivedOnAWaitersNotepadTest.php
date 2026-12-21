<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Listeners\CloseTheOrderWhenItsBillIsPaid;
use App\Modules\Restaurant\Listeners\SendTheOrderToTheKitchen;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\KitchenTicket;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\MenuCardItem;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\RestOrderLine;
use App\Modules\Restaurant\Services\FloorBoard;
use App\Modules\Restaurant\Services\RestaurantOrders;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ রেস্টুরেন্টের অর্ডার আর সার্ভিস (মালিক, ১৭ ডিসেম্বর ২০২৬; [[RestaurantOrders]])।
 *
 * ⓘ যা ধরে: এক টেবিলে একটাই চলা অর্ডার; কার্ডের দাম আর "শেষ"; লাইন একবারই রান্নাঘরে, কোর্স ধরে পাঠানো;
 *   পাঠানো পদ সরাতে আলাদা চাবি আর কারণ, টিকিট ওঠে; বিলে তোলা = কাউন্টারে পাঠানো রাখা বিল, একই লাইন ও দাম;
 *   বিল পাকা হলে রান্নাঘরে দ্বিতীয় টিকিট নেই, অর্ডার বন্ধ, টেবিল "পরিষ্কার বাকি"; কাউন্টারে বিল বাতিল হলে অর্ডার আবার খোলা;
 *   পাতাগুলো খোলে আর ফর্ম চলে; দেখার লোক অর্ডার খুলতে পারেন না।
 */
final class TheOrderLivedOnAWaitersNotepadTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private DiningTable $table;

    private Product $dish;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('restaurant.enabled', true);

        $this->table = DiningTable::query()->create(['company_id' => $this->company->id, 'branch_id' => CompanyContext::branchId(),
            'code' => 'T5', 'area' => 'Hall', 'seats' => 4, 'shape' => 'square', 'is_active' => true]);
        $this->dish = Product::query()->orderBy('id')->firstOrFail();
        $this->dish->forceFill(['sale_price' => '300'])->save();
        Recipe::query()->create(['company_id' => $this->company->id, 'product_id' => $this->dish->id, 'kind' => Recipe::TO_ORDER,
            'yield_qty' => '1', 'is_active' => true]);
    }

    public function test_one_running_order_per_table_and_the_card_price_wins(): void
    {
        $orders = app(RestaurantOrders::class);
        $card = MenuCard::query()->create(['company_id' => $this->company->id, 'code' => 'ALL', 'name_en' => 'All day', 'channel' => 'all', 'days' => '1234567', 'is_active' => true]);
        $item = MenuCardItem::query()->create(['company_id' => $this->company->id, 'menu_card_id' => $card->id, 'product_id' => $this->dish->id, 'price' => '280', 'is_available' => true]);

        $order = $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id, 'covers' => 3], $this->owner);
        $this->assertSame('RO-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT), $order->order_no);
        $this->assertSame($card->id, $order->menu_card_id, 'এখন চলা কার্ড নিজে বসে।');
        $this->assertSame(FloorBoard::OCCUPIED, app(FloorBoard::class)->statesFor((int) CompanyContext::branchId())[$this->table->id]);

        try {
            $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id], $this->owner);
            $this->fail('⛔ একই টেবিলে দ্বিতীয় চলা অর্ডার খুলল।');
        } catch (ValidationException) {
            $this->assertSame(1, RestOrder::query()->where('table_id', $this->table->id)->count());
        }

        $line = $orders->addLine($order, $this->dish, '2', 1, 'less spicy', $this->owner);
        $this->assertSame(0, bccomp((string) $line->rate, '280', 4), '⛔ কার্ডের দাম বসল না।');

        $item->update(['is_available' => false]);
        $this->expectException(ValidationException::class);
        $orders->addLine($order, $this->dish, '1', 1, null, $this->owner);
    }

    public function test_lines_reach_the_kitchen_once_and_a_sent_dish_needs_the_void_key(): void
    {
        $orders = app(RestaurantOrders::class);
        $order = $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id], $this->owner);
        $starter = $orders->addLine($order, $this->dish, '1', 1, null, $this->owner);
        $main = $orders->addLine($order, $this->dish, '2', 2, null, $this->owner);

        $this->assertSame(1, $orders->fire($order, 1), 'কেবল প্রথম কোর্স।');
        $this->assertNotNull($starter->fresh()->fired_at);
        $this->assertNull($main->fresh()->fired_at);
        $this->assertSame(1, KitchenTicket::query()->where('source_type', RestOrder::KITCHEN_SOURCE)->where('source_id', $starter->id)->count());
        $this->assertSame(1, $orders->fire($order));
        $this->assertSame(0, $orders->fire($order), 'দ্বিতীয়বার পাঠালে কিছুই যায় না।');
        $this->assertSame(2, KitchenTicket::query()->where('source_type', RestOrder::KITCHEN_SOURCE)->count());

        $waiter = $this->staff(['restaurant.view', 'restaurant.order.manage']);
        try {
            $orders->voidLine($main->fresh(), 'guest left', $waiter);
            $this->fail('⛔ বাতিলের চাবি ছাড়া পাঠানো পদ সরল।');
        } catch (ValidationException) {
            $this->assertNull($main->fresh()->voided_at);
        }

        try {
            $orders->voidLine($main->fresh(), '', $this->owner);
            $this->fail('⛔ কারণ ছাড়া পাঠানো পদ সরল।');
        } catch (ValidationException) {
            $this->assertNull($main->fresh()->voided_at);
        }

        $orders->voidLine($main->fresh(), 'guest changed mind', $this->owner);
        $this->assertNotNull($main->fresh()->voided_at);
        $this->assertSame(0, KitchenTicket::query()->where('source_type', RestOrder::KITCHEN_SOURCE)->where('source_id', $main->id)->count(), 'টিকিট উঠল।');

        $unsent = $orders->addLine($order, $this->dish, '1', 3, null, $this->owner);
        $orders->voidLine($unsent, null, $waiter);
        $this->assertFalse(RestOrderLine::query()->whereKey($unsent->id)->exists(), 'না-পাঠানো পদ কারণ ছাড়াই মোছে।');
    }

    public function test_the_bill_goes_to_the_counter_and_paying_it_closes_the_order(): void
    {
        $orders = app(RestaurantOrders::class);
        $order = $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id, 'guest_name' => 'Rahim'], $this->owner);
        $orders->addLine($order, $this->dish, '2', 1, null, $this->owner);

        $invoice = $orders->bill($order->fresh(), $this->owner);
        $order->refresh();
        $this->assertSame(RestOrder::BILLED, $order->status);
        $this->assertSame($invoice->id, $order->sales_invoice_id);
        $this->assertNotNull($invoice->parked_at, 'রাখা বিল।');
        $this->assertNotNull($invoice->to_counter_at, 'কাউন্টারে পাঠানো।');
        $this->assertSame(DocumentStatus::DRAFT, $invoice->status);
        $this->assertCount(1, $invoice->lines);
        $this->assertSame(0, bccomp((string) $invoice->lines->first()->qty, '2', 4));
        $this->assertStringContainsString($order->order_no, (string) $invoice->narration);
        $this->assertSame(1, KitchenTicket::query()->where('source_type', RestOrder::KITCHEN_SOURCE)->count(), 'বিলে তোলার আগে বাকিটা রান্নাঘরে গেল।');

        // কাউন্টার বিল পাকা করে — রান্নাঘরে দ্বিতীয় টিকিট নেই, অর্ডার বন্ধ, টেবিল পরিষ্কার বাকি
        $invoice->forceFill(['status' => DocumentStatus::CONFIRMED, 'parked_at' => null])->save();
        $event = InvoiceConfirmed::from($invoice->fresh());
        app(SendTheOrderToTheKitchen::class)->handle($event);
        app(CloseTheOrderWhenItsBillIsPaid::class)->handle($event);

        $this->assertSame(0, KitchenTicket::query()->where('source_type', SalesInvoice::STOCK_SOURCE)->where('source_id', $invoice->id)->count(), '⛔ একই খাবার দুবার রান্নাঘরে গেল।');
        $this->assertSame(RestOrder::PAID, $order->fresh()->status);
        $this->assertTrue($this->table->fresh()->needs_cleaning);
        $this->assertSame(FloorBoard::CLEANING, app(FloorBoard::class)->statesFor((int) CompanyContext::branchId())[$this->table->id]);

        $module = require base_path('app/Modules/Restaurant/module.php');
        $this->assertContains(CloseTheOrderWhenItsBillIsPaid::class, $module['listeners'][InvoiceConfirmed::class]);
    }

    /**
     * ⭐ সার্ভিস চার্জ — বসে খাওয়ার বিলে নিজে যোগ, পদের দামের ওপর; নিয়ে যাওয়ায় নয়; ০% হলে কিছুই নয় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)।
     */
    public function test_a_dine_in_bill_carries_the_service_charge_and_a_takeaway_does_not(): void
    {
        $orders = app(RestaurantOrders::class);
        app(\App\Core\Services\SettingsService::class)->set('restaurant.service_charge_percent', '10');

        $dine = $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id], $this->owner);
        $line = $orders->addLine($dine, $this->dish, '2', 1, null, $this->owner);
        $invoice = $orders->bill($dine->fresh(), $this->owner);
        $expected = number_format((float) bcdiv(bcmul(bcmul((string) $line->qty, (string) $line->rate, 4), '10', 4), '100', 4), 2, '.', '');
        $this->assertSame(0, bccomp((string) $invoice->fresh()->freight_charge, $expected, 2), 'সার্ভিস চার্জ বসেনি: '.$invoice->fresh()->freight_charge);

        $away = $orders->open(['kind' => RestOrder::TAKEAWAY, 'guest_name' => 'Karim'], $this->owner);
        $orders->addLine($away, $this->dish, '1', 1, null, $this->owner);
        $this->assertSame(0, bccomp((string) $orders->bill($away->fresh(), $this->owner)->fresh()->freight_charge, '0', 2), 'নিয়ে যাওয়ায় সার্ভিস চার্জ বসল');
    }

    /** ⭐ পরিষ্কার-বাকি টেবিলে অতিথি বসলে দাগ ওঠে, আর অর্ডারের পাতায় টেবিলের পাশে অবস্থা লেখা (গভীর অডিট, ২১ ডিসেম্বর ২০২৬) */
    public function test_seating_a_table_that_waited_for_cleaning_clears_the_mark(): void
    {
        $this->table->forceFill(['needs_cleaning' => true])->save();

        $this->actingAs($this->owner)->get(route('restaurant.order.index'))->assertOk()
            ->assertSee(__('restaurant::orders.table_cleaning'));

        app(RestaurantOrders::class)->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id], $this->owner);
        $this->assertFalse((bool) $this->table->fresh()->needs_cleaning, '⛔ অতিথি বসার পরেও টেবিল "পরিষ্কার বাকি"');
    }

    /** ⭐ অনেকক্ষণ খোলা টেবিল মেঝের বোর্ডে লাল — সেটিংয়ের মিনিট পেরোলে; ০ দিলে দেখায় না */
    public function test_a_table_open_too_long_turns_red_on_the_floor(): void
    {
        $order = app(RestaurantOrders::class)->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id], $this->owner);
        $order->forceFill(['created_at' => now()->subMinutes(100)])->saveQuietly();

        $this->actingAs($this->owner)->get(route('restaurant.service.index'))->assertOk()->assertSee('data-long-open', false);

        app(\App\Core\Services\SettingsService::class)->set('restaurant.table_alert_minutes', '0');
        $this->get(route('restaurant.service.index'))->assertOk()->assertDontSee('data-long-open', false);
    }

    public function test_a_dropped_counter_bill_reopens_the_order_and_cancel_needs_a_reason(): void
    {
        $orders = app(RestaurantOrders::class);
        $order = $orders->open(['kind' => RestOrder::TAKEAWAY, 'guest_name' => 'Karim'], $this->owner);
        $this->assertNull($order->table_id);
        $orders->addLine($order, $this->dish, '1', 1, null, $this->owner);
        $invoice = $orders->bill($order->fresh(), $this->owner);

        $invoice->forceFill(['status' => DocumentStatus::CANCELLED])->save();
        $this->assertTrue($orders->reopenIfBillDropped($order->fresh()));
        $this->assertSame(RestOrder::OPEN, $order->fresh()->status);

        try {
            $orders->cancel($order->fresh(), '', $this->owner);
            $this->fail('⛔ কারণ ছাড়া অর্ডার বাতিল হলো।');
        } catch (ValidationException) {
            $this->assertSame(RestOrder::OPEN, $order->fresh()->status);
        }
        $orders->cancel($order->fresh(), 'guest left', $this->owner);
        $this->assertSame(RestOrder::CANCELLED, $order->fresh()->status);
        $this->assertSame(0, KitchenTicket::query()->where('source_type', RestOrder::KITCHEN_SOURCE)->count(), 'বাতিলে টিকিট উঠল।');
    }

    public function test_the_pages_open_and_the_forms_work(): void
    {
        $this->get(route('restaurant.order.index'))->assertOk()->assertSee('data-order-new', false);
        $this->post(route('restaurant.order.store'), ['kind' => 'delivery', 'covers' => 1])->assertSessionHasErrors('delivery_address');
        $this->post(route('restaurant.order.store'), ['kind' => 'dine_in', 'table_id' => $this->table->id, 'covers' => 2])->assertRedirect();
        $order = RestOrder::query()->latest('id')->firstOrFail();

        $this->post(route('restaurant.order.line.add', $order->id), ['product' => $this->dish->code.' · '.$this->dish->name(), 'qty' => 1, 'course' => 1])->assertRedirect();
        $this->get(route('restaurant.order.show', $order->id))->assertOk()->assertSee('data-order-line="'.$this->dish->code.'"', false);
        $this->post(route('restaurant.order.fire', $order->id))->assertRedirect();

        $ticket = KitchenTicket::query()->where('source_type', RestOrder::KITCHEN_SOURCE)->firstOrFail();
        $ticket->forceFill(['state' => KitchenTicket::READY, 'ready_at' => now()])->save();
        $this->get(route('restaurant.service.index'))->assertOk()->assertSee('data-ready-ticket="'.$ticket->id.'"', false)
            ->assertSee('data-service-table="T5"', false);
        $this->post(route('restaurant.service.served', $ticket->id))->assertRedirect();
        $this->assertSame(KitchenTicket::SERVED, $ticket->fresh()->state);

        $this->post(route('restaurant.order.bill', $order->id))->assertRedirect();
        $this->assertSame(RestOrder::BILLED, $order->fresh()->status);

        $viewer = $this->staff(['restaurant.view']);
        $this->actingAs($viewer)->get(route('restaurant.order.index'))->assertOk()->assertDontSee('data-order-new', false);
        $this->actingAs($viewer)->post(route('restaurant.order.store'), ['kind' => 'takeaway'])->assertForbidden();
    }

    /** @param list<string> $keys */
    private function staff(array $keys): User
    {
        $user = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, function () use ($user, $keys): void {
            $role = \Spatie\Permission\Models\Role::create(['name' => 'rest-'.\Illuminate\Support\Str::random(6), 'guard_name' => 'web']);
            $role->givePermissionTo(array_map(fn (string $k) => \Spatie\Permission\Models\Permission::findOrCreate($k, 'web'), $keys));
            $user->assignRole($role);
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
