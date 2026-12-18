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
 * ⭐ প্ল্যাটফর্মে স্থগিত বা বন্ধ কোম্পানির অতিথি পাতা নেই ([[RefuseSwitchedOffScreens::companyIsOpen()]],
 *   [[CompanyContext::gateGuestCompany()]])।
 *
 * ⓘ যা ধরে: চালু কোম্পানির অনুরোধ আর অবস্থার পাতা খোলে; স্থগিত, বন্ধ, বা শুধু is_active বন্ধ হলে দুটোই ৪০৪ (জমাও);
 *   আবার চালু করলে আবার খোলে; পাহারা অনুরোধের পরে লেগে থাকে না।
 */
final class ASuspendedShopHasNoOpenPagesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private string $code;

    private JobCard $job;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->code = strtolower((string) $this->company->code);
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.booking.enabled', true);
        $settings->set('service.sms.on_intake', false);
        $settings->set('service.sms.on_progress', false);

        $this->job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-S-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01711222999',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }

    public function test_an_open_shop_shows_its_pages(): void
    {
        $this->get(route('service.book.form', ['company' => $this->code]))->assertOk();
        $this->get(route('service.track.show', ['code' => $this->job->public_id]))->assertOk();
    }

    public function test_a_suspended_shop_has_no_booking_or_track_page(): void
    {
        $this->move('suspended', false);

        $this->get(route('service.book.form', ['company' => $this->code]))->assertNotFound();
        $this->post(route('service.book.store', ['company' => $this->code]),
            ['name' => 'Rahim', 'phone' => '01711000000', 'brand' => 'Samsung', 'model' => 'A15', 'problem' => 'No charging'])->assertNotFound();
        $this->get(route('service.track.show', ['code' => $this->job->public_id]))->assertNotFound();
        $this->post(route('service.track.consent', ['code' => $this->job->public_id]), ['answer' => 'no'])->assertNotFound();
        $this->assertSame(0, \App\Modules\Service\Models\Booking::query()->count(), 'স্থগিত দোকানে অনুরোধ জমা হয় না।');
    }

    public function test_a_closed_shop_and_a_switched_off_one_are_shut_too(): void
    {
        $this->move('closed', false);
        $this->get(route('service.track.show', ['code' => $this->job->public_id]))->assertNotFound();

        // ⓘ শুধু is_active বন্ধ (প্ল্যাটফর্মের অবস্থা চালু) — তবুও বন্ধ
        $this->move('active', false);
        $this->get(route('service.book.form', ['company' => $this->code]))->assertNotFound();
    }

    public function test_turning_it_back_on_opens_the_pages_and_the_gate_does_not_linger(): void
    {
        $this->move('suspended', false);
        $this->get(route('service.book.form', ['company' => $this->code]))->assertNotFound();

        $this->move('active', true);
        $this->get(route('service.book.form', ['company' => $this->code]))->assertOk();
        $this->get(route('service.track.show', ['code' => $this->job->public_id]))->assertOk();

        // ⛔ অনুরোধের বাইরে পাহারা নেই — স্থগিত কোম্পানিতেও কনসোল/কিউর মতো কাজ প্রসঙ্গ বসাতে পারে
        $this->move('suspended', false);
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->assertSame((int) $this->company->id, CompanyContext::id());
    }

    private function move(string $status, bool $active): void
    {
        $this->company->forceFill(['platform_status' => $status, 'is_active' => $active])->save();
    }
}
