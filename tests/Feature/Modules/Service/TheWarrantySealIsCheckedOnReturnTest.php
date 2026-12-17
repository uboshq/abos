<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobCardService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৬ — ওয়ারেন্টির সিল ([[JobActionController::seal()]], [[JobCardService::receive()]])।
 *
 * ⓘ যা ধরে: জমার ধাপে সিল ফেরে; মেরামতে লাগে, একই নম্বর আরেক জবে ফেরে; ওয়ারেন্টিতে ফেরত এলে সিল অক্ষত = বিনা টাকার কাজ,
 *   ভাঙা = ওয়ারেন্টি নেই (আগের কাজের সাথে বাঁধা থাকে), পাতায় লাল চিহ্ন।
 */
final class TheWarrantySealIsCheckedOnReturnTest extends TestCase
{
    use RefreshDatabase;

    private const IMEI = '356938035643136';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_intake', false);
        $settings->set('service.sms.on_progress', false);
    }

    private function job(string $status, array $extra = []): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-SEAL-'.uniqid(), 'received_at' => now()->subDays(20),
            'intake_kind' => JobCard::OUTSIDE, 'status' => $status, 'customer_name' => 'Rahim', 'customer_phone' => '01700000136',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ...$extra,
        ]);
    }

    public function test_the_seal_goes_on_and_a_broken_one_ends_the_shop_warranty(): void
    {
        $early = $this->job(JobCard::RECEIVED);
        $this->post(route('service.job.seal', ['job' => $early->id]), ['seal_no' => 'S-100'])->assertSessionHasErrors('seal_no');

        $repair = $this->job(JobCard::IN_REPAIR, ['imei1' => self::IMEI]);
        $this->post(route('service.job.seal', ['job' => $repair->id]), ['seal_no' => 's-100'])->assertSessionHasNoErrors();
        $this->assertSame('S-100', $repair->fresh()->seal_no);
        $other = $this->job(JobCard::QC);
        $this->post(route('service.job.seal', ['job' => $other->id]), ['seal_no' => 'S-100'])->assertSessionHasErrors('seal_no');

        $repair->forceFill(['status' => JobCard::DELIVERED, 'delivered_at' => now()->subDays(5), 'repair_warranty_to' => now()->addDays(20)])->save();
        $form = ['customer_name' => 'Rahim', 'customer_phone' => '01700000136', 'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1',
            'imei1' => self::IMEI, 'problem' => 'Screen again'];

        $kept = app(JobCardService::class)->receive($form);
        $this->assertTrue((bool) $kept->under_warranty);
        $this->assertFalse((bool) $kept->seal_broken);
        $kept->forceFill(['status' => JobCard::CANCELLED])->save(); // ⓘ একই যন্ত্রের খোলা জব না থাকুক

        $broken = app(JobCardService::class)->receive([...$form, 'intake_kind' => JobCard::OWN_REPAIR, 'seal_broken' => '1']);
        $this->assertSame($repair->id, (int) $broken->rework_of_id);
        $this->assertTrue((bool) $broken->seal_broken);
        $this->assertTrue((bool) $broken->warranty_void);
        $this->assertFalse((bool) $broken->under_warranty);
        $this->get(route('service.job.show', ['job' => $broken->id]))->assertOk()->assertSee('data-seal-broken', false);
    }
}
