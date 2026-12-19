<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\TokenDoors\RepairTrackDoor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The proof of [[RepairTrackDoor]] (20 Dec 2026): the repair status link opens only a live job card's public id - an unknown
 * id, a badly shaped one, a deleted job and a company with Service off are 404 on every page of the link.
 */
final class ARepairTrackDoorOpensOnlyALiveJobTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private JobCard $job;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->service(true);
        $settings = app(SettingsService::class);
        $settings->set('service.sms.on_intake', false);
        $settings->set('service.sms.on_progress', false);

        $this->job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-T-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01711222998',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }

    public function test_the_link_opens_only_a_live_job(): void
    {
        $this->assertNotNull(app(RepairTrackDoor::class)->open((string) $this->job->public_id));
        $this->get(route('service.track.show', ['code' => $this->job->public_id]))->assertOk();

        foreach (['00000000-0000-4000-8000-000000000000', 'not-a-job'] as $code) {
            $this->get('/repair/'.$code)->assertNotFound();
            $this->post('/repair/'.$code.'/consent', ['answer' => 'no'])->assertNotFound();
            $this->post('/repair/'.$code.'/rate', ['score' => 5])->assertNotFound();
            $this->post('/repair/'.$code.'/pickup', [])->assertNotFound();
            $this->get('/repair/'.$code.'/photo/1')->assertNotFound();
        }

        $this->service(false);
        $this->get(route('service.track.show', ['code' => $this->job->public_id]))->assertNotFound();

        $this->service(true);
        $this->job->delete();
        $this->assertNull(app(RepairTrackDoor::class)->open((string) $this->job->public_id));
        $this->get(route('service.track.show', ['code' => $this->job->public_id]))->assertStatus(404);
    }

    /** A guest page clears the company context, so the switch is set for the company again. */
    private function service(bool $on): void
    {
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', $on);
    }
}
