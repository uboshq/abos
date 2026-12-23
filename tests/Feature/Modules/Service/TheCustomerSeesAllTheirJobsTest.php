<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৯৩: গ্রাহকের নিজের পাতা ([[PortalController]])।
 *
 * ⓘ যা ধরে: সেটিং বন্ধে ৪০৪; ভুল কোডে ঢোকা নয়, ৫ বার ভুলে ঠিক কোডও নয়; ঠিক কোডে সেই ফোনের কাজই দেখায়, অন্যের নয়।
 */
final class TheCustomerSeesAllTheirJobsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_the_portal_is_closed_until_switched_on(): void
    {
        $this->get(route('service.portal.form', ['company' => 'tdepot']))->assertNotFound();
    }

    public function test_the_right_code_shows_only_that_phones_jobs(): void
    {
        app(SettingsService::class)->set('service.portal.enabled', true);
        $mine = $this->job('01711666777');
        $other = $this->job('01811222333');
        $this->get(route('service.portal.form', ['company' => 'tdepot']))->assertOk();
        $this->post(route('service.portal.send', ['company' => 'tdepot']), ['phone' => '01711666777'])->assertOk()->assertSee('data-portal-sent', false);

        $phone = (string) PartyMessages::phone('01711666777');
        $key = 'svc-portal:'.$this->company->id.':'.hash('sha256', $phone);
        Cache::put($key, ['hash' => hash('sha256', '123456'), 'expires' => now()->addMinutes(10)->timestamp], 600);

        $this->post(route('service.portal.verify', ['company' => 'tdepot']), ['phone' => '01711666777', 'code' => '654321'])->assertSessionHasErrors('code');
        $this->get(route('service.portal.jobs', ['company' => 'tdepot']))->assertRedirect(route('service.portal.form', ['company' => 'tdepot']));

        $this->post(route('service.portal.verify', ['company' => 'tdepot']), ['phone' => '01711666777', 'code' => '123456'])
            ->assertRedirect(route('service.portal.jobs', ['company' => 'tdepot']));
        $this->get(route('service.portal.jobs', ['company' => 'tdepot']))->assertOk()
            ->assertSee($mine->document_no)->assertDontSee($other->document_no);
        $this->assertNull(Cache::get($key), '⛔ কোডটা আবার চলবে।');
    }

    /**
     * ⛔ অতিথির পাতার অডিট (২৪ ডিসেম্বর ২০২৬): ফোনের তালা অন্য অনুরোধ ধরে রাখলে ৫ সেকেন্ড পরে আগে LockTimeoutException → ৫০০;
     *   এখন "কোড ভুল", কোড পোড়ে না — তালা ছাড়লে একই কোডে ঢোকা যায়।
     */
    public function test_a_held_phone_lock_answers_wrong_code_not_a_500(): void
    {
        app(SettingsService::class)->set('service.portal.enabled', true);
        $this->job('01711666777');
        $phone = (string) PartyMessages::phone('01711666777');
        $key = 'svc-portal:'.$this->company->id.':'.hash('sha256', $phone);
        Cache::put($key, ['hash' => hash('sha256', '123456'), 'expires' => now()->addMinutes(10)->timestamp], 600);

        $held = Cache::lock('svc-portal-lock:'.$this->company->id.':'.hash('sha256', $phone), 10);
        $this->assertTrue($held->get());
        $this->post(route('service.portal.verify', ['company' => 'tdepot']), ['phone' => '01711666777', 'code' => '123456'])
            ->assertRedirect(route('service.portal.form', ['company' => 'tdepot']))->assertSessionHasErrors('code');
        $this->assertNotNull(Cache::get($key), 'the code is not burnt by a busy lock');

        $held->release();
        $this->post(route('service.portal.verify', ['company' => 'tdepot']), ['phone' => '01711666777', 'code' => '123456'])
            ->assertRedirect(route('service.portal.jobs', ['company' => 'tdepot']));
    }

    public function test_five_wrong_codes_burn_the_code(): void
    {
        app(SettingsService::class)->set('service.portal.enabled', true);
        $this->job('01711666777');
        $phone = (string) PartyMessages::phone('01711666777');
        Cache::put('svc-portal:'.$this->company->id.':'.hash('sha256', $phone), ['hash' => hash('sha256', '123456'), 'expires' => now()->addMinutes(10)->timestamp], 600);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('service.portal.verify', ['company' => 'tdepot']), ['phone' => '01711666777', 'code' => '000000']);
        }

        $this->post(route('service.portal.verify', ['company' => 'tdepot']), ['phone' => '01711666777', 'code' => '123456'])->assertSessionHasErrors('code');
    }

    private function job(string $phone): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-M-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => $phone,
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
