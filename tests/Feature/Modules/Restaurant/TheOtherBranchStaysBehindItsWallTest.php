<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\TableBooking;
use App\Modules\Restaurant\Services\RestaurantOrders;
use App\Modules\Restaurant\Services\TableBookings;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ শাখার দেয়াল — রেস্টুরেন্টের অর্ডার, টেবিল, বুকিং আর কার্ড (CO-র পর্যালোচনা, ১৭ ডিসেম্বর ২০২৬; [[RestaurantBranch]])।
 *
 * ⓘ যা ধরে: নিজের শাখায় বাঁধা মানুষ অন্য শাখার অর্ডার/টেবিল/বুকিং/কার্ড id দিয়েও খুলতে বা বদলাতে পারেন না (৪০৪),
 *   তালিকায় অন্য শাখার কিছু আসে না, টেবিলের পাতায় ?branch= দিয়ে অন্য শাখা দেখা যায় না;
 *   চলতি শাখা না থাকলে লেখা ফর্মের ভুল দেয় (৫০০ নয়); ভুল তারিখে পাতা খোলে।
 */
final class TheOtherBranchStaysBehindItsWallTest extends TestCase
{
    use RefreshDatabase;

    private const KEYS = ['restaurant.view', 'restaurant.order.manage', 'restaurant.order.void', 'restaurant.table.manage',
        'restaurant.card.manage', 'restaurant.reservation.manage', 'restaurant.delivery.manage', 'restaurant.wastage.manage'];

    private Company $company;

    private Branch $mine;

    private Branch $theirs;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->mine = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        $this->theirs = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'NTK')->firstOrFail();
        CompanyContext::set($this->company->id, $this->mine->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('restaurant.enabled', true);

        $this->clerk = User::factory()->create(['current_company_id' => $this->company->id, 'current_branch_id' => $this->mine->id,
            'is_active' => true, 'view_all_branches' => false]);
        $this->clerk->companies()->attach($this->company->id, ['is_active' => true]);
        UserDataScope::query()->create(['company_id' => $this->company->id, 'user_id' => $this->clerk->id,
            'scope_type' => UserDataScope::BRANCH, 'scope_id' => $this->mine->id]);
        CompanyContext::forCompany($this->company->id, function (): void {
            $role = \Spatie\Permission\Models\Role::create(['name' => 'rest-wall', 'guard_name' => 'web']);
            $role->givePermissionTo(array_map(fn (string $k) => \Spatie\Permission\Models\Permission::findOrCreate($k, 'web'), self::KEYS));
            $this->clerk->assignRole($role);
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        app(DataScope::class)->forget();
    }

    public function test_a_clerk_cannot_open_or_change_the_other_branchs_order_table_booking_or_card(): void
    {
        // ⓘ মালিক অন্য শাখায় টেবিল, অর্ডার, বুকিং আর কার্ড রাখেন
        CompanyContext::set($this->company->id, $this->theirs->id);
        $table = DiningTable::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->theirs->id,
            'code' => 'NT9', 'seats' => 4, 'shape' => 'square', 'is_active' => true]);
        $order = app(RestaurantOrders::class)->open(['kind' => RestOrder::DINE_IN, 'table_id' => $table->id, 'covers' => 2], auth()->user());
        $booking = app(TableBookings::class)->book(['guest_name' => 'Rahim', 'guest_phone' => '01700000000', 'party_size' => 2,
            'starts_at' => today()->addDay()->setTime(20, 0)->toDateTimeString()], auth()->user());
        $card = MenuCard::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->theirs->id, 'code' => 'NTK',
            'name_en' => 'NTK only', 'channel' => 'all', 'days' => '1234567', 'is_active' => true]);
        CompanyContext::set($this->company->id, $this->mine->id);
        $myTable = DiningTable::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->mine->id,
            'code' => 'MM1', 'seats' => 4, 'shape' => 'square', 'is_active' => true]);

        $this->actingAs($this->clerk);
        $this->get(route('restaurant.order.show', $order->id))->assertNotFound();
        $this->post(route('restaurant.order.fire', $order->id))->assertNotFound();
        $this->post(route('restaurant.order.cancel', $order->id), ['reason' => 'x'])->assertNotFound();
        $this->put(route('restaurant.table.update', $table->id), ['code' => 'X', 'seats' => 2, 'shape' => 'square'])->assertNotFound();
        $this->post(route('restaurant.table.cleaned', $table->id))->assertNotFound();
        $this->get(route('restaurant.table.edit', $table->id))->assertNotFound();
        $this->post(route('restaurant.table.toggle', $table->id))->assertNotFound();
        $this->post(route('restaurant.reservation.assign', $booking->id), ['table_id' => $myTable->id])->assertNotFound();
        $this->post(route('restaurant.reservation.close', $booking->id), ['status' => 'cancelled'])->assertNotFound();
        $this->get(route('restaurant.card.show', $card->id))->assertNotFound();
        $this->get(route('restaurant.card.edit', $card->id))->assertNotFound();
        $this->post(route('restaurant.card.toggle', $card->id))->assertNotFound();

        $this->get(route('restaurant.order.index', ['status' => 'all']))->assertOk()->assertDontSee($order->order_no);
        $this->get(route('restaurant.table.index', ['branch' => $this->theirs->id]))->assertOk()->assertDontSee('NT9')->assertSee('MM1');
        $this->get(route('restaurant.card.index'))->assertOk()->assertDontSee('NTK only');
        $this->post(route('restaurant.table.store'), ['branch_id' => $this->theirs->id, 'code' => 'SNEAK', 'seats' => 2, 'shape' => 'square'])
            ->assertSessionHasErrors('branch_id');

        $this->assertSame(RestOrder::OPEN, $order->fresh()->status);
        $this->assertSame(TableBooking::BOOKED, $booking->fresh()->status);
        $this->assertDatabaseMissing('rest_tables', ['code' => 'SNEAK']);
    }

    public function test_no_working_branch_is_a_form_error_and_a_bad_date_still_opens_the_page(): void
    {
        CompanyContext::set($this->company->id, null);
        try {
            app(RestaurantOrders::class)->open(['kind' => RestOrder::TAKEAWAY, 'covers' => 1], auth()->user());
            $this->fail('শাখা ছাড়া অর্ডার খোলা উচিত নয়।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('branch', $e->errors());
        }
        CompanyContext::set($this->company->id, $this->mine->id);

        $this->get(route('restaurant.payment.index', ['date' => 'not-a-day']))->assertOk();
        $this->get(route('restaurant.reservation.index', ['date' => 'not-a-day']))->assertOk();
        $this->get(route('restaurant.wastage.index', ['from' => 'x', 'to' => 'y']))->assertOk();
    }
}
