<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TargetPlan;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\ForecastBoard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ পূর্বাভাস — নমুনা v4-এর পর্দা ১৭ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * হাতে মেলানো — নমুনার অঙ্কই (ডিসেম্বর ২০২৬, ৫ দিন পেরিয়েছে, ৩১ দিনের মাস):
 *   মিরপুর   ২,৪০,০০০ ÷ ৫ × ৩১ = ১৪,৮৮,০০০; গড় ৪৫,৩০,০০০ ÷ ৩ = ১৫,১০,০০০; লক্ষ্য ১৬,০০,০০০ → ৯৩.০%
 *   উত্তরা   ২,১০,০০০ → ১৩,০২,০০০; গড় ১২,৯০,০০০; লক্ষ্য ১৪,০০,০০০ → ৯৩.০%
 *   ধানমন্ডি ১,৩০,০০০ → ৮,০৬,০০০;  গড় ৯,২০,০০০;  লক্ষ্য ১০,০০,০০০ → ৮০.৬%
 *   মোট      ৫,৮০,০০০ → ৩৫,৯৬,০০০; গড় ৩৭,২০,০০০; লক্ষ্য ৪০,০০,০০০ → ৮৯.৯%, ৪,০৪,০০০ কম পড়বে
 */
final class TheForecastIsTwoPlainSumsBesideTheTargetTest extends TestCase
{
    use RefreshDatabase;

    private GeoUnit $dhaka;

    /** @var array<string, array{area: GeoUnit, distributor: Distributor, sr: TeamMember}> */
    private array $areas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-05 11:00:00');

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->dhaka = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $this->dhaka->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $plan = TargetPlan::query()->forceCreate(['year' => 2026, 'version' => 1, 'status' => 'approved']);

