<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Module\ModuleRegistry;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Pos\Reports\RetailReportCatalogue;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ রিটেইল রিপোর্ট — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২, পর্দা ৫: "পৃথিবীতে যত টাইপের রিপোর্ট আছে সব")।
 * ⛔ যা খোলে না তা লিংক নয়: তৈরি রিপোর্ট ব্যবহারকারীর নিজের মেনু থেকে মেলে; "আসছে" কেবল মালিকের চোখে।
 */
class TheRetailReportsListEveryShopReportTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    /** @param list<string> $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    /** ⛔ তালিকার প্রতিটা তৈরি সারি সত্যিকারের রিপোর্ট — রুট আছে, আর কোনো মডিউলের মেনুতে ঠিক ঐ slug-এ বসানো */
    public function test_every_built_row_is_a_real_report_of_some_modules_menu(): void
    {
        $known = [];
        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu as $rows) {
                foreach ($rows as $row) {
                    $known[$row['route'].'|'.($row['route_params']['slug'] ?? '')] = true;
                }
            }
            foreach ($module->reportLists as $list) {
                foreach (array_keys($list['slugs']) as $slug) {
                    $known[$list['route'].'|'.$slug] = true;
                }
            }
        }
        $known['reports.center|'] = true;

        $missing = [];
        foreach (RetailReportCatalogue::GROUPS as $group => $rows) {
            foreach ($rows as $row) {
                $this->assertArrayNotHasKey('plan', $row, "⛔ {$group}: \"আসছে\" সারি — তৈরি করো বা তুলে দাও (মালিক, ৩১ ডিসেম্বর ২০২৬)");
                $key = $row[0].'|'.($row[1] ?? '');
                if (! Route::has($row[0]) || ! isset($known[$key])) {
                    $missing[] = "{$group}: {$key}";
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_a_sales_clerk_sees_only_the_sales_reports_they_may_open(): void
    {
        $html = (string) $this->actingAs($this->person(['pos.view', 'sales.report']))->get(route('pos.reports'))->assertOk()->getContent();

        $this->assertStringContainsString('data-report-group="sales"', $html);
        $this->assertStringNotContainsString('data-report-group="stock"', $html);
        $this->assertStringContainsString(route('sales.report.show', ['slug' => 'by-product']), $html);
    }

    /** ⭐ মালিক, ৩১ ডিসেম্বর ২০২৬: "লাইভে কোনো পর্দা এখনো কামিং সুন কিনা" — মালিকের পাতায় প্রতিটা সারি লিংক, আর লিংকটা সত্যিই খোলে */
    public function test_the_owner_finds_nothing_coming_and_every_row_opens(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $owner->givePermissionTo(Permission::findOrCreate('pos.view', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $html = (string) $this->actingAs($owner->fresh())->get(route('pos.reports'))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-report-planned', $html);
        foreach (['by-hour', 'by-category', 'weekday-hour', 'bill-profit', 'cashier-profit', 'price-change-effect', 'exchange-buyback', 'customers-rfm'] as $slug) {
            $this->assertStringContainsString(route('sales.report.show', ['slug' => $slug]), $html, "⛔ {$slug} মালিকের তালিকায় নেই");
        }

        preg_match_all('/<a href="([^"]+)" data-report-link/', $html, $links);
        $this->assertGreaterThan(50, count($links[1]));
        foreach (array_unique($links[1]) as $url) {
            $this->get(html_entity_decode($url))->assertOk();
        }
    }

    public function test_the_search_keeps_only_matching_reports(): void
    {
        $person = $this->person(['pos.view', 'sales.report', 'inventory.report']);
        $label = __('inventory::menu.stock_value');

        $html = (string) $this->actingAs($person)->get(route('pos.reports', ['q' => $label]))->assertOk()->getContent();

        $this->assertStringContainsString(e($label), $html);
        $this->assertStringNotContainsString('data-report-group="sales"', $html);
    }
}
