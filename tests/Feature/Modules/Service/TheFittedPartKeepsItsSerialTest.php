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
 * ⭐ সার্ভিসের ফাঁক ৮৮ — বসানো যন্ত্রাংশের সিরিয়াল আর সরবরাহকারীর ওয়ারেন্টি ([[JobBilling::recordSerials()]])।
 *
 * ⓘ যা ধরে: মেরামতের সময় লেখা যায়, ভুল তারিখে নয়; সিরিয়াল দিয়ে কাজ খোঁজা যায়; একই যন্ত্র আবার এলে আগের কাজে
 *   বসানো যন্ত্রাংশ আর ওয়ারেন্টি আছে কি না দেখা যায়; হাতে দেওয়ার পরে বদলানো যায় না।
 */
final class TheFittedPartKeepsItsSerialTest extends TestCase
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

    public function test_the_serial_is_written_found_and_shown_when_the_device_returns(): void
    {
        $job = $this->job(['status' => JobCard::IN_REPAIR]);
        $line = QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'description' => 'Display',
            'qty' => '1', 'unit_price' => '1000', 'amount' => '1000', 'line_no' => 1]);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-part-serial="'.$line->id.'"', false);

        $this->post(route('service.job.used', ['job' => $job->id]), ['part_warranty_to' => [$line->id => '31/12/2027']])->assertSessionHasErrors('part_warranty_to.'.$line->id);
        $this->post(route('service.job.used', ['job' => $job->id]), ['part_serial' => [$line->id => 'DSP-99812'], 'part_warranty_to' => [$line->id => now()->addMonths(6)->toDateString()]])
            ->assertSessionHasNoErrors();
        $this->assertSame('DSP-99812', $line->fresh()->part_serial);
        $this->assertSame(now()->addMonths(6)->toDateString(), $line->fresh()->part_warranty_to->toDateString());

        $this->get(route('service.job.index', ['q' => 'DSP-99812']))->assertOk()->assertSee($job->document_no);

        $job->forceFill(['status' => JobCard::DELIVERED, 'delivered_at' => now()])->save();
        $this->post(route('service.job.used', ['job' => $job->id]), ['part_serial' => [$line->id => 'OTHER']])->assertForbidden();
        $this->assertSame('DSP-99812', $line->fresh()->part_serial);

        $again = $this->job([]);
        $this->get(route('service.job.show', ['job' => $again->id]))->assertOk()
            ->assertSee('data-installed-part="'.$line->id.'"', false)->assertSee('DSP-99812');
    }

    /** @param  array<string, mixed>  $with */
    private function job(array $with): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-S-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000005',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'imei1' => '356938035643809', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
