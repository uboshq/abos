<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsGatewayPhone;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৬: মেরামতের ওয়ারেন্টি শেষের আগে একবার SMS (`service:warranty-ending`)।
 *
 * ⓘ যা ধরে: সেটিং ০ হলে কিছুই নয়; চালু হলে সীমার ভেতরে শেষ হওয়া কাজেই, একবারই; দূরে বা শেষ হয়ে যাওয়া কাজে নয়।
 */
final class TheCustomerHearsBeforeTheRepairWarrantyEndsTest extends TestCase
{
    use RefreshDatabase;

    private int $before = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', true);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-warranty-end'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');
    }

    public function test_off_by_default_then_once_inside_the_window(): void
    {
        $soon = $this->delivered(now()->addDays(5));
        $far = $this->delivered(now()->addDays(40));
        $gone = $this->delivered(now()->subDay());

        $this->artisan('service:warranty-ending')->assertSuccessful();
        $this->assertSame(0, $this->sent(), '⛔ সেটিং বন্ধ থাকতেও SMS গেছে।');

        CompanyContext::set($soon->company_id, $soon->branch_id);
        app(SettingsService::class)->set('service.warranty_remind_days', 7);
        $this->artisan('service:warranty-ending')->assertSuccessful();
        $this->artisan('service:warranty-ending')->assertSuccessful();

        $this->assertSame(1, $this->sent(), '⛔ সীমার ভেতরের কাজে একবারই যাওয়ার কথা।');
        $this->assertNotNull($soon->fresh()->warranty_reminded_at);
        $this->assertNull($far->fresh()->warranty_reminded_at);
        $this->assertNull($gone->fresh()->warranty_reminded_at);
    }

    private function sent(): int
    {
        return SmsOutbox::query()->where('id', '>', $this->before)->count();
    }

    private function delivered(\Illuminate\Support\Carbon $until): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-W-'.uniqid(), 'received_at' => now()->subMonths(2),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DELIVERED, 'outcome' => JobCard::REPAIRED,
            'customer_name' => 'Test', 'customer_phone' => '01711222333', 'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1',
            'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(), 'delivered_at' => now()->subMonth(),
            'repair_warranty_to' => $until->toDateString(),
        ])->fresh();
    }
}
