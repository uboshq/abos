<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\SavedReport;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Services\OpportunityService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৬ — নিজের রিপোর্ট ([[ReportBuilder]], [[ReportBuilderController]])।
 *
 * ⓘ যা ধরে: ধাপ ধরে ভাগে গুনতি আর মূল্যের যোগ ঠিক, ধাপের নাম দেখায়; ভাগ ছাড়া সারি আর মোট; সাদা তালিকার বাইরের ঘর ফেরে;
 *   রাখা রিপোর্ট খোলে একই ঠিকানায়; অন্যের নিজের রিপোর্ট দেখা যায় না, ভাগ করা যায়; ফল চালানোর মানুষের দেয়ালে —
 *   কেবল-নিজের-ডিল দেখা কর্মী মালিকের ডিল গোনেন না।
 */
final class AManagerBuildsTheirOwnReportTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->boss);
        app(OpportunityService::class)->ensureStages();

        foreach ([['PROS', '1000'], ['PROS', '2500'], ['NEGO', '4000']] as [$stage, $value]) {
            $this->post(route('sales.opportunity.store'), [
                'title' => 'Deal '.$value, 'customer_id' => (int) Customer::query()->value('id'),
                'stage_id' => OpportunityStage::query()->where('code', $stage)->value('id'),
                'lines' => [['product_id' => (int) Product::query()->value('id'), 'qty' => '1', 'value' => $value]],
            ])->assertSessionHasNoErrors();
        }
    }

    public function test_deals_grouped_by_stage_count_and_sum_right(): void
    {
        $this->get(route('crm.builder.index', ['object' => 'deals', 'group' => 'stage_id', 'measure' => 'sum']))->assertOk()
            ->assertSee('data-builder-result', false)
            ->assertSee(OpportunityStage::query()->where('code', 'PROS')->value('name_bn') ?: 'Prospecting')
            ->assertSee('3,500.00')
            ->assertSee('4,000.00');

        $this->get(route('crm.builder.index', ['object' => 'deals', 'columns' => ['title', 'estimated_value']]))->assertOk()
            ->assertSee('Deal 2500')->assertSee(__('crm::builder.total_rows', ['count' => 3]));

        $this->get(route('crm.builder.index', ['object' => 'deals', 'group' => 'title']))->assertSessionHasErrors('object');
        $this->get(route('crm.builder.index', ['object' => 'deals', 'where_field' => 'password', 'where_value' => 'x']))->assertSessionHasErrors('object');
    }

    public function test_a_saved_report_opens_again_and_only_shared_ones_are_seen_by_others(): void
    {
        $this->post(route('crm.builder.save'), ['name' => 'Pipeline by stage', 'object' => 'deals', 'group' => 'stage_id', 'measure' => 'count'])
            ->assertSessionHasNoErrors();
        $this->post(route('crm.builder.save'), ['name' => 'Team view', 'object' => 'deals', 'group' => 'salesperson_user_id', 'shared' => 1])
            ->assertSessionHasNoErrors();
        $mine = SavedReport::query()->where('name', 'Pipeline by stage')->firstOrFail();

        $this->get(route('crm.builder.open', $mine->id))->assertRedirectContains('group=stage_id');

        $seller = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->company->defaultBranch()?->id]);
        $seller->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['crm.report.build', 'sales.opportunity.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $seller->givePermissionTo(['crm.report.build', 'sales.opportunity.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($seller->fresh());

        $this->get(route('crm.builder.index'))->assertOk()->assertSee('Team view')->assertDontSee('Pipeline by stage');
        $this->get(route('crm.builder.open', $mine->id))->assertNotFound();
        $this->post(route('crm.builder.forget', SavedReport::query()->where('name', 'Team view')->value('id')))->assertNotFound();

        // ⓘ কেবল নিজের ডিল দেখেন — মালিকের তিনটা গোনা হয় না; লিড বা অভিযোগের চাবি নেই
        $this->get(route('crm.builder.index', ['object' => 'deals', 'columns' => ['title']]))->assertOk()
            ->assertSee(__('crm::builder.total_rows', ['count' => 0]));
        $this->get(route('crm.builder.index', ['object' => 'tickets']))->assertSessionHasErrors('object');
    }
}
