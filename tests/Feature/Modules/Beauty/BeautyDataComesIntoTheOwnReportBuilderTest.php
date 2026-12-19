<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Crm\Services\ReportBuilder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ "নিজের রিপোর্ট"-এ বিউটির তথ্য (পরিকল্পনার সারি ৮১; ২০ ডিসেম্বর ২০২৬) — module.php-র `builder_objects` দিয়ে:
 *
 * - বিউটি চালু থাকলে বুকিং, সেবার সারি, কমিশন, আগাম বিক্রি বাছা যায়; বন্ধ থাকলে নেই।
 * - কমিশন কর্মী ধরে ভাগ, টাকার যোগ — কর্মীর নাম দেখায়, id নয়।
 * - চাবি ছাড়া জিনিসটা তালিকায় আসে না।
 */
final class BeautyDataComesIntoTheOwnReportBuilderTest extends TestCase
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
        foreach (['crm.report.build', 'beauty.commission.view', 'beauty.appointment.view', 'beauty.report.view'] as $key) {
            Permission::findOrCreate($key, 'web');
            $this->boss->givePermissionTo($key);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->boss->fresh());
    }

    public function test_beauty_objects_come_only_while_beauty_is_on(): void
    {
        $builder = app(ReportBuilder::class);
        $this->assertNotContains('beauty_commission', $builder->objectsFor($this->boss->fresh()), 'Beauty off: nothing of it in the builder');

        app(SettingsService::class)->set('beauty.enabled', true);
        $objects = $builder->objectsFor($this->boss->fresh());
        foreach (['beauty_bookings', 'beauty_service_lines', 'beauty_commission', 'beauty_prepaid_sales'] as $key) {
            $this->assertContains($key, $objects);
        }
        $this->assertSame(__('beauty::builder.objects.commission'), $builder->objectLabel('beauty_commission'));
        $this->assertSame(__('beauty::builder.field.professional'), $builder->fieldLabel('beauty_commission', 'professional_id'));
        $this->assertContains('deals', $objects, 'the CRM objects stay');
    }

    public function test_commission_grouped_by_staff_shows_names_and_sums(): void
    {
        app(SettingsService::class)->set('beauty.enabled', true);
        $branch = (int) $this->company->defaultBranch()?->id;
        $rumi = Professional::query()->forceCreate(['company_id' => $this->company->id, 'display_name' => 'Rumi BLD', 'home_branch_id' => $branch]);
        $mitu = Professional::query()->forceCreate(['company_id' => $this->company->id, 'display_name' => 'Mitu BLD', 'home_branch_id' => $branch]);
        foreach ([[$rumi, '300'], [$rumi, '200'], [$mitu, '150']] as $n => [$pro, $amount]) {
            CommissionLine::query()->create(['branch_id' => $branch, 'professional_id' => $pro->id, 'source' => 'service', 'source_ref' => 'BLD-'.$n,
                'base' => '1000', 'amount' => $amount, 'period' => now()->format('Y-m'), 'state' => 'open']);
        }

        $this->get(route('crm.builder.index', ['object' => 'beauty_commission', 'group' => 'professional_id', 'measure' => 'sum']))->assertOk()
            ->assertSee('data-builder-result', false)
            ->assertSee('Rumi BLD')->assertSee('Mitu BLD')
            ->assertSee('500.00')->assertSee('150.00')
            ->assertSee(__('beauty::builder.objects.commission'));
        $this->get(route('crm.builder.index', ['object' => 'beauty_commission', 'columns' => ['professional_id', 'amount']]))->assertOk()
            ->assertSee('Rumi BLD')->assertSee(__('crm::builder.total_rows', ['count' => 3]));
    }

    public function test_without_the_key_the_object_is_not_offered(): void
    {
        app(SettingsService::class)->set('beauty.enabled', true);
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        $clerk->givePermissionTo('crm.report.build');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertNotContains('beauty_commission', app(ReportBuilder::class)->objectsFor($clerk->fresh()));
    }
}
