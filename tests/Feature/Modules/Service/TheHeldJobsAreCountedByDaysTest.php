<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৫২: আটকে থাকা কাজ কবে থেকে ([[JobWorkflow::hold()]], [[ServiceReports::held()]])।
 *
 * ⓘ যা ধরে: কারণ লিখলে তারিখ বসে; কারণ বদলালে তারিখ থাকে; খালি হলে মোছে; রিপোর্টে পুরনোটা আগে, দিনসহ।
 */
final class TheHeldJobsAreCountedByDaysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_since_when_and_oldest_first(): void
    {
        $flow = app(JobWorkflow::class);
        $old = $this->job();
        $new = $this->job();

        $this->travelTo(now()->subDays(6));
        $flow->hold($old, 'Waiting for the board from Dhaka');
        $this->travelBack();
        $since = $old->fresh()->hold_since;
        $this->assertNotNull($since);

        $flow->hold($old->fresh(), 'Board shipped, waiting for courier');
        $this->assertTrue($since->equalTo($old->fresh()->hold_since), '⛔ কারণ বদলাতেই তারিখ নতুন হলো।');

        $flow->hold($new, 'Customer to bring the box');

        $rows = app(ServiceReports::class)->held();
        $this->assertSame([$old->id, $new->id], $rows->pluck('id')->all());
        $this->assertSame(6, $rows[0]['days']);
        $this->get(route('service.report.index'))->assertOk()->assertSee('data-held-jobs', false)->assertSee($old->document_no);

        $flow->hold($old->fresh(), '');
        $this->assertNull($old->fresh()->hold_since);
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-H-'.uniqid(), 'received_at' => now()->subDays(8),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01711777888',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'board', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
