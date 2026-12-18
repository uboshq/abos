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
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১২২ — টেকনিশিয়ানের গ্রেডের হারে মজুরি ([[Technician::labourPrice()]])।
 *
 * ⓘ যা ধরে: সিনিয়রের হার ১৫০% হলে তালিকার ৮০০ কোটেশনে ১২০০ হয়, বর্ণনায় গ্রেড; হার ১০০-এর নিচে দিলে (ছাড়) ১০০ ধরা হয়;
 *   কেউ হাতে না থাকলে তালিকার দাম; গ্রেড ফর্মে বাঁচে, অচেনা গ্রেড ফেরে।
 */
final class ASeniorHandCostsMoreTest extends TestCase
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

    private function quoted(?int $technicianId, int $itemId): QuoteLine
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-GRD-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01700000122',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'technician_id' => $technicianId,
        ]);
        $this->post(route('service.job.quote', ['job' => $job->id]), ['diagnosis' => 'Board', 'price_items' => [$itemId]])->assertSessionHasNoErrors();

        return QuoteLine::query()->where('job_card_id', $job->id)->where('kind', QuoteLine::LABOUR)->firstOrFail();
    }

    public function test_the_grade_sets_the_labour_and_never_lowers_it(): void
    {
        $this->post(route('service.price.store'), ['name' => 'Board service', 'labour_price' => '800', 'device_type' => 'phone', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $item = PriceItem::query()->where('name', 'Board service')->firstOrFail();
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $this->post(route('service.technician.store'), ['user_id' => $owner->id, 'grade' => 'boss', 'is_active' => '1'])->assertSessionHasErrors('grade');
        $this->post(route('service.technician.store'), ['user_id' => $owner->id, 'grade' => 'senior', 'is_active' => '1'])->assertSessionHasNoErrors();
        $tech = Technician::query()->where('user_id', $owner->id)->firstOrFail();
        $this->assertSame('senior', $tech->grade);

        $settings = app(SettingsService::class);
        $settings->set('service.labour.rate.senior', 150);
        $line = $this->quoted($tech->id, $item->id);
        $this->assertSame(1200.0, (float) $line->unit_price);
        $this->assertStringContainsString(__('service::field.grade_is.senior'), $line->description);

        // ⓘ ১০০-এর নিচে = ছাড় — হয় না
        $settings->set('service.labour.rate.senior', 80);
        $this->assertSame(800.0, (float) $this->quoted($tech->id, $item->id)->unit_price);

        // ⓘ কেউ হাতে নেই — তালিকার দাম
        $settings->set('service.labour.rate.senior', 150);
        $this->assertSame(800.0, (float) $this->quoted(null, $item->id)->unit_price);

        $this->get(route('service.technician.index'))->assertOk()->assertSee('150%');
    }
}
