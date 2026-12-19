<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৫০ — অর্ডার একজন কর্মীকে দেওয়া (চাবি লাগে, কেবল এই কোম্পানির কর্মী), "আমার অর্ডার" ছাঁকনি, খালি করা যায়, অডিটে ধরা।
 */
final class StaffGiveAnOrderToOneOfThemAndSeeTheirOwnTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_order_is_given_to_a_staff_member_who_sees_it_under_my_orders(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBAS', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBAS', 'name_en' => 'Web Assign', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        foreach (['Given Golam' => '01719500001', 'Free Farzana' => '01719500002'] as $name => $phone) {
            $this->post(route('commerce.storefront.checkout', $shop->public_id),
                ['name' => $name, 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        }
        [$given, $free] = OnlineOrder::query()->orderBy('id')->get()->all();

        $staff = User::query()->create(['name' => 'Staff Sumaiya', 'email' => 'sumaiya.assign@abos.test', 'password' => bcrypt('x-'.bin2hex(random_bytes(8))), 'is_active' => true]);
        $staff->companies()->attach($company->id, ['default_branch_id' => $branch->id, 'is_active' => true]);
        $staff->assignRole(Role::findOrCreate(PermissionSyncer::SUPER_ADMIN_ROLE, 'web'));
        $outsider = User::factory()->create(['name' => 'Outside Omar']);

        $this->actingAs($outsider)->put(route('commerce.order.assign', $given), ['assigned_to' => $outsider->id])->assertForbidden();

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        $this->get(route('commerce.order.show', $given))->assertOk()->assertSee('data-order-assign', false)->assertSee('Staff Sumaiya')->assertDontSee('Outside Omar');

        // ⓘ অন্য কোম্পানির/বাইরের লোক নয়
        $this->put(route('commerce.order.assign', $given), ['assigned_to' => $outsider->id])->assertSessionHasErrors('assigned_to');
        $this->assertNull($given->fresh()->assigned_to);

        $this->put(route('commerce.order.assign', $given), ['assigned_to' => $staff->id])->assertSessionHasNoErrors();
        $this->assertSame($staff->id, $given->fresh()->assigned_to);
        $this->assertNotNull($given->fresh()->assigned_at);
        $this->assertDatabaseHas('audit_field_changes', ['field' => 'assigned_to', 'new_value' => (string) $staff->id]);
        $this->get(route('commerce.order.show', $given))->assertOk()->assertSee('data-assignee', false);

        // ⓘ আমার অর্ডার — কেবল নিজেকে দেওয়া
        $this->actingAs($staff);
        $this->get(route('commerce.order.index', ['mine' => 1]))->assertOk()->assertSee('data-mine-filter', false)
            ->assertSee('Given Golam')->assertDontSee('Free Farzana');
        $this->actingAs($owner)->get(route('commerce.order.index', ['mine' => 1]))->assertOk()->assertDontSee('Given Golam');
        $this->get(route('commerce.order.index'))->assertOk()->assertSee('Given Golam')->assertSee('Free Farzana')->assertSee('data-mine-link', false);

        // ⓘ খালি = কাউকে নয়
        $this->put(route('commerce.order.assign', $given), ['assigned_to' => ''])->assertSessionHasNoErrors();
        $this->assertNull($given->fresh()->assigned_to);
        $this->assertNull($given->fresh()->assigned_at);
        $this->assertNull($free->fresh()->assigned_to);
    }
}
