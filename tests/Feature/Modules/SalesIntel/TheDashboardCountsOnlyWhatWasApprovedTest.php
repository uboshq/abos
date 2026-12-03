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
 * সেলস ইন্টেলিজেন্সের জাতীয় ড্যাশবোর্ড — নমুনা v2-এর পর্দা ১ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - কেবল অনুমোদিত এন্ট্রি গোনা হয়; অপেক্ষায় থাকাটা সমস্যা কেন্দ্রে, মোটে নয়।
 * - প্রাইমারি আর সেকেন্ডারি আলাদা — একসাথে যোগ হয় না।
 * - পণ্যের ভাগে মোট টাকার এন্ট্রি "পণ্য ছাড়া" — ভাগগুলোর যোগফল মোট সেকেন্ডারির সমান।
 * - পাতা খোলে; গ্রাফ উপরে, সমস্যা কেন্দ্র সবার নিচে (মালিক, ১ ডিসেম্বর)।
 */
final class TheDashboardCountsOnlyWhatWasApprovedTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $sr;

    private Distributor $distributor;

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
        $this->distributor = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function entry(string $kind, string $gross, string $date, bool $approve): void
    {
        $service = app(EntryService::class);
        $e = $service->submit($service->save(['kind' => $kind, 'mode' => 'value', 'entry_date' => $date, 'distributor_id' => $this->distributor->id, 'source' => 'sr', 'gross' => $gross], $this->sr), $this->sr);
        if ($approve) {
            $service->decide($e, $this->owner, 'approved');
        }
    }

    public function test_only_approved_entries_count_and_kinds_stay_apart(): void
    {
        $this->entry('secondary', '46500', '2026-12-01', true);
        $this->entry('secondary', '1000', '2026-12-02', false);
        $this->entry('primary', '116659.20', '2026-12-01', true);
        $this->entry('secondary', '9999', '2026-11-30', true);

        $totals = app(SalesIntelBoard::class)->monthTotals(Carbon::today());
        $this->assertSame('46500.0000', $totals['secondary'], '⛔ অপেক্ষায় থাকা বা আগের মাসের এন্ট্রি গোনা হল');
        $this->assertSame('116659.2000', $totals['primary']);
        $this->assertSame('0.0000', $totals['collection']);

        $waiting = collect(app(SalesIntelBoard::class)->problems(Carbon::today()))->firstWhere('key', 'waiting');
        $this->assertSame('1', $waiting['count']);
    }

    public function test_the_product_parts_add_up_to_the_secondary_total(): void
    {
        $this->entry('secondary', '46500', '2026-12-01', true);

        $mix = app(SalesIntelBoard::class)->productMix(Carbon::today());
        $sum = array_reduce($mix, fn (string $c, array $p) => bcadd($c, $p[1], 4), '0');

        $this->assertSame('46500.0000', $sum);
        $this->assertSame((string) __('sales_intel::dashboard.without_product'), $mix[0][0]);
    }

    public function test_the_page_opens_with_charts_first_and_problems_last(): void
    {
        $this->entry('secondary', '46500', '2026-12-01', true);

        $html = $this->get(route('module.dashboard', ['module' => 'sales_intel']))->assertOk()->getContent();

        $this->assertStringContainsString('data-si-problems', (string) $html);
        $this->assertLessThan(strpos((string) $html, 'data-si-problems'), strpos((string) $html, 'viz-card'), '⛔ সমস্যা কেন্দ্র গ্রাফের উপরে বসল');
    }
}
