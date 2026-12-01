<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TeamMember;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * রুট আর দোকানের পর্দা — সেলস ইন্টেলিজেন্স ধাপ ২ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - দোকান বসে কেবল নিজের ডিস্ট্রিবিউটরের রুটে — অন্যের রুটে নয়।
 * - রুটের SR কেবল "sr" পদের মানুষ — AM বা অন্য পদ নয়।
 * - দুটো তালিকাই খোলে আর নাম দেখায়; রুটের দোকান-সংখ্যা দোকানের ছাঁকা তালিকায় নামে।
 */
final class AnOutletSitsOnItsOwnDistributorsRouteTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $rahman;

    private Distributor $madina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->rahman = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
        $this->madina = Distributor::query()->create(['code' => 'D-0108', 'name' => 'নিউ মদিনা স্টোর', 'territory_id' => $territory->id]);
    }

    public function test_an_outlet_on_another_distributors_route_is_refused(): void
    {
        $madinaRoute = SalesRoute::query()->create(['distributor_id' => $this->madina->id, 'code' => 'R-M1', 'name' => 'মদিনার রুট']);

        $this->post(route('sales_intel.outlets.store'), [
            'code' => 'O-1', 'name' => 'মায়ের দোয়া স্টোর', 'kind' => 'grocery',
            'distributor_id' => $this->rahman->id, 'route_id' => $madinaRoute->id,
        ])->assertSessionHasErrors('route_id');

        $this->assertSame(0, Outlet::query()->count(), '⛔ দোকান অন্য ডিস্ট্রিবিউটরের রুটে বসে গেল');

        $rahmanRoute = SalesRoute::query()->create(['distributor_id' => $this->rahman->id, 'code' => 'R-R1', 'name' => 'রহমানের রুট', 'weekday' => 2]);
        $this->post(route('sales_intel.outlets.store'), [
            'code' => 'O-1', 'name' => 'মায়ের দোয়া স্টোর', 'kind' => 'grocery',
            'distributor_id' => $this->rahman->id, 'route_id' => $rahmanRoute->id, 'route_sequence' => '3', 'is_active' => '1',
        ])->assertRedirect(route('sales_intel.outlets.index'));

        $this->assertSame($rahmanRoute->id, Outlet::query()->value('route_id'));
    }

    public function test_only_an_sr_is_named_on_a_route(): void
    {
        $am = TeamMember::query()->create(['code' => 'AM-01', 'name' => 'করিম', 'position' => 'am']);
        $sr = TeamMember::query()->create(['code' => 'SR-0142', 'name' => 'রফিকুল ইসলাম', 'position' => 'sr', 'reports_to_id' => $am->id]);

        $this->post(route('sales_intel.routes.store'), ['code' => 'R-1', 'name' => 'X', 'distributor_id' => $this->rahman->id, 'sr_member_id' => $am->id])
            ->assertSessionHasErrors('sr_member_id');

        $this->post(route('sales_intel.routes.store'), ['code' => 'R-1', 'name' => 'মিরপুর-২ · মঙ্গলবার', 'distributor_id' => $this->rahman->id, 'sr_member_id' => $sr->id, 'weekday' => '2', 'is_active' => '1'])
            ->assertRedirect(route('sales_intel.routes.index'));

        $this->assertSame($sr->id, SalesRoute::query()->value('sr_member_id'));
    }

    public function test_both_lists_open(): void
    {
        $route = SalesRoute::query()->create(['distributor_id' => $this->rahman->id, 'code' => 'R-R1', 'name' => 'রহমানের রুট', 'weekday' => 2]);
        Outlet::query()->create(['code' => 'O-1', 'name' => 'মায়ের দোয়া স্টোর', 'distributor_id' => $this->rahman->id, 'route_id' => $route->id]);

        $this->get(route('sales_intel.routes.index'))->assertOk()->assertSee('রহমানের রুট')->assertSee('মঙ্গলবার');
        $this->get(route('sales_intel.outlets.index'))->assertOk()->assertSee('মায়ের দোয়া স্টোর')->assertSee('মুদি');
        $this->get(route('sales_intel.routes.edit', $route))->assertOk()->assertSee('R-R1');
    }
}
