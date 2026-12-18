<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ড্যাশবোর্ডে রিপোর্টের চার্ট ([[ServiceDashboard::panels()]])।
 *
 * ⓘ যা ধরে: ড্যাশবোর্ড খোলে আর চার্টগুলো আসে (টেকনিশিয়ান, মেরামতের সময়, আবার-ফেরত, টাকা, ধাপ); কাজ না থাকলেও ভাঙে না;
 *   হেডারে একটা শাখা বাছলে টেকনিশিয়ানের হিসাব কেবল সেই শাখার; রিপোর্টের চাবি ছাড়া চার্ট নেই।
 */
final class TheServiceDashboardDrawsItsReportsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private int $here;

    private int $away;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->here);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('service.enabled', true);
        $this->away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'SV-DASH', 'name_en' => 'Dash branch', 'is_active' => true])->id;
    }

    public function test_an_empty_shop_still_draws_the_dashboard(): void
    {
        $this->get(route('module.dashboard', ['module' => 'service']))->assertOk()
            ->assertSee(__('service::dashboard.repair_time'))
            ->assertSee(__('service::dashboard.comebacks'))
            ->assertSee(__('service::dashboard.money'));
    }

    public function test_the_charts_follow_the_header_branch(): void
    {
        $this->lookAtBranch(null);
        $hereTech = Technician::query()->create(['branch_id' => $this->here, 'user_id' => $this->owner->id, 'is_active' => true]);
        $awayUser = User::factory()->create(['current_company_id' => $this->company->id, 'name' => 'Away Fixer']);
        $awayTech = Technician::query()->create(['branch_id' => $this->away, 'user_id' => $awayUser->id, 'is_active' => true]);
        $this->job($this->here, $hereTech->id);
        $this->job($this->away, $awayTech->id);

        $this->assertCount(2, app(ServiceReports::class)->technicians(now()->subDays(29), now()->endOfDay()));
        $this->get(route('module.dashboard', ['module' => 'service']))->assertOk()
            ->assertSee(__('service::dashboard.tech_done'))->assertSee('Away Fixer');

        $this->lookAtBranch($this->here);
        $this->assertCount(1, app(ServiceReports::class)->technicians(now()->subDays(29), now()->endOfDay()), '⛔ বাছা শাখার বাইরের কাজ হিসাবে ঢুকেছে।');
        $this->get(route('module.dashboard', ['module' => 'service']))->assertOk()->assertDontSee('Away Fixer');
    }

    /** ⭐ ফাঁক ২৩ — টেকনিশিয়ানের মাপ: গড় মিনিট আর আবার-ফেরতের হার */
    public function test_the_technician_measures(): void
    {
        $tech = Technician::query()->create(['branch_id' => $this->here, 'user_id' => $this->owner->id, 'is_active' => true]);
        $this->job($this->here, $tech->id)->forceFill(['work_minutes' => 30])->save();
        $this->job($this->here, $tech->id)->forceFill(['work_minutes' => 90])->save();

        $row = app(ServiceReports::class)->technicians(now()->subDays(29), now()->endOfDay())->first();
        $this->assertSame(60, $row['avg_minutes']);
        $this->assertSame(0.0, $row['comeback_rate']);
        $this->get(route('service.report.index'))->assertOk()->assertSee(__('service::field.rep_comeback_rate'));
    }

    private function lookAtBranch(?int $branch): void
    {
        $this->owner->forceFill(['view_all_branches' => $branch === null, 'current_branch_id' => $branch ?? $this->here])->save();
        $this->owner = $this->owner->fresh();
        $this->actingAs($this->owner);
        CompanyContext::set($this->company->id, $branch ?? $this->here);
    }

    private function job(int $branch, int $tech): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => $branch, 'document_no' => 'JOB-D-'.uniqid(), 'received_at' => now()->subDays(2), 'technician_id' => $tech,
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DELIVERED, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'outcome' => JobCard::REPAIRED, 'delivered_at' => now()->subDay(),
        ]);
    }
}