        foreach ([['MIR', 'মিরপুর', '240000', '4530000', '1600000'], ['UTT', 'উত্তরা', '210000', '3870000', '1400000'], ['DHN', 'ধানমন্ডি', '130000', '2760000', '1000000']] as [$code, $name, $dec, $before, $target]) {
            $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => $code, 'name_bn' => $name]);
            $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => $code.'-1', 'name_bn' => $name.'-১']);
            $d = Distributor::query()->create(['code' => 'D-'.$code, 'name' => $name.' ডিস্ট্রি.', 'territory_id' => $territory->id]);
            $sr = TeamMember::query()->create(['code' => 'SR-'.$code, 'name' => 'SR '.$name, 'position' => 'sr', 'geo_unit_id' => $territory->id]);
            $this->areas[$code] = ['area' => $area, 'distributor' => $d, 'sr' => $sr];

            // ⓘ ডিসেম্বর ১–৫, দুই ভাগে
            $this->book($d, 'secondary', '2026-12-01', bcsub($dec, '10000', 4));
            $this->book($d, 'secondary', '2026-12-05', '10000');
            // ⓘ সেপ্টেম্বর–নভেম্বর, তিন মাসে
            $this->book($d, 'secondary', '2026-09-01', bcsub($before, '20000', 4));
            $this->book($d, 'secondary', '2026-10-15', '10000');
            $this->book($d, 'secondary', '2026-11-30', '10000');
            $plan->targets()->create(['month' => 12, 'kind' => 'secondary', 'sr_member_id' => $sr->id, 'amount' => $target]);
        }

        // ⛔ গোনা নয়: আগস্ট (তিন মাসের বাইরে), খসড়া, বাতিল, ডিসেম্বরের প্রাইমারি সেকেন্ডারির ঘরে
        $m = $this->areas['MIR']['distributor'];
        $this->book($m, 'secondary', '2026-08-31', '999999');
        $this->book($m, 'secondary', '2026-12-02', '55555', 'draft');
        $this->book($m, 'secondary', '2026-12-03', '44444', 'rejected');
        $this->book($m, 'primary', '2026-12-02', '300000');
        $plan->targets()->create(['month' => 12, 'kind' => 'lifting', 'distributor_id' => $m->id, 'amount' => '1000000']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_areas_and_the_total_match_the_sample_by_hand(): void
    {
        $r = app(ForecastBoard::class)->build('secondary', 'area');
        $rows = collect($r['rows'])->keyBy('name');

        $this->assertSame([5, 31], [$r['days_passed'], $r['days_in_month']]);
        foreach ([['মিরপুর', '240000', '1488000', '1510000', '1600000', '93.0'], ['উত্তরা', '210000', '1302000', '1290000', '1400000', '93.0'], ['ধানমন্ডি', '130000', '806000', '920000', '1000000', '80.6']] as [$name, $soFar, $pace, $avg, $target, $pct]) {
            $row = $rows[$name];
            $this->assertSame(0, bccomp($row['so_far'], $soFar, 4), "⛔ {$name} এ পর্যন্ত {$row['so_far']} (খসড়া/বাতিল/প্রাইমারি ঢুকেছে?)");
            $this->assertSame(0, bccomp($row['pace'], $pace, 4), "⛔ {$name} গতি {$row['pace']}");
            $this->assertSame(0, bccomp($row['average'], $avg, 4), "⛔ {$name} গড় {$row['average']} (আগস্ট ঢুকেছে?)");
            $this->assertSame(0, bccomp((string) $row['target'], $target, 4));
            $this->assertSame($pct, Money::round((string) $row['percent'], 1));
        }

        $t = $r['total'];
        $this->assertSame(0, bccomp($t['so_far'], '580000', 4));
        $this->assertSame(0, bccomp($t['pace'], '3596000', 4));
        $this->assertSame(0, bccomp($t['average'], '3720000', 4));
        $this->assertSame(0, bccomp((string) $t['target'], '4000000', 4));
        $this->assertSame('89.9', Money::round((string) $t['percent'], 1));
        $this->assertSame(0, bccomp((string) $t['short'], '404000', 4), '⛔ "কম পড়বে" লক্ষ্য − গতি নয়।');
    }

    public function test_a_higher_level_adds_up_the_same_and_the_parent_filter_narrows(): void
    {
        $region = app(ForecastBoard::class)->build('secondary', 'region');
        $this->assertCount(1, $region['rows']);
        $this->assertSame(0, bccomp($region['rows'][0]['pace'], '3596000', 4), '⛔ উপরের তলার যোগ নিচের তলার যোগের সমান নয়।');

        $narrow = app(ForecastBoard::class)->build('secondary', 'territory', $this->areas['MIR']['area']->id);
        $this->assertSame(['মিরপুর-১'], array_column($narrow['rows'], 'name'));
        $this->assertSame(0, bccomp($narrow['total']['target'], '1600000', 4), '⛔ ছাঁকনির বাইরের লক্ষ্য মোটে ঢুকেছে।');
    }

    public function test_primary_uses_lifting_targets_and_collection_has_none_and_counts_only_bank_matched(): void
    {
        $p = app(ForecastBoard::class)->build('primary', 'area');
        $this->assertSame(0, bccomp($p['total']['so_far'], '300000', 4));
        $this->assertSame(0, bccomp((string) $p['total']['target'], '1000000', 4), '⛔ প্রাইমারির লক্ষ্য লিফটিং-লক্ষ্য থেকে নয়।');

        $d = $this->areas['UTT']['distributor'];
        $this->book($d, 'collection', '2026-12-02', '50000', match: 'matched');
        $this->book($d, 'collection', '2026-12-03', '9000', match: 'claimed');
        $c = app(ForecastBoard::class)->build('collection', 'area');
        $this->assertSame(0, bccomp($c['total']['so_far'], '50000', 4), '⛔ ব্যাংকে না-মেলা আদায় গোনা হলো।');
        $this->assertNull($c['total']['target']);
        $this->assertNull($c['total']['percent']);
    }

    public function test_the_screen_shows_it_and_the_so_far_cell_opens_entries_that_add_up(): void
    {
        $page = $this->get(route('sales_intel.forecast.index'))->assertOk()
            ->assertSee('৳35,96,000.00')->assertSee('89.9%')->assertSee('৳14,88,000.00')->assertSee('5,80,000 ÷ 5 × 31');

        $url = route('sales_intel.report.show', ['slug' => 'entries', 'si_kind' => 'secondary', 'from' => '2026-12-01', 'to' => '2026-12-05', 'si_geo_id' => $this->areas['MIR']['area']->id]);
        $page->assertSee(e($url), false);
        $listed = Money::sumOf($this->get($url)->assertOk()->viewData('result')->rows, fn ($r) => (string) ((array) $r)['amount']);
        $this->assertSame(0, bccomp($listed, '240000', 4), "⛔ মিরপুরের এ পর্যন্ত ২,৪০,০০০, খোলা তালিকার মোট {$listed}");

        $this->get(route('sales_intel.forecast.index', ['tab' => 'collection', 'level' => 'territory', 'under' => $this->dhaka->id]))->assertOk();
        $this->get(route('sales_intel.forecast.index', ['level' => 'nonsense', 'under' => 999999]))->assertOk();
    }

    private function book(Distributor $d, string $kind, string $date, string $amount, string $status = 'approved', ?string $match = null): Entry
    {
        $e = new Entry(['kind' => $kind, 'mode' => 'value', 'entry_date' => $date, 'distributor_id' => $d->id, 'source' => 'office']);
        $e->forceFill(['status' => $status, 'gross_amount' => $amount, 'net_amount' => $amount, 'match_status' => $match])->save();

        return $e;
    }
}
