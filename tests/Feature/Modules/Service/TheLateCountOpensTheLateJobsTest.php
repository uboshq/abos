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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ২৭: ড্যাশবোর্ডের "দেরি" সংখ্যা যে তালিকা খোলে তাতে ঠিক সেই কাজগুলোই ([[JobCard::scopeLate()]])।
 *
 * ⓘ যা ধরে: তারিখ পেরোনো চলতি কাজ আছে; প্রস্তুত, হাতে দেওয়া, আজকের তারিখ আর তারিখহীন নেই; সংখ্যা = তালিকা।
 */
final class TheLateCountOpensTheLateJobsTest extends TestCase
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

    public function test_only_the_late_jobs(): void
    {
        $late = $this->job(JobCard::IN_REPAIR, now()->subDays(2)->toDateString());
        $ready = $this->job(JobCard::READY, now()->subDays(2)->toDateString());
        $delivered = $this->job(JobCard::DELIVERED, now()->subDays(2)->toDateString());
        $today = $this->job(JobCard::DIAGNOSING, now()->toDateString());
        $none = $this->job(JobCard::RECEIVED, null);

        $this->assertSame([$late->id], JobCard::query()->late()->pluck('id')->all());

        $this->get(route('service.job.index', ['state' => 'late']))->assertOk()
            ->assertSee($late->document_no)
            ->assertDontSee($ready->document_no)->assertDontSee($delivered->document_no)
            ->assertDontSee($today->document_no)->assertDontSee($none->document_no);

        $this->get(route('module.dashboard', ['module' => 'service']))->assertOk()
            ->assertSee(route('service.job.index', ['state' => 'late']), false);
    }

    private function job(string $status, ?string $promised): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-L-'.uniqid(), 'received_at' => now()->subDays(4),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01711222777',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'promised_on' => $promised,
        ])->fresh();
    }
}
