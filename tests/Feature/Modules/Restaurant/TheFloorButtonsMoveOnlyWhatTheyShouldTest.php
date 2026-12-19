<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\KitchenTicket;
use App\Modules\Restaurant\Models\Production;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Models\RecipeLine;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\RestOrderLine;
use App\Modules\Restaurant\Models\TableBooking;
use App\Modules\Restaurant\Services\ProductionService;
use App\Modules\Restaurant\Services\RestaurantOrders;
use App\Modules\Restaurant\Services\TableBookings;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Restaurant route coverage, 20 Dec 2026: the floor buttons no test had pressed through the route.
 *
 * The services behind them have their own tests (TheOrderLivedOnAWaitersNotepadTest,
 * TheRiderAndTheBookingWereOnlyPromisesTest); these press the real door, so a broken route,
 * a missing key check or a wrong redirect shows up here.
 *
 * Routes: restaurant.kitchen.advance, restaurant.order.move, restaurant.order.line.void,
 * restaurant.reservation.seat, restaurant.production.destroy.
 */
final class TheFloorButtonsMoveOnlyWhatTheyShouldTest extends TestCase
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

        $this->table = $this->aTable('T5');
        $this->dish = Product::query()->orderBy('id')->firstOrFail();
        $this->dish->forceFill(['sale_price' => '300'])->save();
        Recipe::query()->create(['company_id' => $this->company->id, 'product_id' => $this->dish->id, 'kind' => Recipe::TO_ORDER,
            'yield_qty' => '1', 'is_active' => true]);
    }

    public function test_the_kitchen_advance_door_takes_one_step_and_refuses_a_skipped_or_unknown_one_with_its_reason(): void
    {
        $orders = app(RestaurantOrders::class);
        $order = $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id], $this->owner);
        $orders->addLine($order, $this->dish, '1', 1, null, $this->owner);
        $orders->fire($order->fresh());
        $ticket = KitchenTicket::query()->where('source_type', RestOrder::KITCHEN_SOURCE)->sole();
        $this->assertSame(KitchenTicket::PLACED, $ticket->state);

        $this->from(route('restaurant.kitchen.index'))
            ->post(route('restaurant.kitchen.advance', $ticket->id), ['to' => KitchenTicket::COOKING])
            ->assertRedirect(route('restaurant.kitchen.index'));
        $ticket->refresh();
        $this->assertSame(KitchenTicket::COOKING, $ticket->state);
        $this->assertNotNull($ticket->started_at);

        $this->post(route('restaurant.kitchen.advance', $ticket->id), ['to' => 'burnt'])->assertStatus(422);
        $this->assertSame(KitchenTicket::COOKING, $ticket->fresh()->state);

        // A skipped step (placed straight to served) comes back with its reason, not a 500, and the ticket stays put.
        $orders->addLine($order->fresh(), $this->dish, '1', 2, null, $this->owner);
        $orders->fire($order->fresh());
        $placed = KitchenTicket::query()->where('source_type', RestOrder::KITCHEN_SOURCE)->whereKeyNot($ticket->id)->sole();
        $this->assertSame(KitchenTicket::PLACED, $placed->state);

        $this->from(route('restaurant.kitchen.tickets'))
            ->post(route('restaurant.kitchen.advance', $placed->id), ['to' => KitchenTicket::SERVED])
            ->assertRedirect(route('restaurant.kitchen.tickets'))
            ->assertSessionHasErrors(['ticket' => __('inventory::message.ticket_wrong_step')]);
        $this->assertSame(KitchenTicket::PLACED, $placed->fresh()->state);
        $this->assertNull($placed->fresh()->served_at);
        $this->followingRedirects()->from(route('restaurant.kitchen.tickets'))
            ->post(route('restaurant.kitchen.advance', $placed->id), ['to' => KitchenTicket::SERVED])
            ->assertOk()->assertSee(__('inventory::message.ticket_wrong_step'));

        $this->postJson(route('restaurant.kitchen.advance', $placed->id), ['to' => KitchenTicket::SERVED])
            ->assertStatus(422)->assertJsonValidationErrors('ticket');
        $this->assertSame(KitchenTicket::PLACED, $placed->fresh()->state);

        // Going back a step is refused the same way.
        $this->postJson(route('restaurant.kitchen.advance', $ticket->id), ['to' => KitchenTicket::PLACED])
            ->assertStatus(422)->assertJsonValidationErrors('ticket');
        $this->assertSame(KitchenTicket::COOKING, $ticket->fresh()->state);

        $outsider = $this->staff(['restaurant.view']);
        $this->actingAs($outsider)->post(route('restaurant.kitchen.advance', $ticket->id), ['to' => KitchenTicket::READY])->assertForbidden();

        // Seeing the board is not moving a ticket: kitchen.view alone opens the page without the step button, and the door says no.
        $watcher = $this->staff(['restaurant.view', 'restaurant.kitchen.view']);
        $this->actingAs($watcher)->get(route('restaurant.kitchen.tickets'))->assertOk()
            ->assertDontSee(route('restaurant.kitchen.advance', $ticket->id), false);
        $this->actingAs($watcher)->post(route('restaurant.kitchen.advance', $ticket->id), ['to' => KitchenTicket::READY])->assertForbidden();
        $this->assertSame(KitchenTicket::COOKING, $ticket->fresh()->state);

        $cook = $this->staff(['restaurant.view', 'restaurant.kitchen.view', 'restaurant.kitchen.manage']);
        $this->actingAs($cook)->get(route('restaurant.kitchen.tickets'))->assertOk()
            ->assertSee(route('restaurant.kitchen.advance', $ticket->id), false);
        $this->actingAs($cook)->post(route('restaurant.kitchen.advance', $ticket->id), ['to' => KitchenTicket::READY])->assertRedirect();
        $this->assertSame(KitchenTicket::READY, $ticket->fresh()->state);
        $this->assertSame(KitchenTicket::COOKING, $ticket->fresh()->state);
    }

    public function test_the_move_door_moves_a_dine_in_order_only_to_a_free_table(): void
    {
        $orders = app(RestaurantOrders::class);
        $free = $this->aTable('T6');
        $busy = $this->aTable('T7');
        $order = $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id], $this->owner);
        $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $busy->id], $this->owner);

        $this->post(route('restaurant.order.move', $order->id), ['table_id' => $free->id])
            ->assertRedirect(route('restaurant.order.show', $order->id));
        $this->assertSame($free->id, (int) $order->fresh()->table_id);

        $this->post(route('restaurant.order.move', $order->id), ['table_id' => $busy->id])->assertSessionHasErrors('table_id');
        $this->assertSame($free->id, (int) $order->fresh()->table_id, 'Two running orders on one table.');

        $this->post(route('restaurant.order.move', $order->id), [])->assertSessionHasErrors('table_id');

        $takeaway = $orders->open(['kind' => RestOrder::TAKEAWAY, 'guest_name' => 'Karim'], $this->owner);
        $this->post(route('restaurant.order.move', $takeaway->id), ['table_id' => $this->table->id])->assertSessionHasErrors('table_id');
        $this->assertNull($takeaway->fresh()->table_id, 'A takeaway order sat down at a table.');

        $viewer = $this->staff(['restaurant.view']);
        $this->actingAs($viewer)->post(route('restaurant.order.move', $order->id), ['table_id' => $this->table->id])->assertForbidden();
        $this->assertSame($free->id, (int) $order->fresh()->table_id);
    }

    public function test_the_void_door_drops_an_unsent_line_and_a_sent_one_needs_the_key_and_a_reason(): void
    {
        $orders = app(RestaurantOrders::class);
        $order = $orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $this->table->id], $this->owner);
        $sent = $orders->addLine($order, $this->dish, '1', 1, null, $this->owner);
        $orders->fire($order->fresh());
        $unsent = $orders->addLine($order->fresh(), $this->dish, '2', 2, null, $this->owner);

        $waiter = $this->staff(['restaurant.view', 'restaurant.order.manage']);
        $this->actingAs($waiter)->post(route('restaurant.order.line.void', $unsent->id))
            ->assertRedirect(route('restaurant.order.show', $order->id));
        $this->assertFalse(RestOrderLine::query()->whereKey($unsent->id)->exists(), 'An unsent line leaves without a reason.');

        $this->actingAs($waiter)->post(route('restaurant.order.line.void', $sent->id), ['reason' => 'guest left'])->assertSessionHasErrors();
        $this->assertNull($sent->fresh()->voided_at, 'A sent dish left without the void key.');

        $this->actingAs($this->owner)->post(route('restaurant.order.line.void', $sent->id), ['reason' => ''])->assertSessionHasErrors();
        $this->assertNull($sent->fresh()->voided_at, 'A sent dish left without a reason.');

        $this->actingAs($this->owner)->post(route('restaurant.order.line.void', $sent->id), ['reason' => str_repeat('x', 201)])
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->owner)->post(route('restaurant.order.line.void', $sent->id), ['reason' => 'guest changed mind'])
            ->assertRedirect(route('restaurant.order.show', $order->id));
        $this->assertNotNull($sent->fresh()->voided_at);
        $this->assertSame(0, KitchenTicket::query()->where('source_type', RestOrder::KITCHEN_SOURCE)->where('source_id', $sent->id)->count(),
            'The kitchen ticket of a voided dish stayed on the board.');

        $viewer = $this->staff(['restaurant.view']);
        $another = $orders->addLine($order->fresh(), $this->dish, '1', 1, null, $this->owner);
        $this->actingAs($viewer)->post(route('restaurant.order.line.void', $another->id))->assertForbidden();
        $this->assertTrue(RestOrderLine::query()->whereKey($another->id)->exists());
    }

    public function test_the_seat_door_opens_the_order_once_and_needs_the_order_key(): void
    {
        $booking = app(TableBookings::class)->book(['guest_name' => 'Asha', 'guest_phone' => '017', 'party_size' => 3,
            'starts_at' => now()->addMinutes(30)->startOfMinute()->toDateTimeString(), 'minutes' => 90, 'table_id' => $this->table->id], $this->owner);

        $host = $this->staff(['restaurant.view', 'restaurant.reservation.manage']);
        $this->actingAs($host)->post(route('restaurant.reservation.seat', $booking->id))->assertForbidden();
        $this->assertSame(TableBooking::BOOKED, $booking->fresh()->status, 'Seating opens an order, so it needs the order key too.');

        $response = $this->actingAs($this->owner)->post(route('restaurant.reservation.seat', $booking->id));
        $booking->refresh();
        $this->assertSame(TableBooking::SEATED, $booking->status);
        $this->assertNotNull($booking->order_id);
        $response->assertRedirect(route('restaurant.order.show', $booking->order_id));
        $order = RestOrder::query()->findOrFail($booking->order_id);
        $this->assertSame([$this->table->id, 3, 'Asha'], [(int) $order->table_id, (int) $order->covers, $order->guest_name]);

        $this->post(route('restaurant.reservation.seat', $booking->id))->assertSessionHasErrors();
        $this->assertSame(1, RestOrder::query()->where('table_id', $this->table->id)->count(), 'A second press opened a second order.');
    }

    public function test_the_remove_door_drops_only_a_draft_cooking(): void
    {
        $draft = app(ProductionService::class)->create(['recipe_id' => $this->aCookedRecipe()->id, 'qty' => '5', 'trx_date' => now()->toDateString()]);
        $confirmed = app(ProductionService::class)->create(['recipe_id' => $draft->recipe_id, 'qty' => '2', 'trx_date' => now()->toDateString()]);
        $confirmed->forceFill(['status' => DocumentStatus::CONFIRMED])->save();

        $this->delete(route('restaurant.production.destroy', $confirmed->id))->assertForbidden();
        $this->assertFalse($confirmed->fresh()->trashed(), 'A confirmed cooking was removed; its stock already moved.');

        $viewer = $this->staff(['restaurant.production.view']);
        $this->actingAs($viewer)->delete(route('restaurant.production.destroy', $draft->id))->assertForbidden();
        $this->assertFalse($draft->fresh()->trashed());

        $this->actingAs($this->owner)->delete(route('restaurant.production.destroy', $draft->id))
            ->assertRedirect(route('restaurant.production.index'));
        $this->assertTrue(Production::withTrashed()->findOrFail($draft->id)->trashed(), 'A draft is soft deleted, kept for history.');
    }

    public function test_the_cooking_list_adds_up_what_the_confirmed_cookings_cost_on_every_page(): void
    {
        $recipe = $this->aCookedRecipe();
        $service = app(ProductionService::class);
        foreach (['120.5000', '79.5000', '1000.0000'] as $i => $cost) {
            $row = $service->create(['recipe_id' => $recipe->id, 'qty' => '1', 'trx_date' => now()->toDateString()]);
            // the last stays a draft: a draft has moved nothing and costs nothing yet
            $row->forceFill(['cost_total' => $cost, 'status' => $i < 2 ? DocumentStatus::CONFIRMED : DocumentStatus::DRAFT])->save();
        }

        $this->get(route('restaurant.production.index'))->assertOk()
            ->assertSee('data-grand-total-row', false)
            ->assertSee(\App\Core\Support\Money::format('200'));
        $this->get(route('restaurant.production.index', ['status' => DocumentStatus::DRAFT]))->assertOk()
            ->assertDontSee(\App\Core\Support\Money::format('1000'));
    }

    private function aTable(string $code): DiningTable
    {
        return DiningTable::query()->create(['company_id' => $this->company->id, 'branch_id' => CompanyContext::branchId(),
            'code' => $code, 'area' => 'Hall', 'seats' => 4, 'shape' => 'square', 'is_active' => true]);
    }

    private function aCookedRecipe(): Recipe
    {
        $products = Product::query()->where('id', '!=', $this->dish->id)->orderBy('id')->take(2)->get();
        $this->assertCount(2, $products, 'The demo needs three products or this test checks nothing.');

        $recipe = Recipe::query()->create(['company_id' => $this->company->id, 'product_id' => $products[0]->id, 'kind' => 'cooked',
            'yield_qty' => '1', 'is_active' => true]);
        RecipeLine::query()->create(['company_id' => $this->company->id, 'recipe_id' => $recipe->id, 'product_id' => $products[1]->id,
            'qty' => '1', 'sort' => 0]);

        return $recipe;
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
