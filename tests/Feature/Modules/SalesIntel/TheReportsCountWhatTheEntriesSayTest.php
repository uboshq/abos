<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Http\Controllers\SalesIntelReportController;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Services\EntryService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * সেলস ইন্টেলিজেন্সের রিপোর্ট — নমুনা v3-এর পর্দা ১২ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - দশটা রিপোর্টই খোলে।
 * - মোট টাকার এন্ট্রি দৈনিক IMS-এ "পণ্য ছাড়া" সারিতে, টাকাসহ।
 * - বিভাগ ধরে রিপোর্টে টেরিটরির টাকা বিভাগে পৌঁছায়; প্রাইমারি আর সেকেন্ডারি আলাদা কলামে।
 * - না-মেলা আদায় গোনা হয় না; অপেক্ষায় থাকা এন্ট্রিও না।
 */
final class TheReportsCountWhatTheEntriesSayTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_reports_open_and_count_only_what_was_approved(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $sr = User::factory()->create();
        $sr->companies()->attach($company->id, ['is_active' => true]);
        $this->actingAs($owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $d = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);

        $service = app(EntryService::class);
        $entry = fn (array $x, bool $approve = true) => tap($service->submit($service->save($x + ['mode' => 'value', 'entry_date' => '2026-12-01', 'distributor_id' => $d->id, 'source' => 'sr'], $sr), $sr),
            fn ($e) => $approve ? $service->decide($e, $owner, 'approved') : null);

        $entry(['kind' => 'secondary', 'gross' => '46500']);
        $entry(['kind' => 'primary', 'gross' => '119040', 'discount' => '2380.80']);
        $entry(['kind' => 'secondary', 'gross' => '999'], approve: false);
        $entry(['kind' => 'collection', 'gross' => '40000', 'method' => 'bank']);   // অনুমোদিত, কিন্তু ব্যাংকে মেলেনি

        foreach (array_keys(SalesIntelReportController::SLUGS) as $slug) {
            $this->get(route('sales_intel.report.show', ['slug' => $slug, 'from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk();
        }

        $reports = app(ReportEngine::class);
        $f = ['from' => '2026-12-01', 'to' => '2026-12-31'];

        $ims = $reports->run('sales_intel.daily_ims', $f, 1, 1000)->rows;
        $this->assertCount(1, $ims, '⛔ অপেক্ষায় থাকা এন্ট্রি রিপোর্টে এল');
        $this->assertSame((string) __('sales_intel::dashboard.without_product'), (string) ((array) $ims[0])['product_name']);

        $national = (array) $reports->run('sales_intel.by_division', $f, 1, 1000)->rows[0];
        $this->assertSame('ঢাকা', $national['unit_name']);
        $this->assertSame(46500.0, (float) $national['secondary_total']);
        $this->assertSame(116659.2, (float) $national['primary_total']);
        $this->assertSame(0.0, (float) $national['collection_total'], '⛔ ব্যাংকে না মেলা আদায় গোনা হল');
    }
}
