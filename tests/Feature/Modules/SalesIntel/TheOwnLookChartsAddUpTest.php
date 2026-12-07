<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Dashboard\SalesIntelBoard;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Services\EntryService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ সেলস ইন্টেলিজেন্সের নিজের রূপের তিন বাড়তি চার্ট — হাতে মেলানো (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec)।
 *
 * দাবি, হাতের হিসাবে:
 *  ১ দিন ধরে সেকেন্ডারি — দিনগুলোর যোগ = মাসের সেকেন্ডারি মোট (46,500 + 3,500 = 50,000); অপেক্ষার আর গত মাসের এন্ট্রি বাদ।
 *  ২ ডিস্ট্রিবিউটর ধরে জোড়া — প্রতিটার প্রাইমারি আর সেকেন্ডারি আলাদা; সেকেন্ডারিতে বড়টা আগে।
 *  ৩ রূপান্তর — সেকেন্ডারি ÷ প্রাইমারি = 50,000 ÷ 80,000 = 63% (62.5 গোল করে), পাতায় একবার।
 */
final class TheOwnLookChartsAddUpTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $sr;

    private Distributor $rahman;

    private Distributor $karim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-15 12:00:00');

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->sr = User::factory()->create();
        $this->sr->companies()->attach($company->id, ['is_active' => true]);
        $this->actingAs($this->owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->rahman = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
        $this->karim = Distributor::query()->create(['code' => 'D-0218', 'name' => 'করিম স্টোর', 'territory_id' => $territory->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_three_extra_charts_add_up_by_hand(): void
    {
        $this->entry($this->rahman, 'secondary', '46500', '2026-12-01', true);
        $this->entry($this->karim, 'secondary', '3500', '2026-12-10', true);
        $this->entry($this->rahman, 'secondary', '1000', '2026-12-02', false);
        $this->entry($this->rahman, 'secondary', '9999', '2026-11-30', true);
        $this->entry($this->rahman, 'primary', '60000', '2026-12-01', true);
        $this->entry($this->karim, 'primary', '20000', '2026-12-05', true);

        $board = app(SalesIntelBoard::class);
        $today = Carbon::today();
        $totals = $board->monthTotals($today);

        $days = $board->daily($today);
        $this->assertCount(15, $days['v'], '⛔ মাসের প্রথম থেকে আজ পর্যন্ত প্রতিটা দিন নেই।');
        $sum = array_reduce($days['v'], fn (string $c, string $v) => bcadd($c, $v, 4), '0');
        $this->assertSame(0, bccomp($sum, $totals['secondary'], 4), "⛔ দিনগুলোর যোগ {$sum}, মাসের সেকেন্ডারি {$totals['secondary']}।");
        $this->assertSame(0, bccomp($sum, '50000', 4), '⛔ হাতের হিসাব 50,000 নয় — অপেক্ষার বা গত মাসের এন্ট্রি ঢুকেছে।');
        $this->assertSame(0, bccomp($days['v'][0], '46500', 4));
        $this->assertSame(0, bccomp($days['v'][9], '3500', 4));

        $pairs = $board->distributorPairs($today);
        $this->assertCount(2, $pairs);
        $this->assertSame([0, 0], [bccomp($pairs[0][1], '60000', 4), bccomp($pairs[0][2], '46500', 4)], '⛔ রহমানের প্রাইমারি/সেকেন্ডারি ভুল।');
        $this->assertSame([0, 0], [bccomp($pairs[1][1], '20000', 4), bccomp($pairs[1][2], '3500', 4)], '⛔ করিমের প্রাইমারি/সেকেন্ডারি ভুল।');

        $this->owner->forceFill(['ui' => 'rose'])->save();
        $html = (string) $this->actingAs($this->owner->fresh())->get(route('module.dashboard', ['module' => 'sales_intel']))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '>63%<'), '⛔ রূপান্তর 50,000 ÷ 80,000 = 63% পাতায় একবার নেই।');
        $this->assertStringContainsString(e(__('sales_intel::dashboard.c_daily')), $html);
        $this->assertStringContainsString(e(__('sales_intel::dashboard.c_pairs')), $html);

        // ⛔ নকল রূপে তিনটার একটাও নয়
        $this->owner->forceFill(['ui' => 'dynamic'])->save();
        $copied = (string) $this->actingAs($this->owner->fresh())->get(route('module.dashboard', ['module' => 'sales_intel']))->assertOk()->getContent();
        $this->assertStringNotContainsString(e(__('sales_intel::dashboard.c_conversion')), $copied);
    }

    private function entry(Distributor $distributor, string $kind, string $gross, string $date, bool $approve): void
    {
        $service = app(EntryService::class);
        $e = $service->submit($service->save(['kind' => $kind, 'mode' => 'value', 'entry_date' => $date, 'distributor_id' => $distributor->id, 'source' => 'sr', 'gross' => $gross], $this->sr), $this->sr);
        if ($approve) {
            $service->decide($e, $this->owner, 'approved');
        }
    }
}
