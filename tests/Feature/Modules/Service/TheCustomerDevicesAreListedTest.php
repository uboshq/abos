<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৯২ — গ্রাহকের সব যন্ত্র ([[CustomerDevicesController]])।
 *
 * ⓘ যা ধরে: একই ফোনের গ্রাহকের কাজ IMEI ধরে এক যন্ত্রে জড়ো; অন্য IMEI আলাদা যন্ত্র; অন্য গ্রাহক আসে না;
 *   মেরামতের ওয়ারেন্টি আর বসানো যন্ত্রাংশের সিরিয়াল দেখা যায়; কাজের পাতায় লিংক।
 */
final class TheCustomerDevicesAreListedTest extends TestCase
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

    public function test_the_devices_of_one_customer_are_grouped(): void
    {
        $old = $this->job('01711222333', '356938035643809', ['status' => JobCard::DELIVERED, 'repair_warranty_to' => now()->addMonths(2)->toDateString(), 'received_at' => now()->subMonths(3)]);
        QuoteLine::query()->create(['job_card_id' => $old->id, 'kind' => QuoteLine::PART, 'description' => 'Battery', 'qty' => '1',
            'unit_price' => '900', 'amount' => '900', 'line_no' => 1, 'part_serial' => 'BAT-7781']);
        $now = $this->job('01711222333', '356938035643809', []);
        $tablet = $this->job('01711222333', 'SN-TAB-55', []);
        $stranger = $this->job('01999888777', 'SN-OTHER-1', []);

        $this->get(route('service.job.show', ['job' => $now->id]))->assertOk()->assertSee('data-customer-devices-link', false);
        $this->get(route('service.job.devices', ['job' => $now->id]))->assertOk()
            ->assertSee('data-device="code:356938035643809"', false)->assertSee('data-device="code:SN-TAB-55"', false)
            ->assertSee('data-device-job="'.$old->id.'"', false)->assertSee('data-device-job="'.$tablet->id.'"', false)
            ->assertSee('BAT-7781')->assertDontSee('SN-OTHER-1')->assertDontSee('data-device-job="'.$stranger->id.'"', false);
    }

    /** @param  array<string, mixed>  $with */
    private function job(string $phone, string $code, array $with): JobCard
    {
        $imei = ctype_digit($code);

        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-D-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => $phone,
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'imei1' => $imei ? $code : null, 'serial_no' => $imei ? null : $code,
            'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
