<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১০২ — যন্ত্রের তাক/বিন আর ট্যাগের বারকোড স্ক্যান ([[JobActionController::bin()]], [[JobCardController::scan()]])।
 *
 * ⓘ যা ধরে: জায়গা লেখা যায় (বড় হাতে), তালিকায় দেখা যায় আর খোঁজা যায়; স্ক্যানে জব নম্বর মিললে সরাসরি কাজ, না মিললে খোঁজ।
 */
final class TheDeviceHasAPlaceOnTheShelfTest extends TestCase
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

    public function test_the_bin_is_kept_and_the_scan_opens_the_job(): void
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-BIN-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000009',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-job-bin', false);
        $this->post(route('service.job.bin', ['job' => $job->id]), ['bin' => 'a-12'])->assertSessionHasNoErrors();
        $this->assertSame('A-12', $job->fresh()->bin);
        $this->get(route('service.job.index', ['q' => 'A-12']))->assertOk()->assertSee($job->document_no)->assertSee('data-job-scan', false);

        $this->get(route('service.job.scan', ['code' => $job->document_no]))->assertRedirect(route('service.job.show', ['job' => $job->id]));
        $this->get(route('service.job.scan', ['code' => 'NOPE-1']))->assertRedirect(route('service.job.index', ['q' => 'NOPE-1']));
    }
}
