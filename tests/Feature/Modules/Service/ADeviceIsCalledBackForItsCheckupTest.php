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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১১৯: চুক্তি ছাড়া রক্ষণাবেক্ষণের মনে করানো।
 *
 * ⓘ যা ধরে: ঠিক সময়ে একবার SMS, দ্বিতীয়বার নয়; বন্ধ ধরনে নয়; চুক্তির কাজে নয়; RMA-তে নয়; গ্রাহক পরে আবার এসে থাকলে নয়;
 *   ৭ দিনের জানালার বাইরের পুরোনো কাজে নয়; একই ফোনে এক দিনে একটাই।
 */
final class ADeviceIsCalledBackForItsCheckupTest extends TestCase
{
    use RefreshDatabase;

    private int $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->company = (int) $company->id;
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.maintenance_months.laptop', 6);
        $settings->set('service.maintenance_months.phone', 0);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-maint-test'),
            'daily_limit' => 500, 'is_active' => true]);
    }

    public function test_the_right_jobs_get_one_reminder_and_only_once(): void
    {
        $due = now()->subMonthsNoOverflow(6)->subDays(2);
        $yes = $this->job('laptop', $due, '01711000001');
        $phone = $this->job('phone', $due, '01711000002');                       // ধরন বন্ধ
        $contract = $this->job('laptop', $due, '01711000003', ['contract_id' => \App\Modules\Service\Models\Contract::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'SCN-M-1', 'kind' => 'amc', 'customer_id' => \App\Modules\Customer\Models\Customer::query()->value('id'),
            'title' => 'Yearly care', 'starts_on' => now()->subYear(), 'ends_on' => now()->addMonth(), 'price' => '0',
            'covers' => 'labour', 'visits_per_year' => 0, 'status' => \App\Modules\Service\Models\Contract::ACTIVE,
        ])->id]); // চুক্তির কাজ
        $rma = $this->job('laptop', $due, '01711000004', ['intake_kind' => JobCard::OWN_RMA]);
        $old = $this->job('laptop', now()->subMonthsNoOverflow(6)->subDays(20), '01711000005'); // জানালার বাইরে
        $back = $this->job('laptop', $due, '01711000006');
        $this->job('phone', now()->subMonth(), '01711000006');                    // একই গ্রাহক পরে আবার এসেছেন
        $twin = $this->job('laptop', $due->copy()->addDay(), '01711000001');      // একই ফোনে দ্বিতীয় যন্ত্র

        $this->artisan('service:maintenance-due')->assertSuccessful();

        $sms = SmsOutbox::query()->where('company_id', $this->company)->pluck('phone')->map(fn ($p) => preg_replace('/\D/', '', (string) $p))->all();
        $this->assertCount(1, array_filter($sms, fn ($p) => str_ends_with($p, '1711000001')), '⛔ একই ফোনে এক দিনে একাধিক SMS, বা একটাও না।');
        foreach (['1711000002', '1711000003', '1711000004', '1711000005', '1711000006'] as $no) {
            $this->assertEmpty(array_filter($sms, fn ($p) => str_ends_with($p, $no)), "⛔ $no-এ SMS যাওয়ার কথা নয়।");
        }
        $this->assertNotNull($yes->fresh()->maintenance_reminded_at);
        $this->assertNotNull($twin->fresh()->maintenance_reminded_at);
        $this->assertNull($phone->fresh()->maintenance_reminded_at);
        $this->assertNull($contract->fresh()->maintenance_reminded_at);
        $this->assertNull($rma->fresh()->maintenance_reminded_at);
        $this->assertNull($old->fresh()->maintenance_reminded_at);
        $this->assertNotNull($back->fresh()->maintenance_reminded_at, 'ফিরে আসা গ্রাহকের কাজেও দাগ পড়ে — পরে আর খোঁজা হয় না।');

        $count = SmsOutbox::query()->where('company_id', $this->company)->count();
        $this->travel(1)->days();
        $this->artisan('service:maintenance-due')->assertSuccessful();
        $this->assertSame($count, SmsOutbox::query()->where('company_id', $this->company)->count(), '⛔ একই কাজে আবার SMS।');
    }

    /** @param array<string, mixed> $extra */
    private function job(string $type, \Illuminate\Support\Carbon $delivered, string $phone, array $extra = []): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-M-'.uniqid(), 'received_at' => $delivered->copy()->subDays(3),
            'intake_kind' => JobCard::OUTSIDE, 'status' => JobCard::DELIVERED, 'delivered_at' => $delivered, 'customer_name' => 'Test',
            'customer_phone' => $phone, 'device_type' => $type, 'brand' => 'Test', 'model' => 'T1', 'problem' => 'slow',
            'diagnosis_fee' => '0', 'stage_since' => $delivered, ...$extra,
        ])->fresh();
    }
}
