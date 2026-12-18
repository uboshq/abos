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
 * ⭐ সার্ভিসের ফাঁক ১৪৪ — তৈরি লেখা ([[JobCard::canned()]])।
 *
 * ⓘ যা ধরে: তালিকার বাইরের বাছাই ফেরে; বাছা লেখা একাই রোগনির্ণয় হয়, নিজের লেখা থাকলে আগে বসে; টীকার প্রস্তাব পাতায়।
 */
final class ReadyMadeTextSavesTypingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
        $settings->set('service.canned.diagnosis', "Display cracked, touch dead\nCharging port loose");
        $settings->set('service.canned.note', "Customer will call back\nWaiting for part");
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-CAN-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01700000144',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    public function test_a_picked_line_becomes_the_diagnosis(): void
    {
        $this->assertCount(2, JobCard::canned('diagnosis'));
        $job = $this->job();
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-canned-diagnosis', false)->assertSee('Waiting for part');

        $this->post(route('service.job.quote', ['job' => $job->id]), ['diagnosis_pick' => 'Made up'])->assertSessionHasErrors('diagnosis_pick');
        $this->post(route('service.job.quote', ['job' => $job->id]), ['diagnosis_pick' => 'Charging port loose'])->assertSessionHasNoErrors();
        $this->assertSame('Charging port loose', $job->fresh()->diagnosis);

        $other = $this->job();
        $this->post(route('service.job.quote', ['job' => $other->id]), ['diagnosis_pick' => 'Display cracked, touch dead', 'diagnosis' => 'Frame bent too'])
            ->assertSessionHasNoErrors();
        $this->assertSame("Display cracked, touch dead\nFrame bent too", $other->fresh()->diagnosis);
    }
}
