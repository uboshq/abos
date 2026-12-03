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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * সেলস ইন্টেলিজেন্সের মাস্টার তালিকা — ধাপ ২ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - এলাকার গাছে স্তর লাফানো যায় না (টেরিটরির বাবা এলাকা, বিভাগের বাবা নেই)।
 * - বিক্রয় দলে উপরওয়ালা কড়াভাবে উঁচু ধাপের; DSM আর DDSM একই ধাপ, তাই একে অপরের উপরওয়ালা নয়।
 * - যে টেরিটরিতে ডিস্ট্রিবিউটর আছে, যে ডিস্ট্রিবিউটরের দোকান আছে — ডাটাবেস নিজেই মুছতে দেয় না।
 * - সব তালিকা কোম্পানিতে বাঁধা: অন্য কোম্পানির ঘর দেখা যায় না।
 * - এন্ট্রির সুইচগুলোর ডিফল্ট: পণ্য ধরে বাধ্যতামূলক নয় (প্রাইমারি আর সেকেন্ডারি আলাদা)।
 */
final class TheDistributorReportHasABookNowTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_area_tree_never_skips_a_level(): void
    {
        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);

        $this->assertTrue(GeoUnit::canBeChildOf('division', null));
        $this->assertTrue(GeoUnit::canBeChildOf('region', $division));
        $this->assertTrue(GeoUnit::canBeChildOf('area', $region));
        $this->assertFalse(GeoUnit::canBeChildOf('territory', $region), '⛔ টেরিটরি সোজা অঞ্চলের নিচে — এলাকার স্তর লাফাল');
        $this->assertFalse(GeoUnit::canBeChildOf('region', null), '⛔ অঞ্চল বাবা ছাড়া — গাছ ভাঙল');
        $this->assertFalse(GeoUnit::canBeChildOf('division', $division), '⛔ বিভাগের নিচে বিভাগ');
        $this->assertFalse(GeoUnit::canBeChildOf('upazila', $region), '⛔ অজানা স্তর গ্রহণ হল');
    }

    public function test_a_boss_is_always_a_step_above(): void
    {
        $am = new TeamMember(['position' => 'am']);
        $dsm = new TeamMember(['position' => 'dsm']);

        $this->assertTrue(TeamMember::mayReportTo('sr', $am));
        $this->assertTrue(TeamMember::mayReportTo('ceo', null));
        $this->assertFalse(TeamMember::mayReportTo('am', $am), '⛔ AM-এর উপরওয়ালা AM');
        $this->assertFalse(TeamMember::mayReportTo('rsm', $am), '⛔ RSM একজন AM-এর অধীনে');
        $this->assertFalse(TeamMember::mayReportTo('ddsm', $dsm), '⛔ DDSM আর DSM একই ধাপ — একজন আরেকজনের উপরওয়ালা নন');
        $this->assertFalse(TeamMember::mayReportTo('boss', $dsm), '⛔ অজানা পদ গ্রহণ হল');
    }

    public function test_a_territory_with_a_distributor_and_a_distributor_with_shops_cannot_be_deleted(): void
    {
        [$territory, $distributor] = $this->aDistributor();
        $route = SalesRoute::query()->create(['distributor_id' => $distributor->id, 'code' => 'R-01', 'name' => 'মিরপুর-২ · মঙ্গলবার', 'weekday' => 2]);
        Outlet::query()->create(['code' => 'O-0001', 'name' => 'মায়ের দোয়া স্টোর', 'distributor_id' => $distributor->id, 'route_id' => $route->id, 'route_sequence' => 1]);

        foreach (['si_geo_units' => $territory->id, 'si_distributors' => $distributor->id] as $table => $id) {
            try {
                \DB::table($table)->where('id', $id)->delete();
                $this->fail("⛔ {$table} #{$id} মুছে গেল — নিচে যা ছিল তা অনাথ হল");
            } catch (QueryException) {
                $this->assertDatabaseHas($table, ['id' => $id]);
            }
        }

        $this->assertSame(1, $distributor->outlets()->count());
        $this->assertSame('মায়ের দোয়া স্টোর', $route->outlets()->value('name'));
    }

    public function test_a_credit_limit_left_blank_is_not_a_zero_limit(): void
    {
        [, $distributor] = $this->aDistributor();

        $this->assertNull($distributor->fresh()?->credit_limit, '⛔ খালি সীমা শূন্য হয়ে গেল — "এক টাকাও বাকি নয়" মানে দাঁড়াল');

        $distributor->update(['credit_limit' => '500000']);
        $this->assertSame('500000.0000', $distributor->fresh()?->credit_limit);
    }

    public function test_another_company_sees_none_of_these_lists(): void
    {
        $this->aDistributor();
        $other = Company::query()->where('id', '!=', $this->company->id)->firstOrFail();

        CompanyContext::set($other->id, $other->defaultBranch()?->id);

        $this->assertSame(0, GeoUnit::query()->count(), '⛔ অন্য কোম্পানির এলাকা দেখা গেল');
        $this->assertSame(0, Distributor::query()->count(), '⛔ অন্য কোম্পানির ডিস্ট্রিবিউটর দেখা গেল');
    }

    public function test_the_entry_switches_start_off_and_are_separate(): void
    {
        $settings = app(\App\Core\Services\SettingsService::class);

        $this->assertFalse((bool) $settings->get('sales_intel.primary_product_required'), '⛔ প্রাইমারিতে পণ্য ধরে শুরু থেকেই বাধ্যতামূলক');
        $this->assertFalse((bool) $settings->get('sales_intel.secondary_product_required'), '⛔ সেকেন্ডারিতে পণ্য ধরে শুরু থেকেই বাধ্যতামূলক');
        $this->assertTrue((bool) $settings->get('sales_intel.free_goods_separate'));
        $this->assertSame('22:00', (string) $settings->get('sales_intel.entry_deadline'));
    }

    /** @return array{0: GeoUnit, 1: Distributor} */
    private function aDistributor(): array
    {
        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $distributor = Distributor::query()->create(['code' => 'D-0217', 'name' => 'মেসার্স রহমান ট্রেডার্স', 'territory_id' => $territory->id]);

        return [$territory, $distributor];
    }
}
