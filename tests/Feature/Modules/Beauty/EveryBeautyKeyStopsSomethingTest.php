<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ বিউটির প্রতিটা চাবি কিছু আটকায় (Mac run bw1-এর লাল #36, EveryRightWeHandOutStopsSomethingTest; CO, ১৯ ডিসেম্বর ২০২৬):
 * - beauty.appointment.override — পেছনের সময়ে বুকিং (একক আর দলের) এই চাবি ছাড়া ৪০৩;
 * - beauty.package.view / beauty.membership.view — গ্রাহকের পাতায় প্যাকেজ/সদস্যপদ এই চাবি ছাড়া দেখা যায় না;
 * - কাজহীন চাবিগুলো (dashboard, tip.view, freeze, cancel, transfer, refund) ঘোষণা থেকে উঠে গেছে — ভূমিকার পর্দায় মিথ্যা টিক নেই।
 */
final class EveryBeautyKeyStopsSomethingTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);
    }

    /** @param list<string> $keys */
    private function clerk(array $keys): User
    {
        $company = (int) CompanyContext::id();
        $user = User::factory()->create(['current_company_id' => $company]);
        $user->companies()->attach($company, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);

        return $user;
    }

    public function test_a_booking_in_the_past_needs_the_override_key(): void
    {
        $product = Product::query()->create(['code' => 'BW-CUT-KEY', 'name_en' => 'Cut KEY', 'is_service' => true, 'sale_price' => '500',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $service = Service::query()->forceCreate(['company_id' => CompanyContext::id(), 'code' => 'CUT-KEY', 'name_en' => 'Cut KEY',
            'duration_min' => 30, 'price' => '500', 'product_id' => $product->id]);
        $past = ['service_id' => $service->id, 'starts_at' => CarbonImmutable::now()->subDay()->setTime(11, 0)->toIso8601String(), 'form_key' => 'key-past-1'];

        $desk = $this->clerk(['beauty.view', 'beauty.appointment.create']);
        $this->actingAs($desk)->post(route('beauty.booking.store'), $past)->assertForbidden();

        $manager = $this->clerk(['beauty.view', 'beauty.appointment.create', 'beauty.appointment.override']);
        $this->assertNotSame(403, $this->actingAs($manager)->post(route('beauty.booking.store'), [...$past, 'form_key' => 'key-past-2'])->status(),
            'with the key the rule may be broken');

        $group = ['group_name' => 'Old party KEY', 'phone' => '01719000771', 'date' => CarbonImmutable::now()->subDay()->toDateString(), 'time' => '11:00',
            'mode' => 'together', 'form_key' => 'key-group-1', 'guests' => [['guest_name' => 'A', 'service_id' => $service->id], ['guest_name' => 'B', 'service_id' => $service->id]]]; // ⓘ দল মানে অন্তত দুজন
        $this->actingAs($desk)->post(route('beauty.group.store'), $group)->assertForbidden();
    }

    public function test_packages_and_memberships_on_the_guest_page_need_their_view_keys(): void
    {
        $guest = Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), '01719000772', 'Key Guest', $this->branch));
        $plan = PackagePlan::query()->forceCreate(['company_id' => CompanyContext::id(), 'name_en' => 'Five cuts KEY', 'price' => '2000', 'lines' => json_encode([])]);
        Package::query()->forceCreate(['company_id' => CompanyContext::id(), 'plan_id' => $plan->id, 'customer_id' => $guest->id, 'sold_branch_id' => $this->branch,
            'price' => '2000', 'released' => '0', 'units_total' => 5, 'units_left' => 5, 'lines' => json_encode([]),
            'starts_on' => CarbonImmutable::today()->toDateString(), 'state' => 'active']);
        $club = MembershipPlan::query()->forceCreate(['company_id' => CompanyContext::id(), 'name_en' => 'Gold KEY', 'period' => 'month', 'price' => '1000']);
        Membership::query()->forceCreate(['company_id' => CompanyContext::id(), 'plan_id' => $club->id, 'customer_id' => $guest->id, 'sold_branch_id' => $this->branch,
            'price' => '1000', 'released' => '0', 'starts_on' => CarbonImmutable::today()->toDateString(),
            'ends_on' => CarbonImmutable::today()->addMonth()->toDateString(), 'state' => 'active']);

        $page = route('beauty.customer.show', $guest);

        $this->actingAs($this->clerk(['beauty.view']))->get($page)->assertOk()
            ->assertDontSee('data-guest-holding="package"', false)->assertDontSee('data-guest-holding="membership"', false);

        $this->actingAs($this->clerk(['beauty.view', 'beauty.package.view']))->get($page)->assertOk()
            ->assertSee('data-guest-holding="package"', false)->assertDontSee('data-guest-holding="membership"', false);

        $this->actingAs($this->clerk(['beauty.view', 'beauty.membership.view']))->get($page)->assertOk()
            ->assertSee('data-guest-holding="membership"', false)->assertDontSee('data-guest-holding="package"', false);
    }

    public function test_the_idle_keys_are_gone_from_the_declaration_and_every_role(): void
    {
        $module = require app_path('Modules/Beauty/module.php');
        $given = array_merge($module['permissions'], ...array_values($module['role_templates'] ?? []));

        foreach (['beauty.dashboard', 'beauty.tip.view', 'beauty.membership.freeze', 'beauty.membership.cancel', 'beauty.package.transfer', 'beauty.package.refund'] as $idle) {
            $this->assertNotContains($idle, $given, "{$idle} guards nothing — it must not be handed out");
        }
    }
}
