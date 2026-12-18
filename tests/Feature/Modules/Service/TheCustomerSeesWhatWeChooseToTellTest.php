<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১২: গ্রাহকের অবস্থা-পাতায় কবে কোন ধাপ, আর কর্মী যে টীকা দেখাতে বাছেন।
 *
 * ⓘ যা ধরে: "গ্রাহককে দেখাও" বাছা টীকা পাতায় আসে, না-বাছা ভেতরের টীকা আসে না; ধাপের নাম আর তারিখ আসে; কর্মীর নাম আসে না।
 */
final class TheCustomerSeesWhatWeChooseToTellTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_chosen_note_reaches_the_track_page(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        // ⓘ পাতার নিচে "Developed by" লেখায় মালিকের নাম থাকে — কর্মীর নাম ফাঁস ধরতে আলাদা একটা নাম
        $owner->forceFill(['name' => 'Staff Kormi Uddin'])->save();
        $this->actingAs($owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);

        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-N-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();

        $this->post(route('service.job.move', ['job' => $job->id]), ['to' => JobCard::QC, 'note' => 'New screen fitted today', 'for_customer' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('service.job.move', ['job' => $job->id]), ['to' => JobCard::READY, 'outcome' => JobCard::UNREPAIRABLE, 'note' => 'flex cable looked loose'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, JobEvent::query()->where('job_card_id', $job->id)->where('for_customer', true)->count());
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee(__('service::field.shown_to_customer'));

        auth()->logout();
        $this->get(route('service.track.show', ['code' => $job->fresh()->public_id]))->assertOk()
            ->assertSee('data-track-history', false)
            ->assertSee('New screen fitted today')
            ->assertSee(__('service::field.state_is.'.JobCard::READY))
            ->assertDontSee('flex cable looked loose')
            ->assertDontSee($owner->name);
    }
}
