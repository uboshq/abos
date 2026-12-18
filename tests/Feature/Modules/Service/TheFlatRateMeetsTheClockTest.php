<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PriceItem;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৯০ — তালিকার নির্দিষ্ট সময় বনাম ঘড়ির সময় ([[ServiceReports::flatRate()]])।
 *
 * ⓘ যা ধরে: কোটেশনে তালিকার কাজ বসলে তার সময় সারিতে ধরা থাকে (পরে তালিকা বদলালেও); রিপোর্টে কাজ আর টেকনিশিয়ান ধরে
 *   তালিকার ঘণ্টা, ঘড়ির ঘণ্টা আর দক্ষতা %; সময়হীন সারির কাজ বাদ।
 */
final class TheFlatRateMeetsTheClockTest extends TestCase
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
        $this->tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $owner->id, 'is_active' => true]);
    }

    public function test_the_quote_keeps_the_list_time(): void
    {
        $item = PriceItem::query()->create(['device_type' => 'phone', 'name' => 'Screen fitting', 'labour_price' => '500', 'minutes' => 45, 'is_active' => true]);
        $job = $this->job(['status' => JobCard::DIAGNOSING], 0);
        app(JobWorkflow::class)->quote($job, 'Cracked', '0', [['kind' => QuoteLine::LABOUR, 'description' => 'Screen fitting', 'qty' => '1', 'unit_price' => '500', 'price_item_id' => $item->id]]);
        $item->forceFill(['minutes' => 90])->save();
        $this->assertSame(45, QuoteLine::query()->where('job_card_id', $job->id)->value('std_minutes'));
    }

    public function test_the_report_compares_list_and_clock(): void
    {
        $this->line($this->job([], 90), 60);
        $this->line($this->job([], 30), 60);
        $this->line($this->job([], 500), null);

        $out = app(ServiceReports::class)->flatRate(now()->subDay(), now()->addMinute());
        $row = $out['technicians']->first();
        $this->assertSame(2, $row['jobs'], 'ⓘ সময়হীন সারির কাজ বাদ');
        $this->assertSame(2.0, (float) $row['std_hours']);
        $this->assertSame(2.0, (float) $row['actual_hours']);
        $this->assertSame(100.0, (float) $row['efficiency']);
        $this->assertSame('Fitting', $out['jobs']->first()['name']);
        $this->get(route('service.report.index'))->assertOk()->assertSee('data-flat-rate', false);
    }

    private function line(JobCard $job, ?int $minutes): void
    {
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::LABOUR, 'description' => 'Fitting',
            'qty' => '1', 'unit_price' => '500', 'amount' => '500', 'line_no' => 1, 'std_minutes' => $minutes]);
    }

    /** @param  array<string, mixed>  $with */
    private function job(array $with, int $work): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-FR-'.uniqid(), 'received_at' => now()->subHours(5),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DELIVERED, 'delivered_at' => now(), 'technician_id' => $this->tech->id,
            'work_minutes' => $work, 'customer_name' => 'Test', 'customer_phone' => '01700000006',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
