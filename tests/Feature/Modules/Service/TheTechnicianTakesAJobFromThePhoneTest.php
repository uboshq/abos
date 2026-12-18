<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৭২ — টেকনিশিয়ানের হাতের পর্দা থেকে কাজ নেওয়া, ঘড়ি আর ধাপ ([[MyJobsController::take()]])।
 *
 * ⓘ যা ধরে: সেটিং বন্ধে "কারো হাতে নেই" তালিকা নেই আর নেওয়া যায় না; চালুতে দেখা যায়, নেওয়া যায়, ধাপ "রোগনির্ণয়";
 *   অন্যের নেওয়া কাজ আবার নেওয়া যায় না; ছুটিতে নয়; ঘড়ি আর ধাপ বদল হাতের পর্দাতেই ফেরে।
 */
final class TheTechnicianTakesAJobFromThePhoneTest extends TestCase
{
    use RefreshDatabase;

    private Technician $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
        $this->tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $owner->id, 'is_active' => true, 'skills' => ['phone']]);
    }

    public function test_off_by_default(): void
    {
        $free = $this->job([]);
        $this->get(route('service.my.index'))->assertOk()->assertDontSee('data-my-free="'.$free->id.'"', false);
        $this->post(route('service.my.take', ['job' => $free->id]))->assertForbidden();
        $this->assertNull($free->fresh()->technician_id);
    }

    /** ⭐ CRM রিভিউ — ৩০টা পুরনো অমিল কাজের পরেও দক্ষতা মেলা নতুন কাজ তালিকায় আসে */
    public function test_a_matching_job_beyond_thirty_old_ones_still_shows(): void
    {
        app(SettingsService::class)->set('service.self_take', true);
        for ($i = 0; $i < 31; $i++) {
            $this->job(['device_type' => 'laptop', 'received_at' => now()->subDays(40 - $i)]);
        }
        $phone = $this->job([]);
        $this->get(route('service.my.index'))->assertOk()->assertSee('data-my-free="'.$phone->id.'"', false);
    }

    public function test_a_free_job_is_taken_once(): void
    {
        app(SettingsService::class)->set('service.self_take', true);
        $free = $this->job([]);
        $this->get(route('service.my.index'))->assertOk()->assertSee('data-my-free="'.$free->id.'"', false);

        $this->post(route('service.my.take', ['job' => $free->id]))->assertRedirect(route('service.my.index'))->assertSessionHasNoErrors();
        $job = $free->fresh();
        $this->assertSame($this->tech->id, (int) $job->technician_id);
        $this->assertSame(JobCard::DIAGNOSING, $job->status);

        $other = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => User::factory()->create()->id, 'is_active' => true]);
        $taken = $this->job(['technician_id' => $other->id]);
        $this->post(route('service.my.take', ['job' => $taken->id]))->assertSessionHasErrors('take');
        $this->assertSame($other->id, (int) $taken->fresh()->technician_id);
    }

    public function test_not_while_on_leave(): void
    {
        app(SettingsService::class)->set('service.self_take', true);
        $this->tech->forceFill(['off_until' => now()->addDays(2)->toDateString()])->save();
        $this->post(route('service.my.take', ['job' => $this->job([])->id]))->assertForbidden();
    }

    public function test_the_clock_and_the_steps_come_back_to_the_phone_page(): void
    {
        $mine = $this->job(['technician_id' => $this->tech->id, 'status' => JobCard::IN_REPAIR]);
        $this->get(route('service.my.index'))->assertOk()->assertSee('data-my-clock', false);

        $this->post(route('service.job.clock', ['job' => $mine->id]), ['run' => 'start', 'from' => 'my'])->assertRedirect(route('service.my.index'));
        $this->assertTrue($mine->fresh()->clockRunning());
        $this->post(route('service.job.move', ['job' => $mine->id]), ['to' => JobCard::QC, 'from' => 'my'])->assertRedirect(route('service.my.index'));
    }

    /** @param array<string, mixed> $with */
    private function job(array $with): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-K-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000002',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
