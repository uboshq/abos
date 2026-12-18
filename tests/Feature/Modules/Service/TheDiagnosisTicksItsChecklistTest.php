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
 * ⭐ সার্ভিসের ফাঁক ১১০ — রোগনির্ণয়ের চেকলিস্ট: যন্ত্রের ধরন ধরে তালিকা (সেটিং, নইলে ঠিক-করা), কোটেশনে টিক,
 *    বাধ্যতামূলক কেবল সেটিং চালু থাকলে, কাজের পাতায় আর ছাপা রিপোর্টে দেখায়।
 */
final class TheDiagnosisTicksItsChecklistTest extends TestCase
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
    }

    public function test_the_checklist_is_ticked_at_diagnosis_and_printed(): void
    {
        $quote = ['diagnosis' => 'Battery swollen', 'diagnosis_fee' => '0'];
        $laptop = $this->job('laptop');
        $this->assertNotEmpty($laptop->diagChecklist(), 'ⓘ সেটিং খালি — ঠিক-করা তালিকা');
        $this->post(route('service.job.quote', ['job' => $laptop->id]), $quote)->assertSessionHasNoErrors(); // ⓘ বাধ্যতামূলক নয় — আগের মতো

        app(SettingsService::class)->set('service.diag.checks.phone', "Battery\nCharging port\nBattery");
        app(SettingsService::class)->set('service.diag.required', true);
        $phone = $this->job('phone');
        $this->assertSame(['Battery', 'Charging port'], $phone->diagChecklist());
        $this->get(route('service.job.show', ['job' => $phone->id]))->assertOk()->assertSee('data-diag-checklist', false);

        $this->post(route('service.job.quote', ['job' => $phone->id]), $quote + ['diag' => [md5('Battery') => 'fault']])->assertSessionHasErrors('diag');
        $this->post(route('service.job.quote', ['job' => $phone->id]), $quote + ['diag' => [md5('Battery') => 'fault', md5('Charging port') => 'broken']])->assertSessionHasErrors('diag.'.md5('Charging port'));
        $this->post(route('service.job.quote', ['job' => $phone->id]), $quote + ['diag' => [md5('Charging port') => 'ok', md5('Battery') => 'fault', md5('Old check') => 'ok']])->assertSessionHasNoErrors(); // ⓘ ক্রম নয়, লেখা ধরে; অচেনা বাদ
        $this->assertSame(['Battery' => 'fault', 'Charging port' => 'ok'], $phone->fresh()->diag_checks);

        $phone->fresh()->forceFill(['status' => JobCard::DELIVERED, 'delivered_at' => now()])->save();
        $this->get(route('service.job.show', ['job' => $phone->id]))->assertOk()->assertSee('data-diag-result', false);
        $this->get(route('service.job.report', ['job' => $phone->id]))->assertOk();
    }

    private function job(string $type): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-D-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01700000001',
            'device_type' => $type, 'brand' => 'Test', 'model' => 'T1', 'problem' => 'battery', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
