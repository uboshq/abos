<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Module\ModuleRegistry;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মডিউলের "রিপোর্ট" — কেবল সেই মডিউলের রিপোর্ট, ভাগ করে, খোঁজা যায় (মালিক, ২৪ ডিসেম্বর ২০২৬)।
 *
 * মালিকের কথা: *"সব মডিউলের রিপোর্ট একসাথে দেখাইলে খুঁজতে পাওয়াটাই অসুবিধা … সেলস মডিউলে … রিপোর্ট নামে একটা মেনু থাকবে …
 * ক্লিক করলে তার এখানে কী কী রিপোর্ট আছে এগুলো সবগুলো ওপেন হবে … এবং এই রিপোর্টগুলো থেকে সার্চ করে বাছা যায়"*।
 * ⛔ আগে মেনুর সারি `?module=sales` পাঠাত, আর [[ReportCenterController]] সেটা পড়তই না — সেলস থেকেও সব মডিউলের রিপোর্ট।
 * ⓘ পথ ক: মেনুর পাশের প্যানেল (`panel=1`), জাভাস্ক্রিপ্ট না চললে একই তালিকার পুরো পাতা।
 */
final class EachModuleOpensOnlyItsOwnReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    /** ⛔ সেলসের "রিপোর্ট" — সেলসের রিপোর্ট আছে, ক্রয়ের নেই; আর সেগুলো ভাগে ভাগে */
    public function test_the_sales_reports_page_shows_only_sales_reports_in_groups(): void
    {
        $page = $this->get(route('reports.center', ['module' => 'sales']))->assertOk();

        $page->assertSee(e(route('sales.report.show', 'by-customer')), false)
            ->assertSee(e(route('sales.report.show', 'monthly')), false)
            ->assertDontSee(e(route('purchase.report.show', 'analysis')), false)
            ->assertDontSee('data-map-section="purchase"', false)
            ->assertSee(e(__('report_center.module_title', ['module' => app(ModuleRegistry::class)->get('sales')?->label()])), false);

        foreach (['sales.sales', 'sales.customers', 'sales.products', 'sales.team', 'sales.orders'] as $group) {
            $page->assertSee('data-map-section="'.$group.'"', false);
        }

        $page->assertSee('data-report-finder', false);
    }

    /** ⓘ সব মডিউলের পাতা আগের মতোই — সব মডিউল, আর প্রতিটা মডিউলে যাওয়ার চিপ */
    public function test_the_center_without_a_module_still_shows_every_module_with_chips(): void
    {
        $this->get(route('reports.center'))->assertOk()
            ->assertSee(e(route('sales.report.show', 'by-customer')), false)
            ->assertSee(e(route('purchase.report.show', 'analysis')), false)
            ->assertSee('data-report-module="sales"', false)
            ->assertSee('data-report-module="purchase"', false)
            ->assertSee('data-report-finder', false);

        // ⓘ অচেনা মডিউল — খালি পাতা নয়, পুরো সেন্টার
        $this->get(route('reports.center', ['module' => 'no-such-module']))->assertOk()
            ->assertSee(e(route('purchase.report.show', 'analysis')), false);
    }

    /** ⭐ পাশের প্যানেল — কেবল টুকরো (গোটা পাতা নয়), একই ছাঁকা তালিকা, খোঁজার ঘরসহ */
    public function test_the_side_panel_is_a_fragment_with_only_that_modules_reports(): void
    {
        $body = (string) $this->get(route('reports.center', ['module' => 'sales', 'panel' => 1]))->assertOk()->getContent();

        $this->assertStringStartsWith('<dialog data-report-panel', ltrim($body));
        $this->assertStringNotContainsString('<html', $body, '⛔ প্যানেলে গোটা পাতা এসেছে।');
        $this->assertStringContainsString(e(route('sales.report.show', 'by-customer')), $body);
        $this->assertStringNotContainsString(e(route('purchase.report.show', 'analysis')), $body);
        $this->assertStringContainsString('data-report-finder', $body);
        $this->assertStringContainsString(e(route('reports.center', ['module' => 'sales'])), $body, '⛔ "পুরো পাতায়" লিংক নেই।');
    }

    /** ⛔ সেলস, হিসাব, মজুদ আর ক্রয়ের প্রতিটা রিপোর্ট-সারির একটা ভাগ আছে, আর ভাগের নাম দুই ভাষাতেই লেখা (২৪ ডিসেম্বর ২০২৬) */
    public function test_every_sales_report_row_names_a_group_with_a_label(): void
    {
        $rows = [];
        foreach (['sales', 'accounts', 'inventory', 'purchase'] as $code) {
            $own = app(ModuleRegistry::class)->get($code)?->menu['reports'] ?? [];
            $this->assertNotSame([], $own, "⛔ {$code}-এর রিপোর্ট-সারি নেই।");
            $rows = [...$rows, ...$own];
        }

        foreach ($rows as $row) {
            if ($row['route'] === 'reports.center') {
                continue;
            }

            $group = $row['report_group'] ?? null;
            $this->assertIsString($group, "⛔ '{$row['label']}' কোনো ভাগে নেই — মডিউলের পাতায় আলাদা পড়ে থাকবে।");

            foreach (['bn', 'en'] as $locale) {
                $key = 'report_center.groups.'.$group;
                $this->assertNotSame($key, __($key, [], $locale), "⛔ ভাগ '{$group}'-এর {$locale} নাম নেই।");
            }
        }
    }

    /** ⭐ মেনুতে সারিটার নাম কেবল "রিপোর্ট" — "সব রিপোর্ট" নয়, কারণ এখন এটা কেবল নিজের মডিউলের */
    public function test_each_modules_menu_row_is_called_reports(): void
    {
        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu['reports'] ?? [] as $row) {
                if ($row['route'] !== 'reports.center') {
                    continue;
                }

                $this->assertSame('রিপোর্ট', __($row['label'], [], 'bn'), "⛔ {$module->code}-এর মেনুর সারি।");
                $this->assertSame(['module' => $module->code], $row['route_params'] ?? null, "⛔ {$module->code}-এর সারি নিজের মডিউল বলে না।");
            }
        }
    }
}
