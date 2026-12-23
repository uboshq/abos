<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ মেরামতের খোঁজ অনুমানে খোলে না — নিরাপত্তা নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ ([[TrackController::find()]])।
 *
 * খোঁজ চায় জবের নম্বর আর ফোন। নম্বর ক্রমিক, তাই কারও ফোন জানা থাকলে অনেক IP থেকে একটার পর একটা নম্বর চেষ্টা করে তাঁর জব
 * (যন্ত্র, দাম, বিল) আর তার সই-পাতা খোলা যেত — সীমা ছিল কেবল IP ধরে। দাবি: এক ফোনে, বা এক নম্বরে, ঘণ্টায় দশটা ভুলের পরে ঠিক
 * জোড়াও "পাওয়া যায়নি" — একই উত্তর, কিছু ফাঁস হয় না; ⓘ অন্য জব আর অন্য ফোন আগের মতোই খোলে।
 */
final class TheRepairLookupCannotBeGuessedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', true);
        app(SettingsService::class)->set('service.sms.on_intake', false);
    }

    public function test_ten_wrong_job_numbers_for_one_phone_shut_that_phone_for_the_hour(): void
    {
        $victim = $this->job('01711000001');
        $other = $this->job('01711000002');

        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.3.0.'.$i])
                ->post(route('service.track.find'), ['job_no' => 'JOB-GUESS-'.$i, 'phone' => '01711000001'])
                ->assertOk()->assertSee(__('service::field.track_not_found'));
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.3.0.50'])
            ->post(route('service.track.find'), ['job_no' => $victim->document_no, 'phone' => '01711000001'])
            ->assertOk()->assertSee(__('service::field.track_not_found'))
            ->assertDontSee((string) $victim->public_id);

        $this->withServerVariables(['REMOTE_ADDR' => '10.3.0.51'])
            ->post(route('service.track.find'), ['job_no' => $other->document_no, 'phone' => '01711000002'])
            ->assertRedirect(route('service.track.show', ['code' => $other->public_id]));
    }

    public function test_ten_wrong_phones_for_one_job_number_shut_that_number_for_the_hour(): void
    {
        $job = $this->job('01711000003');

        foreach (range(10, 19) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.4.0.'.$i])
                ->post(route('service.track.find'), ['job_no' => $job->document_no, 'phone' => '017110000'.$i])
                ->assertOk()->assertSee(__('service::field.track_not_found'));
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.4.0.50'])
            ->post(route('service.track.find'), ['job_no' => $job->document_no, 'phone' => '01711000003'])
            ->assertOk()->assertSee(__('service::field.track_not_found'))
            ->assertDontSee((string) $job->public_id);
    }

    private function job(string $phone): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-G-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => $phone,
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
