<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM সপ্তম তালিকা ২ — CRM-এর রিপোর্টগুলো রিপোর্ট সেন্টারে, বাকি সব রিপোর্টের পাশে
 * (মেনুর 'reports' দল; [[ReportCenterController]])।
 */
final class CrmReportsStandInTheReportCenterTest extends TestCase
{
    use RefreshDatabase;

    private const REPORTS = [
        'crm.forecast.index', 'crm.duplicates.index', 'crm.quality.index', 'crm.morning.index', 'crm.cohort.index',
        'crm.speed.index', 'crm.pipeline.inspect', 'crm.revenue.index', 'crm.health.index', 'crm.builder.index',
        'crm.deal_stage.win_loss', 'crm.deal_stage.stuck', 'crm.credit.index',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
    }

    public function test_the_center_lists_every_crm_report_and_each_opens(): void
    {
        $boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $page = $this->actingAs($boss)->get(route('reports.center'))->assertOk();

        foreach (self::REPORTS as $name) {
            $page->assertSee(route($name), false);
            $this->actingAs($boss)->get(route($name))->assertOk();
        }
    }

    public function test_the_crm_menu_keeps_its_work_screens_out_of_the_center(): void
    {
        $boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $this->actingAs($boss)->get(route('reports.center'))->assertOk()
            ->assertDontSee(route('crm.ticket.index'), false)
            ->assertDontSee(route('crm.today.index'), false);
    }
}
